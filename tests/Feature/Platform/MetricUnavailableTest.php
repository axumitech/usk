<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\Monitoring\MetricsRecorder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 6 : une mesure absente reste absente (« Indisponible »), jamais un zéro ; l'écran est réservé au super admin. */
final class MetricUnavailableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        File::deleteDirectory(MetricsRecorder::directory());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(MetricsRecorder::directory());
        parent::tearDown();
    }

    public function test_without_samples_the_page_shows_no_invented_value(): void
    {
        config(['operations.metrics.enabled' => false]);
        $this->actingAs(User::factory()->create()->assignRole('super-admin'))
            ->get(route('dashboard.platform.monitoring'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('dashboard/platform/Monitoring')
                ->where('enabled', false)->where('latest', [])->where('traffic', null)
                ->where('series', fn ($series) => $series['http.requests'] === [])->where('live.database.up', true)
                ->where('rules', fn ($rules) => collect($rules)->firstWhere('id', 'disk')['state'] === 'unknown'
                    && collect($rules)->firstWhere('id', 'error_rate')['state'] === 'unknown'));
    }

    public function test_a_collected_minute_shows_up_with_its_freshness(): void
    {
        config(['operations.metrics.enabled' => true]);
        $this->artisan('usk:metrics-collect')->assertSuccessful();
        $this->actingAs(User::factory()->create()->assignRole('super-admin'))
            ->get(route('dashboard.platform.monitoring', ['period' => '24h']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('period', '24h')
                ->where('latest', fn ($latest) => $latest['db.latency_ms']['stale'] === false && isset($latest['system.disk_pct']['value']) && $latest['queue.pending']['value'] == 0)->where('live.collector.age', fn ($age) => $age < 120));
    }

    public function test_only_the_super_admin_sees_monitoring(): void
    {
        foreach (['admin', 'rector', 'professor', 'student'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role))->get(route('dashboard.platform.monitoring'))->assertForbidden();
        }
    }
}
