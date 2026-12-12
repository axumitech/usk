<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\FeatureManager;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** PR 2a : le catalogue montre ce que sert chaque module, historise les maintenances et reprend les pauses existantes. */
final class ModuleImpactPreviewTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_12_110000_create_module_states_tables.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_the_catalog_shows_the_real_impact_of_each_module(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('super-admin'));

        $this->get(route('dashboard.platform.modules.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/platform/Modules')
            ->has('modules', 13)
            ->where('modules.0.essential', true)
            ->where('modules.12.essential', false)
            ->where('impact.finance.tasks', ['student:apply-effective-tuition-tariffs', 'student:apply-effective-fee-tariffs'])
            ->where('impact.finance.notifications', ['FinancialOperationNotice'])
            ->where('impact.admissions.dependents', fn ($dependents) => collect(['enrollments', 'finance', 'teaching', 'resources', 'results', 'documents'])->diff($dependents)->isEmpty())
            ->where('impact.results.pages', fn (int $pages) => $pages > 5)
            ->where('impact.teaching.sample', fn ($sample) => collect($sample)->every(fn ($uri) => str_starts_with($uri, '/app/dashboard/')))
            ->has('history', 0));
    }

    public function test_an_essential_module_cannot_be_closed(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('super-admin'));

        $this->post(route('dashboard.platform.module', 'identity'), ['state' => 'maintenance', 'revision' => 0, 'reason' => 'Essai de fermeture d’un socle'])
            ->assertSessionHasErrors('module');
        $this->post(route('dashboard.platform.module', 'inconnu'), ['state' => 'maintenance', 'revision' => 0, 'reason' => 'Module qui n’existe pas'])->assertNotFound();
        $this->assertDatabaseCount('module_states', 0);
        $this->assertDatabaseCount('platform_module_pauses', 0);
    }

    public function test_maintenance_is_recorded_with_history_and_mirrored_for_rollback(): void
    {
        $platform = User::factory()->create()->assignRole('super-admin');
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($platform)->post(route('dashboard.platform.module', 'results'), ['state' => 'maintenance', 'revision' => 0, 'reason' => 'Recalcul des moyennes en cours'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('module_states', ['module' => 'results', 'state' => 'maintenance', 'revision' => 1, 'changed_by' => $platform->id]);
        $this->assertDatabaseHas('module_state_changes', ['module' => 'results', 'from_state' => 'enabled', 'to_state' => 'maintenance']);
        $this->assertDatabaseHas('platform_module_pauses', ['module' => 'results', 'paused_by' => $platform->id]);

        $this->post(route('dashboard.platform.module', 'results'), ['state' => 'maintenance', 'revision' => 1, 'reason' => 'Deuxième demande identique'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('module_state_changes', 1);

        $this->actingAs($admin)->get('/app/dashboard/admin/assessments')->assertStatus(503);
        $this->get('/app/dashboard/admin/finance')->assertOk();

        $this->actingAs($platform)->post(route('dashboard.platform.module', 'results'), ['state' => 'enabled', 'revision' => 1, 'reason' => 'Moyennes vérifiées et justes'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('module_states', ['module' => 'results', 'state' => 'enabled', 'revision' => 2]);
        $this->assertDatabaseMissing('platform_module_pauses', ['module' => 'results']);
        $this->assertSame(2, DB::table('module_state_changes')->count());
        $this->assertSame(2, DB::table('academic_audits')->whereIn('action', ['platform_module_paused', 'platform_module_resumed'])->count());

        $this->get(route('dashboard.platform.modules.index'))->assertInertia(fn (Assert $page) => $page
            ->has('history', 2)->where('history.0.to', 'enabled')->where('history.1.to', 'maintenance'));
        $this->actingAs($admin)->get('/app/dashboard/admin/assessments')->assertOk();
    }

    public function test_existing_pauses_are_taken_over_and_rollback_leaves_them_intact(): void
    {
        $migration = require database_path(self::MIGRATION);
        $migration->down();
        $platform = User::factory()->create();
        DB::table('platform_module_pauses')->insert(['module' => 'finance', 'reason' => 'Correction du calcul des soldes', 'paused_by' => $platform->id, 'created_at' => now(), 'updated_at' => now()]);

        $migration->up();
        app(FeatureManager::class)->forget();
        $this->assertDatabaseHas('module_states', ['module' => 'finance', 'state' => 'maintenance', 'reason' => 'Correction du calcul des soldes', 'changed_by' => $platform->id]);
        $this->assertDatabaseHas('module_state_changes', ['module' => 'finance', 'to_state' => 'maintenance']);
        $this->assertSame('Correction du calcul des soldes', app(FeatureManager::class)->maintenance('finance')['reason'] ?? null);

        $migration->down();
        $this->assertDatabaseHas('platform_module_pauses', ['module' => 'finance', 'reason' => 'Correction du calcul des soldes']);
        $migration->up();
    }
}
