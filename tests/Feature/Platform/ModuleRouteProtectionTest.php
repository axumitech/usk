<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleInventory;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** PR 2b : un module désactivé ne sert plus aucune page, action ni téléchargement, à personne ; tout revient après réactivation. */
final class ModuleRouteProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
    }

    private function change(string $module, string $state): void
    {
        app(FeatureManager::class)->forget();
        $revision = app(FeatureManager::class)->revision($module);
        $this->actingAs($this->platform)->post(route('dashboard.platform.module', $module), ['state' => $state, 'revision' => $revision, 'reason' => 'Recette de la PR 2b'])
            ->assertSessionHasNoErrors();
    }

    public function test_a_disabled_module_answers_404_to_every_account_on_every_route(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->get('/app/dashboard/admin/finance')->assertOk();

        $this->change('finance', FeatureManager::DISABLED);

        $finance = collect(app(ModuleInventory::class)->routes())->where('module', 'finance');
        $this->assertGreaterThan(20, $finance->count());
        foreach ([$admin, $this->platform, User::factory()->create()->assignRole('student')] as $account) {
            $this->actingAs($account);
            foreach ($finance as $route) {
                $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route['uri']);
                $method = strtolower(explode('|', $route['method'])[0]);
                $status = $this->{$method}($uri)->getStatusCode();
                $this->assertSame(404, $status, $account->getRoleNames()->first()." {$method} {$uri} → {$status}");
            }
        }
        auth()->logout();
        $this->get('/app/dashboard/student/fees')->assertRedirect(route('login'));

        $this->actingAs($admin)->get('/app/dashboard/admin/enrollments')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('moduleAccess.disabled', ['finance'])->where('moduleAccess.paths', fn ($paths) => ($paths['app/dashboard/admin/finance'] ?? null) === 'finance'));

        $dashboard = fn () => json_encode($this->actingAs($admin)->get('/app/dashboard')->assertOk()->viewData('page')['props']['dashboard'] ?? null);
        $this->assertStringNotContainsString('admin\\/finance', (string) $dashboard(), 'Le tableau de bord ne pointe plus vers un module désactivé.');

        $this->change('finance', FeatureManager::ENABLED);
        $this->assertStringContainsString('admin\\/finance', (string) $dashboard());
        $this->actingAs($admin)->get('/app/dashboard/admin/finance')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('moduleAccess.disabled', [])->missing('moduleAccess.paths'));
    }

    public function test_maintenance_closes_pages_to_others_but_lets_the_super_admin_through(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->change('finance', FeatureManager::MAINTENANCE);

        $this->actingAs($admin)->get('/app/dashboard/admin/finance')->assertStatus(503);
        $this->post('/app/dashboard/admin/finance/tariffs', [])->assertSessionHasErrors('module');
        $this->get('/app/dashboard/admin/enrollments')->assertOk();
        $this->actingAs($this->platform)->get('/app/dashboard/admin/finance')->assertStatus(403);
    }

    public function test_essential_modules_stay_open_whatever_the_stored_state(): void
    {
        \Illuminate\Support\Facades\DB::table('module_states')->insert(['module' => 'identity', 'state' => FeatureManager::DISABLED, 'revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        app(FeatureManager::class)->forget();

        $this->get('/app/login')->assertOk();
        $this->actingAs($this->platform)->get(route('dashboard.platform.modules.index'))->assertOk();
        $this->assertSame(FeatureManager::ENABLED, app(FeatureManager::class)->state('identity'));
    }
}
