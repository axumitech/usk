<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\Monitoring\PlatformAlerts;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 6 : une mesure ancienne est signalée et n'alimente plus les alertes ; une alerte ouvre puis résout son incident. */
final class MetricFreshnessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['operations.alerts.disk_percent' => 85, 'security.monitoring.alert_recipients' => []]);
    }

    private function disk(float $value, int $minutesAgo): void
    {
        DB::table('metric_samples')->insert(['metric' => 'system.disk_pct', 'resolution' => 'minute',
            'bucket_at' => CarbonImmutable::now('UTC')->startOfMinute()->subMinutes($minutesAgo)->toDateTimeString(), 'value' => $value, 'samples' => 1]);
    }

    private function rule(string $id): array
    {
        return collect(app(PlatformAlerts::class)->rules())->firstWhere('id', $id);
    }

    public function test_an_old_sample_is_flagged_stale_and_ignored_by_alerts(): void
    {
        $this->disk(97, 30);
        $this->assertSame('unknown', $this->rule('disk')['state']);
        $this->actingAs(User::factory()->create()->assignRole('super-admin'))->get(route('dashboard.platform.monitoring'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('latest', fn ($latest) => $latest['system.disk_pct']['stale'] === true && $latest['system.disk_pct']['value'] == 97));
    }

    public function test_a_full_disk_opens_one_incident_then_resolves_it(): void
    {
        $this->disk(97, 0);
        app(PlatformAlerts::class)->evaluate();
        app(PlatformAlerts::class)->evaluate();
        $incident = DB::table('platform_incidents')->where('fingerprint', hash('sha256', 'health:disk'))->first();
        $this->assertSame('open', $incident->status);
        $this->assertSame(2, (int) $incident->occurrences);
        $this->assertSame(1, DB::table('security_events')->where('event', 'platform_health_alert')->where('context', 'like', '%"disk"%')->count(), 'une seule alerte envoyée');

        DB::table('metric_samples')->delete();
        $this->disk(40, 0);
        app(PlatformAlerts::class)->evaluate();
        $incident = DB::table('platform_incidents')->where('id', $incident->id)->first();
        $this->assertSame('resolved', $incident->status);
        $this->assertNull($incident->resolved_by);
        $this->assertStringContainsString('Système : Résolu automatiquement', $incident->notes);
    }

    public function test_server_error_rate_needs_enough_requests(): void
    {
        $bucket = CarbonImmutable::now('UTC')->startOfMinute()->subMinutes(2)->toDateTimeString();
        DB::table('metric_samples')->insert([
            ['metric' => 'http.requests', 'resolution' => 'minute', 'bucket_at' => $bucket, 'value' => 10, 'samples' => 1],
            ['metric' => 'http.5xx', 'resolution' => 'minute', 'bucket_at' => $bucket, 'value' => 5, 'samples' => 1],
        ]);
        $this->assertSame('ok', $this->rule('error_rate')['state'], '5 erreurs sur 10 requêtes : trop peu pour conclure');
        DB::table('metric_samples')->where('metric', 'http.requests')->update(['value' => 40]);
        $this->assertSame('alert', $this->rule('error_rate')['state']);
    }

    public function test_scheduler_silence_is_detected(): void
    {
        Cache::put('usk:scheduler-heartbeat', now()->subMinutes(12)->toIso8601String(), 600);
        $this->assertSame('alert', $this->rule('scheduler')['state']);
        Cache::put('usk:scheduler-heartbeat', now()->toIso8601String(), 600);
        $this->assertSame('ok', $this->rule('scheduler')['state']);
    }
}
