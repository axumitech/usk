<?php

namespace App\Modules\Platform\Application\Monitoring;

use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\PlatformIncidents;
use App\Support\DatabaseBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Règles de santé évaluées chaque minute. Une règle en alerte ouvre un incident (et envoie une alerte) ; tant qu'elle
 * le reste, l'incident est incrémenté ; revenue à la normale, l'incident se résout automatiquement. Une mesure
 * indisponible laisse l'incident tel quel.
 */
final class PlatformAlerts
{
    public const OK = 'ok';

    public const ALERT = 'alert';

    public const UNKNOWN = 'unknown';

    public function __construct(private readonly PlatformIncidents $incidents, private readonly SecurityMonitor $monitor) {}

    /** @return list<array{id: string, title: string, severity: string, threshold: string, state: string, message: string}> */
    public function rules(): array
    {
        $t = config('operations.alerts');
        $latest = $this->latest(['system.disk_pct', 'system.memory_pct']);
        [$requests, $errors] = $this->errorWindow((int) $t['error_rate_minutes']);
        $database = rescue(fn () => (bool) DB::select('select 1'), false, false);
        $heartbeat = $this->age(Cache::get('usk:scheduler-heartbeat'));
        $failed = rescue(fn () => DB::table('failed_jobs')->count(), null, false);
        $oldest = rescue(fn () => DB::table('jobs')->min('available_at'), null, false);
        $backup = $this->backupAge();
        $maxBackup = (int) config('backup.max_age_hours');
        $lastBackup = rescue(fn () => DB::table('backup_runs')->where('kind', 'backup')->whereIn('status', ['succeeded', 'failed'])->orderByDesc('id')->first(['status', 'message']), null, false);

        return [
            $this->rule('database', 'Base de données inaccessible', SecurityMonitor::CRITICAL, 'select 1 refusé',
                $database ? self::OK : self::ALERT, $database ? 'La base répond.' : 'La base de données ne répond pas.'),
            $this->rule('scheduler', 'Planificateur silencieux', SecurityMonitor::CRITICAL, 'plus de '.$t['scheduler_silence_minutes'].' min sans signal',
                $heartbeat === null || $heartbeat > $t['scheduler_silence_minutes'] * 60 ? self::ALERT : self::OK,
                $heartbeat === null ? 'Aucun signal du planificateur : les tâches planifiées (sauvegardes, publications) ne tournent pas.' : 'Dernier signal il y a '.intdiv($heartbeat, 60).' min.'),
            $this->rule('queue', 'File de traitement bloquée', SecurityMonitor::WARNING, 'tâche en attente depuis plus de '.$t['queue_stuck_minutes'].' min',
                $oldest === null && $failed === null ? self::UNKNOWN : ($oldest && time() - (int) $oldest > $t['queue_stuck_minutes'] * 60 ? self::ALERT : self::OK),
                $oldest ? 'Plus ancienne tâche en attente depuis '.intdiv(max(0, time() - (int) $oldest), 60).' min : le worker est peut-être arrêté.' : 'Aucune tâche en retard.'),
            $this->rule('failed_jobs', 'Tâches en échec', SecurityMonitor::WARNING, 'au moins une tâche en échec',
                $failed === null ? self::UNKNOWN : ($failed > 0 ? self::ALERT : self::OK), $failed ? $failed.' tâche(s) en échec à examiner.' : 'Aucune tâche en échec.'),
            $this->rule('backup', 'Sauvegarde absente ou ancienne', SecurityMonitor::CRITICAL, 'plus de '.$maxBackup.' h',
                $backup === null || $backup > $maxBackup * 3600 ? self::ALERT : self::OK,
                $backup === null ? 'Aucune sauvegarde chiffrée trouvée.' : 'Dernière sauvegarde il y a '.intdiv($backup, 3600).' h.'),
            $this->rule('backup_failed', 'Dernière sauvegarde en échec', SecurityMonitor::CRITICAL, 'la dernière sauvegarde enregistrée a échoué',
                $lastBackup === null ? self::UNKNOWN : ($lastBackup->status === 'failed' ? self::ALERT : self::OK),
                $lastBackup === null ? 'Aucune sauvegarde au registre.' : ($lastBackup->status === 'failed' ? 'Échec : '.($lastBackup->message ?? 'cause inconnue') : 'La dernière sauvegarde a réussi.')),
            $this->rule('error_rate', 'Taux d’erreurs serveur élevé', SecurityMonitor::CRITICAL, 'plus de '.$t['error_rate_percent'].' % de 5xx sur '.$t['error_rate_minutes'].' min (dès '.$t['error_rate_min_requests'].' requêtes)',
                $requests === null ? self::UNKNOWN : ($requests >= $t['error_rate_min_requests'] && $errors / $requests * 100 > $t['error_rate_percent'] ? self::ALERT : self::OK),
                $requests === null ? 'Pas de mesure récente des requêtes.' : $errors.' erreur(s) 5xx sur '.$requests.' requête(s).'),
            $this->rule('disk', 'Disque presque plein', SecurityMonitor::WARNING, 'plus de '.$t['disk_percent'].' %',
                $latest['system.disk_pct'] === null ? self::UNKNOWN : ($latest['system.disk_pct'] > $t['disk_percent'] ? self::ALERT : self::OK),
                $latest['system.disk_pct'] === null ? 'Mesure du disque indisponible.' : 'Disque utilisé à '.$this->percent($latest['system.disk_pct']).' %.'),
            $this->rule('memory', 'Mémoire saturée', SecurityMonitor::WARNING, 'plus de '.$t['memory_percent'].' %',
                $latest['system.memory_pct'] === null ? self::UNKNOWN : ($latest['system.memory_pct'] > $t['memory_percent'] ? self::ALERT : self::OK),
                $latest['system.memory_pct'] === null ? 'Mesure de la mémoire indisponible (serveur non Linux).' : 'Mémoire utilisée à '.$this->percent($latest['system.memory_pct']).' %.'),
        ];
    }

    /** Évalue les règles et ouvre, incrémente ou résout les incidents correspondants. @return list<array<string, string>> */
    public function evaluate(): array
    {
        $rules = $this->rules();
        foreach ($rules as $rule) {
            try {
                $key = 'health:'.$rule['id'];
                if ($rule['state'] === self::ALERT) {
                    $this->incidents->isOpen($key)
                        ? $this->incidents->raise($key, $rule['title'], $rule['severity'], 'platform_health_alert')
                        : $this->monitor->record('platform_health_alert', $rule['severity'], context: ['rule' => $rule['id'], 'title' => $rule['title'], 'message' => $rule['message']]);
                } elseif ($rule['state'] === self::OK) {
                    $this->incidents->clear($key, 'Résolu automatiquement : '.$rule['message']);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $rules;
    }

    /** Évaluation au plus une fois par minute, même si plusieurs pages l'appellent. */
    public function evaluateThrottled(): void
    {
        if (Cache::add('platform-alerts:evaluated', true, 55)) {
            $this->evaluate();
        }
    }

    /** @return array{id: string, title: string, severity: string, threshold: string, state: string, message: string} */
    private function rule(string $id, string $title, string $severity, string $threshold, string $state, string $message): array
    {
        return compact('id', 'title', 'severity', 'threshold', 'state', 'message');
    }

    /** Dernière valeur fraîche de chaque métrique, null si absente ou trop ancienne. @param list<string> $metrics @return array<string, ?float> */
    private function latest(array $metrics): array
    {
        $since = CarbonImmutable::now('UTC')->subMinutes((int) config('operations.metrics.stale_minutes'))->toDateTimeString();
        $values = [];
        foreach ($metrics as $metric) {
            $value = DB::table('metric_samples')->where('metric', $metric)->where('resolution', 'minute')->where('bucket_at', '>=', $since)->orderByDesc('bucket_at')->value('value');
            $values[$metric] = $value === null ? null : (float) $value;
        }

        return $values;
    }

    /** @return array{0: ?int, 1: int} requêtes et erreurs 5xx des dernières minutes mesurées */
    private function errorWindow(int $minutes): array
    {
        $since = CarbonImmutable::now('UTC')->subMinutes($minutes + 2)->toDateTimeString();
        $rows = DB::table('metric_samples')->where('resolution', 'minute')->whereIn('metric', ['http.requests', 'http.5xx'])->where('bucket_at', '>=', $since)
            ->groupBy('metric')->selectRaw('metric, sum(value) as total')->pluck('total', 'metric');

        return [isset($rows['http.requests']) ? (int) $rows['http.requests'] : null, (int) ($rows['http.5xx'] ?? 0)];
    }

    private function percent(?float $value): string
    {
        return number_format((float) $value, 1, ',', ' ');
    }

    private function age(mixed $iso): ?int
    {
        return is_string($iso) ? max(0, now()->getTimestamp() - CarbonImmutable::parse($iso)->getTimestamp()) : null;
    }

    private function backupAge(): ?int
    {
        $directory = (string) config('backup.directory');
        $latest = collect(is_dir($directory) ? File::glob($directory.'/*'.DatabaseBackups::EXTENSION) : [])->map(fn ($file) => filemtime($file))->max();

        return $latest ? max(0, time() - (int) $latest) : null;
    }
}
