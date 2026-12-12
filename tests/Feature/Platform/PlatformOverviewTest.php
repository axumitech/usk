<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\PlatformIncidents;
use App\Modules\Platform\Application\PlatformOverview;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** PR 8 : chaque chiffre de la vue d'ensemble a une source et une heure ; une source absente donne null, jamais zéro. */
final class PlatformOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-overview-'.bin2hex(random_bytes(5));
        File::makeDirectory($this->root, 0700, true);
        config(['backup.directory' => $this->root, 'security.monitoring.alert_recipients' => []]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function page(string $period = '7d'): array
    {
        return app(PlatformOverview::class)->page($period);
    }

    private function indicator(string $key, string $period = '7d'): array
    {
        return collect($this->page($period)['indicators'])->firstWhere('key', $key);
    }

    public function test_every_indicator_names_a_known_source_and_the_page_carries_its_reading_time(): void
    {
        $page = $this->page();
        $this->assertNotEmpty($page['at']);
        $this->assertCount(10, $page['indicators']);
        foreach ($page['indicators'] as $indicator) {
            $this->assertArrayHasKey($indicator['source'], $page['sources'], $indicator['key']);
            $this->assertStringStartsWith('/app/dashboard/platform', $page['sources'][$indicator['source']]['href']);
        }
        foreach ($page['alerts'] as $alert) {
            $this->assertArrayHasKey($alert['source'], $page['sources'], $alert['title']);
        }
    }

    public function test_traffic_is_unavailable_without_metrics_never_zero(): void
    {
        $page = $this->page();
        $this->assertNull(collect($page['indicators'])->firstWhere('key', 'traffic')['value']);
        $this->assertNull($page['charts']['traffic']);

        $at = now('UTC')->subMinutes(5)->startOfMinute()->toDateTimeString();
        DB::table('metric_samples')->insert([
            ['metric' => 'http.requests', 'resolution' => 'minute', 'bucket_at' => $at, 'value' => 40, 'max' => 40, 'samples' => 1, 'meta' => null],
            ['metric' => 'http.5xx', 'resolution' => 'minute', 'bucket_at' => $at, 'value' => 2, 'max' => 2, 'samples' => 1, 'meta' => null],
        ]);
        $traffic = $this->indicator('traffic', '24h');
        $this->assertSame('40', $traffic['value']);
        $this->assertStringContainsString('2 erreur(s) serveur (5,00 %)', $traffic['detail']);
        $chart = $this->page('24h')['charts']['traffic'];
        $this->assertSame(40, array_sum(array_filter($chart['series']['requests'])));
        $this->assertContains(null, $chart['series']['requests'], 'les heures sans échantillon restent des trous');
    }

    public function test_login_figures_match_the_security_events(): void
    {
        $rows = [];
        foreach ([[1, 'login_succeeded'], [1, 'login_succeeded'], [2, 'login_failed'], [3, 'login_succeeded'], [10, 'login_succeeded']] as [$days, $event]) {
            $rows[] = ['event' => $event, 'severity' => 'info', 'created_at' => now()->subDays($days)->subMinutes(5)];
        }
        DB::table('security_events')->insert($rows);

        $page = $this->page('7d');
        $logins = collect($page['indicators'])->firstWhere('key', 'logins');
        $this->assertSame('3', $logins['value'], 'l’événement d’il y a 10 jours est hors période');
        $this->assertSame('1 échec(s) de connexion', $logins['detail']);
        $this->assertSame(3, array_sum($page['charts']['logins']['series']['succeeded']));
        $this->assertSame(1, array_sum($page['charts']['logins']['series']['failed']));
        $this->assertCount(8, $page['charts']['logins']['buckets'], '7 jours + le jour en cours, à zéro s’ils sont vides');
        $this->assertSame('4', $this->indicator('logins', '30d')['value']);
    }

    public function test_alerts_are_consolidated_with_critical_first(): void
    {
        app(PlatformIncidents::class)->raise('test:intrusion', 'Tentatives répétées sur un compte', 'critical', 'brute_force');
        app(FeatureManager::class)->change('admissions', 'maintenance', 'Réparation de l’import', $this->platform);

        $alerts = collect($this->page()['alerts']);
        $this->assertSame('critical', $alerts->first()['severity']);
        $this->assertSame('Tentatives répétées sur un compte', $alerts->firstWhere('source', 'security')['title']);
        $this->assertNotNull($alerts->first(fn ($alert) => str_starts_with($alert['title'], 'Module en maintenance : ')));
        $this->assertNotNull($alerts->firstWhere('title', 'Compte de secours manquant'), 'un seul super administrateur');
        $this->assertNotNull($alerts->firstWhere('title', 'Test de restauration à faire'));
        $this->assertSame('1', $this->indicator('incidents')['value']);

        User::factory()->create(['two_factor_confirmed_at' => now()])->assignRole('super-admin');
        $this->platform->forceFill(['two_factor_confirmed_at' => now()])->save();
        DB::table('backup_runs')->insert(['kind' => 'restore_test', 'trigger' => 'manual', 'status' => 'succeeded', 'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $titles = collect($this->page()['alerts'])->pluck('title');
        $this->assertNotContains('Compte de secours manquant', $titles);
        $this->assertNotContains('Test de restauration à faire', $titles);
    }

    public function test_the_page_validates_the_period_and_stays_reserved_to_the_platform(): void
    {
        $this->actingAs($this->platform)->get(route('dashboard.platform.index', ['period' => '30d']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard/platform/Index')->where('overview.period', '30d')->where('overview.unit', 'day')
                ->has('overview.indicators', 10)->has('overview.charts.logins.buckets', 31)->missing('students')->missing('finance'));
        $this->get(route('dashboard.platform.index', ['period' => '1y']))->assertInertia(fn (Assert $page) => $page->where('overview.period', '7d'));
        $this->get(route('dashboard.platform.index', ['period' => '24h']))->assertInertia(fn (Assert $page) => $page->where('overview.unit', 'hour'));

        $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('dashboard.platform.index'))->assertForbidden();
    }
}
