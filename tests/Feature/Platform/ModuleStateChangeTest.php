<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\FeatureManager;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** PR 2b : révision (deux onglets), dépendances, historique, données et droits conservés. */
final class ModuleStateChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($this->platform);
    }

    /** @return \Illuminate\Testing\TestResponse<\Symfony\Component\HttpFoundation\Response> */
    private function send(string $module, string $state, int $revision, string $reason = 'Recette de la PR 2b')
    {
        return $this->post(route('dashboard.platform.module', $module), ['state' => $state, 'revision' => $revision, 'reason' => $reason]);
    }

    public function test_a_second_tab_with_a_stale_revision_cannot_overwrite_the_first(): void
    {
        $this->send('documents', FeatureManager::MAINTENANCE, 0)->assertSessionHasNoErrors();
        $this->send('documents', FeatureManager::DISABLED, 0)->assertSessionHasErrors(['module' => 'Ce module a été modifié entre-temps (dans un autre onglet ou par un autre compte). Rechargez la page avant de recommencer.']);
        $this->assertDatabaseHas('module_states', ['module' => 'documents', 'state' => FeatureManager::MAINTENANCE, 'revision' => 1]);
        $this->send('documents', FeatureManager::DISABLED, 1)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('module_states', ['module' => 'documents', 'state' => FeatureManager::DISABLED, 'revision' => 2]);
    }

    public function test_dependencies_set_the_order_of_disabling_and_enabling(): void
    {
        $this->send('teaching', FeatureManager::DISABLED, 0)
            ->assertSessionHasErrors(['module' => 'Désactivez d’abord les modules qui en dépendent : « Ressources et travaux », « Évaluations et résultats ».']);
        $this->assertDatabaseCount('module_states', 0);

        $this->send('resources', FeatureManager::DISABLED, 0)->assertSessionHasNoErrors();
        $this->send('results', FeatureManager::DISABLED, 0)->assertSessionHasNoErrors();
        $this->send('teaching', FeatureManager::DISABLED, 0)->assertSessionHasNoErrors();

        $this->send('results', FeatureManager::ENABLED, 1)
            ->assertSessionHasErrors(['module' => 'Réactivez d’abord les modules dont il dépend : « Cours, horaires et présences ».']);
        $this->send('results', FeatureManager::MAINTENANCE, 1)->assertSessionHasErrors('module');
        $this->send('teaching', FeatureManager::MAINTENANCE, 1)->assertSessionHasNoErrors();
        $this->send('results', FeatureManager::ENABLED, 1)->assertSessionHasNoErrors();
    }

    public function test_every_change_is_historised_audited_and_mirrored_for_rollback(): void
    {
        $this->send('communication', FeatureManager::DISABLED, 0, 'Pas d’annonces cette année')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('platform_module_pauses', ['module' => 'communication', 'reason' => 'Pas d’annonces cette année']);
        $this->send('communication', FeatureManager::ENABLED, 1, 'Reprise des annonces')->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('platform_module_pauses', ['module' => 'communication']);

        $this->assertSame(
            [['enabled', 'disabled'], ['disabled', 'enabled']],
            DB::table('module_state_changes')->orderBy('id')->get()->map(fn ($row) => [$row->from_state, $row->to_state])->all(),
        );
        $this->assertSame(
            ['platform_module_disabled', 'platform_module_resumed'],
            DB::table('academic_audits')->whereIn('action', FeatureManager::AUDIT_ACTIONS)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_disabling_then_enabling_keeps_every_row_and_every_permission(): void
    {
        $ignored = ['module_states', 'module_state_changes', 'platform_module_pauses', 'academic_audits', 'security_events', 'sessions', 'cache', 'cache_locks', 'jobs'];
        $snapshot = function () use ($ignored) {
            return collect(Schema::getTableListing(schemaQualified: false))->reject(fn ($table) => in_array($table, $ignored, true) || str_starts_with($table, 'sqlite_'))
                ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
        };
        $permissions = fn () => Role::with('permissions')->get()->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();
        $admin = User::factory()->create()->assignRole('admin');
        [$rows, $grants] = [$snapshot(), $permissions()];

        foreach (['documents', 'communication', 'finance'] as $module) {
            $this->actingAs($this->platform);
            $this->send($module, FeatureManager::DISABLED, 0)->assertSessionHasNoErrors();
        }
        $this->assertTrue($admin->fresh()->can('manage academic finance'));
        $this->actingAs($admin)->get('/app/dashboard/admin/finance')->assertNotFound();

        foreach (['documents', 'communication', 'finance'] as $module) {
            $this->actingAs($this->platform);
            $this->send($module, FeatureManager::ENABLED, 1)->assertSessionHasNoErrors();
        }
        $this->assertSame($rows, $snapshot());
        $this->assertSame($grants, $permissions());
        $this->actingAs($admin)->get('/app/dashboard/admin/finance')->assertOk();
    }
}
