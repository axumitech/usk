<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\Operations\ScheduledTaskLedger;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/** PR 7 : chaque exécution planifiée est inscrite (durée, résultat) ; les déploiements aussi. */
final class ScheduledTaskRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_scheduled_run_is_recorded_with_its_duration_and_result(): void
    {
        $task = app(Schedule::class)->command('usk:security-prune')->dailyAt('03:30');
        event(new ScheduledTaskStarting($task));
        $task->exitCode = 0;
        event(new ScheduledTaskFinished($task, 1.5));

        $run = DB::table('scheduled_task_runs')->sole();
        $this->assertSame(['usk:security-prune', '30 3 * * *', 'succeeded', 1500], [$run->task, $run->expression, $run->status, (int) $run->duration_ms]);

        $failing = app(Schedule::class)->command('usk:audit-anchor')->daily();
        event(new ScheduledTaskStarting($failing));
        event(new ScheduledTaskFailed($failing, new RuntimeException('Ancre injoignable')));
        $this->assertDatabaseHas('scheduled_task_runs', ['task' => 'usk:audit-anchor', 'status' => 'failed', 'message' => 'Ancre injoignable']);

        $exit = app(Schedule::class)->command('usk:backup-check')->daily();
        event(new ScheduledTaskStarting($exit));
        $exit->exitCode = 1;
        event(new ScheduledTaskFinished($exit, 0.2));
        $this->assertDatabaseHas('scheduled_task_runs', ['task' => 'usk:backup-check', 'status' => 'failed', 'exit_code' => 1]);
    }

    public function test_the_operations_page_lists_tasks_and_deployments(): void
    {
        $this->seed(RolePermissionSeeder::class);
        DB::table('scheduled_task_runs')->insert([
            ['task' => 'usk:backup', 'expression' => '0 2 * * *', 'status' => 'failed', 'started_at' => now()->subDay(), 'finished_at' => now()->subDay(), 'duration_ms' => 10, 'exit_code' => 1, 'message' => null],
            ['task' => 'usk:backup', 'expression' => '0 2 * * *', 'status' => 'succeeded', 'started_at' => now()->subHour(), 'finished_at' => now()->subHour(), 'duration_ms' => 4200, 'exit_code' => 0, 'message' => null],
        ]);
        $this->artisan('usk:deployment-record', ['commit' => str_repeat('a1', 20), '--source' => 'ci', '--actor' => 'mulela'])->assertSuccessful();
        $this->artisan('usk:deployment-record', ['commit' => 'pas-un-commit'])->assertFailed();

        $this->actingAs(User::factory()->create()->assignRole('super-admin'))->get(route('dashboard.platform.operations'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('tasks', function ($tasks) {
                    $tasks = collect($tasks);
                    $backup = $tasks->firstWhere('task', 'usk:backup');

                    return $backup['status'] === 'succeeded' && $backup['failures'] === 1 && $backup['next'] !== null
                        && $tasks->firstWhere('task', 'usk:security-digest')['status'] === null;
                })
                ->where('release.deployments.0.commit', str_repeat('a1', 20))->where('release.deployments.0.actor', 'mulela'));
    }

    public function test_minute_successes_are_pruned_after_a_day(): void
    {
        DB::table('scheduled_task_runs')->insert([
            ['task' => 'usk:metrics-collect', 'expression' => '* * * * *', 'status' => 'succeeded', 'started_at' => now()->subDays(2)],
            ['task' => 'usk:metrics-collect', 'expression' => '* * * * *', 'status' => 'failed', 'started_at' => now()->subDays(2)],
            ['task' => 'usk:backup', 'expression' => '0 2 * * *', 'status' => 'succeeded', 'started_at' => now()->subDays(30)],
            ['task' => 'usk:backup', 'expression' => '0 2 * * *', 'status' => 'succeeded', 'started_at' => now()->subDays(100)],
        ]);
        $this->assertSame(2, app(ScheduledTaskLedger::class)->prune());
        $this->assertSame(2, DB::table('scheduled_task_runs')->count());
    }
}
