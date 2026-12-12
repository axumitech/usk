<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Support\UniversityRoles;
use Database\Migrations\Support\InstitutionalAclJournal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** La migration de la console ajoute 8 permissions au seul super administrateur et se retire à l'identique. */
final class PlatformPermissionMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_12_100000_grant_platform_console_permissions.php';

    private const PREVIOUS = ['view platform', 'configure platform institution', 'delegate institutional administration', 'maintain permission cache'];

    /** Reproduit une installation en production avant cette mise à jour : 4 permissions de plateforme seulement. */
    private function before(): void
    {
        DB::table(InstitutionalAclJournal::TABLE)->where('step', 'platform-console')->delete();
        Permission::whereIn('name', UniversityRoles::PLATFORM_CONSOLE)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertEqualsCanonicalizing(self::PREVIOUS, Role::findByName('super-admin', 'web')->permissions->pluck('name')->all());
    }

    public function test_update_grants_the_eight_permissions_to_super_admin_only_and_rolls_back_exactly(): void
    {
        $this->before();
        $holder = User::factory()->create()->assignRole('super-admin');
        $others = Role::where('name', '!=', 'super-admin')->with('permissions')->get()->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()]);
        $migration = require database_path(self::MIGRATION);

        $migration->up();
        $migration->up();
        $this->assertEqualsCanonicalizing(UniversityRoles::GRANTS['super-admin'], Role::findByName('super-admin')->permissions->pluck('name')->all());
        $this->assertTrue($holder->fresh()->can('operate platform backups'));
        $this->assertEquals($others, Role::where('name', '!=', 'super-admin')->with('permissions')->get()->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()]));

        $migration->down();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertEqualsCanonicalizing(self::PREVIOUS, Role::findByName('super-admin')->permissions->pluck('name')->all());
        $this->assertSame(0, Permission::whereIn('name', UniversityRoles::PLATFORM_CONSOLE)->count());
        $this->assertTrue($holder->fresh()->hasRole('super-admin'));
        $this->assertDatabaseMissing(InstitutionalAclJournal::TABLE, ['step' => 'platform-console']);
    }

    public function test_rollback_refuses_when_a_new_permission_was_granted_outside_the_role(): void
    {
        $this->before();
        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $direct = User::factory()->create()->givePermissionTo('view platform security');
        try {
            $migration->down();
            $this->fail('Une permission accordée directement depuis doit survivre au retour arrière.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('divergent', $error->getMessage());
        }
        $this->assertTrue($direct->fresh()->can('view platform security'));
    }

    public function test_fresh_installation_already_has_the_permissions_and_the_step_is_neutral(): void
    {
        $this->assertEqualsCanonicalizing(UniversityRoles::GRANTS['super-admin'], Role::findByName('super-admin', 'web')->permissions->pluck('name')->all());
        (require database_path(self::MIGRATION))->down();
        $this->assertEqualsCanonicalizing(UniversityRoles::GRANTS['super-admin'], Role::findByName('super-admin', 'web')->permissions->pluck('name')->all());
    }
}
