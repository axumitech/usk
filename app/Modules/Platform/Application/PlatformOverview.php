<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use App\Modules\Platform\Application\Monitoring\PlatformAlerts;
use App\Modules\Platform\Application\Operations\BackupLedger;
use App\Modules\Platform\Application\Operations\OperationsBoard;
use App\Support\DatabaseBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Vue d'ensemble : indicateurs chiffrés, courbes de la période et alertes consolidées. Chaque chiffre porte sa source
 * (l'écran qui le détaille) et l'heure de sa lecture ; une source indisponible donne null, jamais zéro.
 */
final class PlatformOverview
{
    /** Période => [durée en heures, regroupement]. */
    public const PERIODS = ['24h' => [24, 'hour'], '7d' => [168, 'day'], '30d' => [720, 'day'], '90d' => [2160, 'day']];

    public const SOURCES = [
        'institution' => ['Établissement', '/app/dashboard/platform/institution', 'configure platform institution'],
        'modules' => ['Modules', '/app/dashboard/platform/modules', 'view platform'],
        'accounts' => ['Comptes et sessions', '/app/dashboard/platform/accounts', 'supervise platform accounts'],
        'security' => ['Centre de sécurité', '/app/dashboard/platform/security', 'view platform security'],
        'monitoring' => ['Monitoring', '/app/dashboard/platform/monitoring', 'view platform monitoring'],
        'operations' => ['Opérations', '/app/dashboard/platform/operations', 'maintain permission cache'],
    ];

    public function __construct(
        private readonly InstitutionStatus $status,
        private readonly InstitutionStatistics $statistics,
        private readonly FeatureManager $features,
        private readonly AccountSupervision $accounts,
        private readonly PlatformAlerts $alerts,
    ) {}

    public function period(mixed $value): string
    {
        return is_string($value) && isset(self::PERIODS[$value]) ? $value : '7d';
    }

    /** @return array<string, mixed> */
    public function page(string $period): array
    {
        $now = CarbonImmutable::now();
        [$hours, $unit] = self::PERIODS[$period];
        $since = $now->subHours($hours);
        $rules = $this->alerts->rules();

        return [
            'period' => $period,
            'at' => $now->toIso8601String(),
            'since' => $since->toIso8601String(),
            'unit' => $unit,
            'sources' => collect(self::SOURCES)->map(fn ($source) => ['label' => $source[0], 'href' => $source[1], 'permission' => $source[2]])->all(),
            'indicators' => $this->indicators($since, $rules),
            'charts' => [
                'logins' => $this->logins($since, $unit),
                'traffic' => $this->traffic($since, $unit),
                'activity' => $this->activity($since, $unit),
            ],
            'alerts' => $this->consolidated($rules),
        ];
    }

    /**
     * @param  list<array<string, string>>  $rules
     * @return list<array{key: string, label: string, value: ?string, detail: ?string, tone: string, source: string}>
     */
    private function indicators(CarbonImmutable $since, array $rules): array
    {
        $status = $this->status->current();
        $stats = $this->statistics->summary();
        $people = collect($stats['people'])->pluck('value', 'label');
        $glass = $this->accounts->breakGlass();
        $events = fn () => DB::table('security_events')->where('created_at', '>=', $since);
        $logins = $this->safe(fn () => $events()->where('event', 'login_succeeded')->count());
        $failed = $this->safe(fn () => $events()->where('event', 'login_failed')->count());
        $incidents = $this->safe(fn () => DB::table('platform_incidents')->where('status', '!=', PlatformIncidents::RESOLVED)
            ->selectRaw("count(*) as total, sum(case when severity = 'critical' then 1 else 0 end) as critical")->first());
        $requests = $this->safe(fn () => $this->sumMetric(['http.requests', 'http.5xx'], $since));
        $failures = $this->safe(fn () => Schema::hasTable('scheduled_task_runs') ? DB::table('scheduled_task_runs')->where('status', 'failed')->where('started_at', '>=', $since)->count() : null);
        $backup = $this->latestBackup();
        $restore = $this->safe(fn () => DB::table('backup_runs')->where('kind', BackupLedger::RESTORE_TEST)->where('status', BackupLedger::SUCCEEDED)->max('finished_at'));
        $alerting = collect($rules)->where('state', PlatformAlerts::ALERT);
        $suspended = User::whereNotNull('deactivated_at')->count();

        return [
            ['key' => 'institution', 'label' => 'Établissement', 'value' => InstitutionStatus::LABELS[$status['status']] ?? $status['status'],
                'detail' => $status['reason'], 'tone' => $status['status'] === InstitutionStatus::ACTIVE ? 'success' : 'warning', 'source' => 'institution'],
            ['key' => 'modules', 'label' => 'Modules ouverts', 'value' => $stats['modules']['open'].' / '.array_sum($stats['modules']),
                'detail' => $stats['modules']['maintenance'].' en maintenance · '.$stats['modules']['disabled'].' désactivé(s) · modules essentiels exclus (toujours ouverts)',
                'tone' => $stats['modules']['maintenance'] + $stats['modules']['disabled'] ? 'warning' : 'success', 'source' => 'modules'],
            ['key' => 'accounts', 'label' => 'Comptes actifs', 'value' => $this->number((int) $people['Comptes'] - $suspended),
                'detail' => $suspended.' suspendu(s) · '.$this->number((int) $people['Étudiants']).' étudiant(s)', 'tone' => 'neutral', 'source' => 'accounts'],
            ['key' => 'super_admins', 'label' => 'Super administrateurs', 'value' => $glass['active'].' actif(s)',
                'detail' => $glass['with_mfa'].' avec double authentification (minimum '.$glass['minimum'].')',
                'tone' => $glass['active'] >= $glass['minimum'] && $glass['with_mfa'] >= $glass['minimum'] ? 'success' : 'warning', 'source' => 'accounts'],
            ['key' => 'logins', 'label' => 'Connexions réussies', 'value' => $logins === null ? null : $this->number($logins),
                'detail' => $failed === null ? null : $this->number($failed).' échec(s) de connexion', 'tone' => 'neutral', 'source' => 'security'],
            ['key' => 'incidents', 'label' => 'Incidents ouverts', 'value' => $incidents === null ? null : (string) (int) $incidents->total,
                'detail' => $incidents === null ? null : (int) $incidents->critical.' critique(s)', 'tone' => $incidents && $incidents->total ? ((int) $incidents->critical ? 'danger' : 'warning') : 'success', 'source' => 'security'],
            ['key' => 'health', 'label' => 'Règles de santé en alerte', 'value' => $alerting->count().' / '.count($rules),
                'detail' => $alerting->pluck('title')->take(3)->implode(' · ') ?: 'Toutes normales ou non mesurées', 'tone' => $alerting->isEmpty() ? 'success' : 'danger', 'source' => 'monitoring'],
            ['key' => 'traffic', 'label' => 'Requêtes servies', 'value' => $requests === null || ! isset($requests['http.requests']) ? null : $this->number((int) $requests['http.requests']),
                'detail' => $requests === null || ! isset($requests['http.requests']) ? 'Collecte des métriques absente sur la période'
                    : $this->number((int) ($requests['http.5xx'] ?? 0)).' erreur(s) serveur ('.$this->percent((int) ($requests['http.5xx'] ?? 0), (int) $requests['http.requests']).')',
                'tone' => 'neutral', 'source' => 'monitoring'],
            ['key' => 'backup', 'label' => 'Dernière sauvegarde', 'value' => $backup ? Carbon::createFromTimestamp($backup)->diffForHumans(['parts' => 1]) : 'Aucune',
                'detail' => 'Dernier test de restauration : '.($restore ? Carbon::parse($restore)->locale('fr')->isoFormat('LL') : 'jamais'),
                'tone' => ! $backup || $backup < now()->subHours((int) config('backup.max_age_hours'))->getTimestamp() ? 'danger'
                    : (! $restore || Carbon::parse($restore)->lt(now()->subDays(OperationsBoard::RESTORE_TEST_DAYS)) ? 'warning' : 'success'), 'source' => 'operations'],
            ['key' => 'tasks', 'label' => 'Tâches planifiées en échec', 'value' => $failures === null ? null : (string) $failures,
                'detail' => 'Sur la période', 'tone' => $failures ? 'warning' : 'success', 'source' => 'operations'],
        ];
    }

    /** Connexions réussies et échouées par heure ou par jour. @return array{buckets: list<string>, series: array<string, list<int>>}|null */
    private function logins(CarbonImmutable $since, string $unit): ?array
    {
        return $this->safe(function () use ($since, $unit) {
            $rows = DB::table('security_events')->where('created_at', '>=', $since)->whereIn('event', ['login_succeeded', 'login_failed'])
                ->selectRaw($this->bucket('created_at', $unit).' as bucket, event, count(*) as total')->groupBy('bucket', 'event')->get();

            return $this->grid($since, $unit, ['succeeded' => $rows->where('event', 'login_succeeded'), 'failed' => $rows->where('event', 'login_failed')]);
        });
    }

    /** Requêtes et erreurs 5xx (monitoring) ; null si aucune collecte sur la période. @return array{buckets: list<string>, series: array<string, list<int>>}|null */
    private function traffic(CarbonImmutable $since, string $unit): ?array
    {
        return $this->safe(function () use ($since, $unit) {
            $resolution = $unit === 'hour' ? 'minute' : 'hour';
            $query = DB::table('metric_samples')->where('resolution', $resolution)->where('bucket_at', '>=', $since->utc()->toDateTimeString())->whereIn('metric', ['http.requests', 'http.5xx']);
            if (! (clone $query)->where('metric', 'http.requests')->exists()) {
                return null;
            }
            $rows = $query->selectRaw($this->bucket('bucket_at', $unit).' as bucket, metric, sum(value) as total')->groupBy('bucket', 'metric')->get();

            return $this->grid($since, $unit, ['requests' => $rows->where('metric', 'http.requests'), 'errors' => $rows->where('metric', 'http.5xx')], true);
        });
    }

    /** Actions inscrites au journal d'audit, dont celles de la console. @return array{buckets: list<string>, series: array<string, list<int>>}|null */
    private function activity(CarbonImmutable $since, string $unit): ?array
    {
        return $this->safe(function () use ($since, $unit) {
            $rows = DB::table('academic_audits')->where('created_at', '>=', $since)
                ->selectRaw($this->bucket('created_at', $unit).' as bucket, case when action in ('.implode(',', array_fill(0, count(PlatformActivity::PLATFORM_ACTIONS), '?')).") then 'platform' else 'other' end as kind, count(*) as total", PlatformActivity::PLATFORM_ACTIONS)
                ->groupBy('bucket', 'kind')->get();

            return $this->grid($since, $unit, ['platform' => $rows->where('kind', 'platform'), 'other' => $rows->where('kind', 'other')]);
        });
    }

    /**
     * Toutes les alertes à traiter, de la plus grave à la moins grave, chacune avec l'écran qui la détaille.
     *
     * @param  list<array<string, string>>  $rules
     * @return list<array{severity: string, title: string, detail: string, source: string, since: ?string}>
     */
    private function consolidated(array $rules): array
    {
        /** @var Collection<int, array{severity: string, title: string, detail: string, source: string, since: ?string}> $alerts */
        $alerts = collect($rules)->where('state', PlatformAlerts::ALERT)->map(fn ($rule) => [
            'severity' => $rule['severity'], 'title' => $rule['title'], 'detail' => $rule['message'], 'source' => 'monitoring', 'since' => null,
        ])->values();
        // L'incident d'une règle déjà affichée en alerte ferait doublon.
        $shown = collect($rules)->where('state', PlatformAlerts::ALERT)->map(fn ($rule) => hash('sha256', 'health:'.$rule['id']))->values()->all();
        $incidents = $this->safe(fn () => DB::table('platform_incidents')->where('status', '!=', PlatformIncidents::RESOLVED)
            ->whereNotIn('fingerprint', $shown)->orderByDesc('last_seen_at')->limit(10)->get()) ?? collect();
        foreach ($incidents as $incident) {
            $alerts->push(['severity' => $incident->severity, 'title' => $incident->title,
                'detail' => ($incident->status === PlatformIncidents::ACKNOWLEDGED ? 'Pris en charge' : 'Ouvert').' · '.$incident->occurrences.' occurrence(s)',
                'source' => 'security', 'since' => Carbon::parse($incident->opened_at)->toIso8601String()]);
        }
        $status = $this->status->current();
        if ($status['status'] !== InstitutionStatus::ACTIVE) {
            $alerts->push(['severity' => 'warning', 'title' => 'Établissement '.mb_strtolower(InstitutionStatus::LABELS[$status['status']] ?? $status['status']),
                'detail' => $status['reason'] ?? 'Les utilisateurs n’ont pas accès à l’application.', 'source' => 'institution', 'since' => $status['since']]);
        }
        foreach (array_keys(ModuleCatalog::MODULES) as $key) {
            if ($this->features->maintenance($key) !== null) {
                $alerts->push(['severity' => 'warning', 'title' => 'Module en maintenance : '.ModuleCatalog::MODULES[$key]['name'], 'detail' => 'Ses pages répondent 503 et ses écritures sont refusées.', 'source' => 'modules', 'since' => null]);
            }
        }
        $glass = $this->accounts->breakGlass();
        if ($glass['active'] < $glass['minimum'] || $glass['with_mfa'] < $glass['minimum']) {
            $alerts->push(['severity' => 'warning', 'title' => 'Compte de secours manquant',
                'detail' => $glass['active'].' super administrateur(s) actif(s), '.$glass['with_mfa'].' avec double authentification ; il en faut '.$glass['minimum'].'.', 'source' => 'accounts', 'since' => null]);
        }
        $restore = $this->safe(fn () => DB::table('backup_runs')->where('kind', BackupLedger::RESTORE_TEST)->where('status', BackupLedger::SUCCEEDED)->max('finished_at'));
        if (! $restore || Carbon::parse($restore)->lt(now()->subDays(OperationsBoard::RESTORE_TEST_DAYS))) {
            $alerts->push(['severity' => 'warning', 'title' => 'Test de restauration à faire', 'detail' => $restore ? 'Dernier test réussi il y a plus de '.OperationsBoard::RESTORE_TEST_DAYS.' jours.' : 'Aucun test de restauration consigné.', 'source' => 'operations', 'since' => null]);
        }
        if ((string) config('backup.public_key') === '') {
            $alerts->push(['severity' => app()->isProduction() ? 'critical' : 'warning', 'title' => 'Sauvegardes non chiffrées', 'detail' => 'BACKUP_PUBLIC_KEY est absente.', 'source' => 'operations', 'since' => null]);
        }

        return $alerts->sortBy(fn ($alert) => $alert['severity'] === 'critical' ? 0 : 1)->values()->all();
    }

    /**
     * Grille complète de la période : chaque heure ou jour figure, à zéro s'il n'y a rien eu (mesure réelle).
     * Pour le trafic, une case sans échantillon reste null (non mesurée).
     *
     * @param  array<string, Collection<int, \stdClass>>  $series
     * @return array{buckets: list<string>, series: array<string, list<?int>>}
     */
    private function grid(CarbonImmutable $since, string $unit, array $series, bool $gaps = false): array
    {
        $format = $unit === 'hour' ? 'Y-m-d H:00' : 'Y-m-d';
        $cursor = $unit === 'hour' ? $since->utc()->startOfHour() : $since->utc()->startOfDay();
        $end = CarbonImmutable::now('UTC');
        $buckets = [];
        while ($cursor->lessThanOrEqualTo($end)) {
            $buckets[] = $cursor->format($format);
            $cursor = $unit === 'hour' ? $cursor->addHour() : $cursor->addDay();
        }
        $values = [];
        foreach ($series as $name => $rows) {
            $byBucket = $rows->mapWithKeys(fn ($row) => [(string) $row->bucket => (int) $row->total]);
            $values[$name] = array_map(fn ($bucket) => $byBucket[$bucket] ?? ($gaps ? null : 0), $buckets);
        }

        return ['buckets' => $buckets, 'series' => $values];
    }

    /** Expression SQL qui ramène un horodatage (UTC) à son heure ou à son jour, selon le moteur. */
    private function bucket(string $column, string $unit): string
    {
        return match (DB::connection()->getDriverName()) {
            'pgsql' => "to_char({$column}, '".($unit === 'hour' ? 'YYYY-MM-DD HH24:00' : 'YYYY-MM-DD')."')",
            'mysql', 'mariadb' => "date_format({$column}, '".($unit === 'hour' ? '%Y-%m-%d %H:00' : '%Y-%m-%d')."')",
            default => "strftime('".($unit === 'hour' ? '%Y-%m-%d %H:00' : '%Y-%m-%d')."', {$column})",
        };
    }

    /** @param list<string> $metrics @return array<string, float> */
    private function sumMetric(array $metrics, CarbonImmutable $since): array
    {
        // 48 h de détail à la minute, au-delà les agrégats horaires.
        $resolution = $since->greaterThanOrEqualTo(CarbonImmutable::now()->subHours(47)) ? 'minute' : 'hour';

        return DB::table('metric_samples')->where('resolution', $resolution)->where('bucket_at', '>=', $since->utc()->toDateTimeString())->whereIn('metric', $metrics)
            ->groupBy('metric')->selectRaw('metric, sum(value) as total')->pluck('total', 'metric')->map(fn ($v) => (float) $v)->all();
    }

    private function latestBackup(): ?int
    {
        $directory = (string) config('backup.directory');
        $latest = collect(is_dir($directory) ? File::glob($directory.'/*'.DatabaseBackups::EXTENSION) : [])->map(fn ($file) => filemtime($file))->max();

        return $latest ? (int) $latest : null;
    }

    private function number(int $value): string
    {
        return number_format($value, 0, ',', ' ');
    }

    private function percent(int $part, int $total): string
    {
        return $total ? number_format(100 * $part / $total, 2, ',', ' ').' %' : '0 %';
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    private function safe(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
