<?php

namespace App\Modules\Platform\Application\Operations;

use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registre des sauvegardes, vérifications et tests de restauration. Il observe les commandes sans en changer la
 * logique : une écriture impossible (table absente avant migration, base indisponible) n'empêche jamais une sauvegarde.
 */
final class BackupLedger
{
    public const BACKUP = 'backup';

    public const CHECK = 'check';

    public const RESTORE_TEST = 'restore_test';

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    /** Une exécution qui tourne depuis plus longtemps est considérée comme interrompue. */
    public const STALE_AFTER_HOURS = 3;

    /** Demande depuis la console : exécutée à la minute suivante par le planificateur (usk:backup-requests). */
    public function request(string $kind, User $actor, string $reason): int
    {
        return DB::transaction(function () use ($kind, $actor, $reason) {
            $pending = DB::table('backup_runs')->where('kind', $kind)->whereIn('status', [self::QUEUED, self::RUNNING])
                ->where('created_at', '>=', now()->subHours(self::STALE_AFTER_HOURS))->lockForUpdate()->exists();
            if ($pending) {
                throw ValidationException::withMessages(['backup' => $kind === self::BACKUP ? 'Une sauvegarde est déjà demandée ou en cours.' : 'Une vérification est déjà demandée ou en cours.']);
            }
            $id = DB::table('backup_runs')->insertGetId([
                'kind' => $kind, 'trigger' => 'console', 'status' => self::QUEUED, 'requested_by' => $actor->id, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor->id, $kind === self::BACKUP ? 'platform_backup_requested' : 'platform_backup_check_requested', $actor, $reason, ['run' => $id]);

            return $id;
        });
    }

    /** Rapport d'un test de restauration fait hors du serveur (la clé secrète n'y est jamais). */
    public function recordRestoreTest(User $actor, string $file, bool $succeeded, ?int $tables, string $notes): int
    {
        return DB::transaction(function () use ($actor, $file, $succeeded, $tables, $notes) {
            $id = DB::table('backup_runs')->insertGetId([
                'kind' => self::RESTORE_TEST, 'trigger' => 'report', 'status' => $succeeded ? self::SUCCEEDED : self::FAILED,
                'requested_by' => $actor->id, 'file' => $file, 'tables' => $tables, 'message' => $notes,
                'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor->id, 'platform_restore_test_recorded', $actor, $notes, ['run' => $id, 'file' => $file, 'succeeded' => $succeeded]);

            return $id;
        });
    }

    /** Début d'une exécution : reprend la demande de la console si elle est donnée, sinon ouvre une ligne. */
    public function start(string $kind, string $trigger, ?int $run = null): ?int
    {
        return $this->safely(function () use ($kind, $trigger, $run) {
            if ($run !== null && DB::table('backup_runs')->where('id', $run)->where('kind', $kind)->where('status', self::QUEUED)
                ->update(['status' => self::RUNNING, 'started_at' => now(), 'updated_at' => now()])) {
                return $run;
            }

            return DB::table('backup_runs')->insertGetId([
                'kind' => $kind, 'trigger' => in_array($trigger, ['schedule', 'console', 'cli', 'deploy'], true) ? $trigger : 'cli',
                'status' => self::RUNNING, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    /** @param array{file?: string, size_bytes?: int, sha256?: ?string, engine?: string, tables?: int, files?: int, encrypted?: bool, message?: string} $data */
    public function finish(?int $run, bool $succeeded, array $data = []): void
    {
        if ($run === null) {
            return;
        }
        $this->safely(function () use ($run, $succeeded, $data) {
            $started = DB::table('backup_runs')->where('id', $run)->value('started_at');
            DB::table('backup_runs')->where('id', $run)->update([
                ...array_intersect_key($data, array_flip(['file', 'size_bytes', 'sha256', 'engine', 'tables', 'files', 'encrypted', 'message'])),
                'status' => $succeeded ? self::SUCCEEDED : self::FAILED,
                'finished_at' => now(),
                'duration_ms' => $started ? max(0, (int) (now()->getTimestampMs() - Carbon::parse($started)->getTimestampMs())) : null,
                'updated_at' => now(),
            ]);
        });
    }

    /** Demande la plus ancienne en attente. */
    public function nextQueued(): ?object
    {
        return $this->safely(fn () => DB::table('backup_runs')->where('status', self::QUEUED)->orderBy('id')->first());
    }

    public function abandonIfQueued(int $run, string $message): void
    {
        $this->safely(fn () => DB::table('backup_runs')->where('id', $run)->where('status', self::QUEUED)
            ->update(['status' => self::FAILED, 'finished_at' => now(), 'message' => $message, 'updated_at' => now()]));
    }

    /** Clôt les exécutions restées « en cours » (processus tué, serveur redémarré). */
    public function closeStale(): int
    {
        return (int) $this->safely(fn () => DB::table('backup_runs')->where('status', self::RUNNING)
            ->where('started_at', '<', now()->subHours(self::STALE_AFTER_HOURS))
            ->update(['status' => self::FAILED, 'finished_at' => now(), 'message' => 'Interrompue : aucune fin enregistrée après '.self::STALE_AFTER_HOURS.' h.', 'updated_at' => now()]));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T|null
     */
    private function safely(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
