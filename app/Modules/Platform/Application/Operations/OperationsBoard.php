<?php

namespace App\Modules\Platform\Application\Operations;

use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\InstitutionStatus;
use App\Modules\Platform\Application\ModuleCatalog;
use App\Support\DatabaseBackups;
use Cron\CronExpression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Données de l'écran Opérations : sauvegardes, tâches planifiées, version et déploiements, maintenance. */
final class OperationsBoard
{
    /** Au-delà, l'écran rappelle qu'un test de restauration est dû. */
    public const RESTORE_TEST_DAYS = 90;

    public function __construct(private readonly InstitutionStatus $status, private readonly FeatureManager $features) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        return [
            'backups' => $this->backups(),
            'tasks' => $this->tasks(),
            'release' => $this->release(),
            'maintenance' => $this->maintenance(),
        ];
    }

    /** @return array<string, mixed> */
    private function backups(): array
    {
        $directory = (string) config('backup.directory');
        $latest = collect(is_dir($directory) ? File::glob($directory.'/*'.DatabaseBackups::EXTENSION) : [])->sortBy(fn ($file) => filemtime($file))->last();
        $runs = $this->table('backup_runs') ? DB::table('backup_runs as r')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')
            ->orderByDesc('r.id')->limit(25)->get(['r.*', 'u.email as requested_email'])
            ->map(fn ($run) => [
                'id' => $run->id, 'kind' => $run->kind, 'trigger' => $run->trigger, 'status' => $run->status,
                'by' => $run->requested_email, 'reason' => $run->reason, 'file' => $run->file, 'size' => $run->size_bytes,
                'sha256' => $run->sha256, 'engine' => $run->engine, 'tables' => $run->tables, 'files' => $run->files,
                'encrypted' => $run->encrypted === null ? null : (bool) $run->encrypted, 'message' => $run->message, 'duration_ms' => $run->duration_ms,
                'at' => $this->iso($run->finished_at ?? $run->started_at ?? $run->created_at),
            ])->all() : [];
        $restore = $this->table('backup_runs') ? DB::table('backup_runs')->where('kind', BackupLedger::RESTORE_TEST)->where('status', BackupLedger::SUCCEEDED)->max('finished_at') : null;

        return [
            'latest' => $latest ? ['file' => basename($latest), 'at' => Carbon::createFromTimestamp((int) filemtime($latest))->toIso8601String(), 'size' => (int) filesize($latest),
                'sha256' => is_file($latest.'.sha256') ? strtok((string) file_get_contents($latest.'.sha256'), ' ') : null] : null,
            'count' => is_dir($directory) ? count(File::glob($directory.'/*'.DatabaseBackups::EXTENSION)) : 0,
            'encryption' => (string) config('backup.public_key') !== '',
            'maxAgeHours' => (int) config('backup.max_age_hours'),
            'runs' => $runs,
            'pending' => collect($runs)->contains(fn ($run) => in_array($run['status'], [BackupLedger::QUEUED, BackupLedger::RUNNING], true)),
            'lastRestoreTest' => $this->iso($restore),
            'restoreTestDays' => self::RESTORE_TEST_DAYS,
        ];
    }

    /** Tâches planifiées connues : celles déjà exécutées et celles que déclare le catalogue. @return list<array<string, mixed>> */
    private function tasks(): array
    {
        $declared = collect(ModuleCatalog::MODULES)->flatMap(fn ($module, $key) => collect($module['tasks'])->mapWithKeys(fn ($task) => [$task => $module['name']]));
        $rows = $this->table('scheduled_task_runs')
            ? DB::table('scheduled_task_runs')->whereIn('id', DB::table('scheduled_task_runs')->groupBy('task')->selectRaw('max(id)'))->get()->keyBy('task')
            : collect();
        $failures = $this->table('scheduled_task_runs')
            ? DB::table('scheduled_task_runs')->where('status', 'failed')->where('started_at', '>=', now()->subDays(7))->groupBy('task')->selectRaw('task, count(*) as n')->pluck('n', 'task')
            : collect();

        return $declared->keys()->merge($rows->keys())->unique()->sort()->values()->map(function ($task) use ($rows, $declared, $failures) {
            $last = $rows->get($task);
            $next = null;
            if ($last && CronExpression::isValidExpression($last->expression)) {
                $next = rescue(fn () => Carbon::instance((new CronExpression($last->expression))->getNextRunDate(now()))->toIso8601String(), null, false);
            }

            return [
                'task' => $task, 'module' => $declared->get($task), 'expression' => $last?->expression,
                'status' => $last?->status, 'at' => $this->iso($last?->started_at), 'duration_ms' => $last?->duration_ms,
                'message' => $last?->message, 'failures' => (int) ($failures[$task] ?? 0), 'next' => $next,
            ];
        })->all();
    }

    /** @return array<string, mixed> */
    private function release(): array
    {
        $release = basename((string) realpath(base_path()));
        $heartbeat = Cache::get('usk:scheduler-heartbeat');

        return [
            'commit' => preg_match('/^[0-9a-f]{40}$/', $release) ? $release : null,
            'environment' => app()->environment(),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'scheduler' => is_string($heartbeat) ? $this->iso($heartbeat) : null,
            'deployments' => $this->table('deployments') ? DB::table('deployments')->orderByDesc('id')->limit(10)->get()
                ->map(fn ($row) => ['id' => $row->id, 'commit' => $row->commit, 'source' => $row->source, 'status' => $row->status, 'actor' => $row->actor, 'notes' => $row->notes, 'at' => $this->iso($row->deployed_at)])->all() : [],
        ];
    }

    /** @return array<string, mixed> */
    private function maintenance(): array
    {
        $current = $this->status->current();

        return [
            'status' => $current['status'], 'label' => InstitutionStatus::LABELS[$current['status']] ?? $current['status'], 'reason' => $current['reason'],
            'modules' => collect(array_keys(ModuleCatalog::MODULES))->filter(fn ($key) => $this->features->maintenance($key) !== null)
                ->map(fn ($key) => ['key' => $key, 'name' => ModuleCatalog::MODULES[$key]['name']])->values()->all(),
        ];
    }

    private function table(string $name): bool
    {
        try {
            return Schema::hasTable($name);
        } catch (Throwable) {
            return false;
        }
    }

    private function iso(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }
}
