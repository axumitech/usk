<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Support\UniversityRoles;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Console plateforme (PR 1) : chaque section est réservée au super administrateur et reprend les fonctions existantes. */
final class PlatformAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'dashboard.platform.index' => 'dashboard/platform/Index',
        'dashboard.platform.institution.edit' => 'dashboard/platform/Institution',
        'dashboard.platform.modules.index' => 'dashboard/platform/Modules',
        'dashboard.platform.logs' => 'dashboard/platform/Logs',
        'dashboard.platform.administrators.index' => 'dashboard/platform/Administrators',
        'dashboard.platform.operations' => 'dashboard/platform/Operations',
        'dashboard.platform.branding' => 'dashboard/platform/Branding',
        'dashboard.platform.settings' => 'dashboard/platform/Settings',
        'dashboard.platform.support' => 'dashboard/platform/Support',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_super_admin_opens_every_section_without_student_or_financial_data(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('super-admin'));
        foreach (self::PAGES as $route => $component) {
            $this->get(route($route))->assertOk()->assertInertia(fn (Assert $page) => $page->component($component)
                ->missing('students')->missing('finance')->missing('enrollments'));
        }
        $this->get(route('dashboard.platform.index'))->assertInertia(fn (Assert $page) => $page
            ->has('institution')->has('health')->has('overview.indicators', 10)->has('logs')->has('activity'));
        $this->get(route('dashboard.platform.logs', ['level' => 'warning']))->assertInertia(fn (Assert $page) => $page->where('logLevel', 'warning'));
        $this->get(route('dashboard.platform.logs', ['level' => 'inconnu']))->assertInertia(fn (Assert $page) => $page->where('logLevel', 'all'));
    }

    public function test_the_fourteen_other_roles_are_refused_on_every_page_and_action(): void
    {
        $roles = array_values(array_diff(array_keys(UniversityRoles::GRANTS), ['super-admin']));
        $this->assertCount(14, $roles);
        $writes = [
            ['put', route('dashboard.platform.institution')], ['post', route('dashboard.platform.delegate')],
            ['post', route('dashboard.platform.module', 'finance')], ['post', route('dashboard.platform.refresh')],
            ['put', route('dashboard.platform.branding.draft')], ['post', route('dashboard.platform.branding.publish')],
        ];
        foreach ($roles as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            foreach (array_keys(self::PAGES) as $route) {
                $this->get(route($route))->assertForbidden();
            }
            foreach ($writes as [$method, $url]) {
                $this->{$method}($url, ['reason' => 'Tentative non autorisée'])->assertForbidden();
            }
        }
    }

    public function test_the_platform_sections_require_their_own_permission(): void
    {
        $platform = User::factory()->create()->assignRole('super-admin');
        $this->assertTrue($platform->can('view platform monitoring'));
        foreach (UniversityRoles::PLATFORM_CONSOLE as $permission) {
            $this->assertTrue($platform->can($permission), $permission);
        }
        foreach (array_diff(array_keys(UniversityRoles::GRANTS), ['super-admin']) as $role) {
            $this->assertEmpty(array_intersect(UniversityRoles::GRANTS[$role], UniversityRoles::PLATFORM_CONSOLE), $role);
        }
    }

    public function test_institution_identity_is_saved_from_its_own_page_with_revision_and_reason(): void
    {
        $platform = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($platform)->from(route('dashboard.platform.institution.edit'))
            ->put(route('dashboard.platform.institution'), ['code' => 'USK', 'name' => 'Université Simon Kimbangu', 'acronym' => 'USK', 'revision' => 0, 'reason' => 'court'])
            ->assertSessionHasErrors('reason');
        $this->put(route('dashboard.platform.institution'), ['code' => 'USK', 'name' => 'Université Simon Kimbangu', 'acronym' => 'USK', 'revision' => 0, 'reason' => 'Identité officielle de l’installation'])
            ->assertRedirect(route('dashboard.platform.institution.edit'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('universities', ['context_key' => 'current', 'code' => 'USK']);
        $this->assertDatabaseHas('academic_audits', ['action' => 'academic_structure_university_saved', 'actor_id' => $platform->id]);
        $this->get(route('dashboard.platform.institution.edit'))->assertInertia(fn (Assert $page) => $page->where('institution.code', 'USK'));
    }

    public function test_permission_cache_refresh_is_audited(): void
    {
        $platform = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($platform)->post(route('dashboard.platform.refresh'), ['reason' => 'Après mise à jour des permissions'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_permission_cache_refreshed', 'actor_id' => $platform->id]);
    }
}
