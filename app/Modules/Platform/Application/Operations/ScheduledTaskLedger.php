<?php

namespace App\Modules\Platform\Application\Operations;

use App\Modules\Platform\Application\ModuleSchedule;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Lottery;
use Illuminate\Support\Str;
use Throwable;

/**
 * Historique des tâches planifiées, alimenté par les événements du planificateur. Les réussites des tâches de chaque
 * minute ne sont gardées que 24 heures ; tout le reste 90 jours. Une écriture impossible ne gêne jamais la tâche.
 */
final class ScheduledTaskLedger
{
    /** @var array<int, int> exécution en cours, par tâche */
    private array $runs = [];

    public function starting(ScheduledTaskStarting $event): void
    {
        $this->safely(function () use ($event) {
            $this->runs[spl_object_id($event->task)] = DB::table('scheduled_task_runs')->insertGetId([
                'task' => Str::limit(ModuleSchedule::taskName($event->task), 96, ''), 'expression' => $event->task->expression,
                'status' => 'running', 'started_at' => now(),
            ]);
            Lottery::odds(1, 200)->winner(fn () => $this->prune())->choose();
        });
    }

    public function finished(ScheduledTaskFinished $event): void
    {
        // Une tâche en arrière-plan se termine dans un autre processus : voir backgroundFinished().
        if (! $event->task->runInBackground) {
            $this->close($event->task, $event->task->exitCode === 0 || $event->task->exitCode === null ? 'succeeded' : 'failed', null, (int) round($event->runtime * 1000));
        }
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        $this->close($event->task, 'failed', Str::limit($event->exception->getMessage(), 500));
    }

    public function backgroundFinished(ScheduledBackgroundTaskFinished $event): void
    {
        $this->safely(function () use ($event) {
            $row = DB::table('scheduled_task_runs')->where('task', ModuleSchedule::taskName($event->task))->where('status', 'running')->orderByDesc('id')->first();
            if ($row) {
                $this->update((int) $row->id, $event->task->exitCode === 0 ? 'succeeded' : 'failed', null, $row->started_at, $event->task->exitCode);
            }
        });
    }

    private function close(Event $task, string $status, ?string $message, ?int $duration = null): void
    {
        $id = $this->runs[spl_object_id($task)] ?? null;
        if ($id === null) {
            return;
        }
        unset($this->runs[spl_object_id($task)]);
        $this->safely(fn () => $this->update($id, $status, $message, null, $task->exitCode, $duration));
    }

    private function update(int $id, string $status, ?string $message, ?string $startedAt, ?int $exitCode, ?int $duration = null): void
    {
        DB::table('scheduled_task_runs')->where('id', $id)->update([
            'status' => $status, 'finished_at' => now(), 'exit_code' => $exitCode, 'message' => $message,
            'duration_ms' => $duration ?? ($startedAt ? max(0, (int) (now()->getTimestampMs() - Carbon::parse($startedAt)->getTimestampMs())) : null),
        ]);
    }

    public function prune(): int
    {
        return DB::table('scheduled_task_runs')->where('expression', '* * * * *')->where('status', 'succeeded')->where('started_at', '<', now()->subDay())->delete()
            + DB::table('scheduled_task_runs')->where('started_at', '<', now()->subDays(90))->delete();
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
