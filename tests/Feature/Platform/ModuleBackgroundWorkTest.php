<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleCatalog;
use App\Modules\Platform\Application\ModuleSchedule;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\StaffActionNotice;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

/** PR 2b : un module fermé ne fait plus tourner ses tâches planifiées ; désactivé, il n'envoie plus de notifications. */
final class ModuleBackgroundWorkTest extends TestCase
{
    use RefreshDatabase;

    private function setState(string $module, string $state): void
    {
        DB::table('module_states')->updateOrInsert(['module' => $module], ['state' => $state, 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        app(FeatureManager::class)->forget();
    }

    /** @return array<string, bool> tâche => la tâche tournerait maintenant */
    private function runnable(): array
    {
        $result = [];
        foreach (app(Schedule::class)->events() as $event) {
            $result[ModuleSchedule::taskName($event)] = $event->filtersPass($this->app);
        }

        return $result;
    }

    public function test_tasks_of_a_closed_module_are_skipped_and_resume_when_it_reopens(): void
    {
        $tasks = ModuleCatalog::MODULES['finance']['tasks'];
        foreach ($tasks as $task) {
            $this->assertTrue($this->runnable()[$task], $task);
        }

        foreach ([FeatureManager::MAINTENANCE, FeatureManager::DISABLED] as $state) {
            $this->setState('finance', $state);
            $runnable = $this->runnable();
            foreach ($tasks as $task) {
                $this->assertFalse($runnable[$task], "{$task} tourne alors que les finances sont en état {$state}.");
            }
            $this->assertTrue($runnable['usk:backup'], 'Les tâches des socles ne s’arrêtent jamais.');
            $this->assertTrue($runnable['assessment:publish-scheduled'], 'Les tâches des autres modules continuent.');
        }

        $this->setState('finance', FeatureManager::ENABLED);
        foreach ($tasks as $task) {
            $this->assertTrue($this->runnable()[$task], $task);
        }
    }

    public function test_a_disabled_module_sends_no_notification_while_maintenance_still_does(): void
    {
        $user = User::factory()->create();
        $sending = fn (string $class) => app('events')->until(new NotificationSending($user, (new ReflectionClass($class))->newInstanceWithoutConstructor(), 'database')) !== false;

        $this->assertTrue($sending(FinancialOperationNotice::class));
        $this->setState('finance', FeatureManager::MAINTENANCE);
        $this->assertTrue($sending(FinancialOperationNotice::class));
        $this->setState('finance', FeatureManager::DISABLED);
        $this->assertFalse($sending(FinancialOperationNotice::class));
        $this->assertTrue($sending(StaffActionNotice::class), 'Les notifications des socles partent toujours.');
        $this->setState('finance', FeatureManager::ENABLED);
        $this->assertTrue($sending(FinancialOperationNotice::class));
    }
}
