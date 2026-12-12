<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 5 : liste et fiche des comptes sans donnée métier ; suspension et réactivation motivées et auditées. */
final class AccountSupervisionTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create(['first_name' => 'Ana', 'last_name' => 'Plateforme'])->assignRole('super-admin');
        User::factory()->create()->assignRole('super-admin');
    }

    public function test_the_list_filters_accounts_by_name_role_state_and_mfa(): void
    {
        $student = User::factory()->create(['first_name' => 'Joël', 'last_name' => 'Etudiant', 'email' => 'joel@usk.test'])->assignRole('student');
        User::factory()->create(['deactivated_at' => now()])->assignRole('professor');
        $this->platform->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->platform);

        $this->get(route('dashboard.platform.accounts.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard/platform/Accounts')->where('accounts.total', 4)->where('breakGlass.active', 2)->where('breakGlass.with_mfa', 1));
        $this->get(route('dashboard.platform.accounts.index', ['q' => 'joël']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('accounts.total', 1)->where('accounts.data.0.id', $student->id)->where('accounts.data.0.roles', ['student']));
        $this->get(route('dashboard.platform.accounts.index', ['state' => 'suspended']))->assertInertia(fn (AssertableInertia $page) => $page->where('accounts.total', 1));
        $this->get(route('dashboard.platform.accounts.index', ['role' => 'super-admin', 'mfa' => 'on']))->assertInertia(fn (AssertableInertia $page) => $page->where('accounts.total', 1));
    }

    public function test_the_account_page_shows_no_student_record(): void
    {
        $student = User::factory()->create()->assignRole('student');
        DB::table('security_events')->insert(['event' => 'login_failed', 'severity' => 'warning', 'user_id' => $student->id, 'ip' => '203.0.113.9', 'created_at' => now()]);

        $this->actingAs($this->platform)->get(route('dashboard.platform.accounts.show', $student))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('dashboard/platform/Account')
                ->where('account.events.0.label', 'Connexion échouée')
                ->missing('account.password')->missing('account.matricule')->missing('account.enrollments')->missing('account.grades')->missing('account.payments')
                ->where('account', fn ($account) => array_keys($account->toArray()) === ['id', 'name', 'email', 'roles', 'active', 'suspended_at', 'last_login_at', 'mfa', 'last_login_ip', 'created_at', 'email_verified', 'sessions', 'sessionsReadable', 'events', 'history']));
    }

    public function test_suspend_then_reactivate_with_reason_and_audit(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $other = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->platform);

        $this->post(route('dashboard.platform.accounts.suspend', $other), ['reason' => 'court'])->assertSessionHasErrors('reason');
        $this->post(route('dashboard.platform.accounts.suspend', $other), ['reason' => 'Compte compromis signalé'])->assertSessionHasNoErrors();
        $this->assertNotNull($other->fresh()->deactivated_at);
        $this->actingAs($other->fresh())->get('/app/dashboard')->assertRedirect(route('login.show'));

        $this->actingAs($this->platform)->post(route('dashboard.platform.accounts.reactivate', $other), ['reason' => 'Mot de passe changé, accès rendu'])->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->deactivated_at);
        $this->assertSame(['platform_account_suspended', 'platform_account_reactivated'], DB::table('academic_audits')->where('entity_id', $other->id)->orderBy('id')->pluck('action')->all());
        $this->assertTrue($admin->fresh()->deactivated_at === null);
    }

    public function test_the_last_institutional_admin_and_ones_own_account_are_protected(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->platform);
        $this->post(route('dashboard.platform.accounts.suspend', $admin), ['reason' => 'Tentative sur le dernier admin'])->assertSessionHasErrors('account');
        $this->post(route('dashboard.platform.accounts.suspend', $this->platform), ['reason' => 'Auto-suspension refusée'])->assertSessionHasErrors('account');
        $this->assertNull($admin->fresh()->deactivated_at);
        $this->assertNull($this->platform->fresh()->deactivated_at);
    }

    public function test_only_the_super_admin_supervises_accounts(): void
    {
        $student = User::factory()->create()->assignRole('student');
        foreach (['admin', 'rector', 'student'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $this->get(route('dashboard.platform.accounts.index'))->assertForbidden();
            $this->post(route('dashboard.platform.accounts.suspend', $student), ['reason' => 'Tentative non autorisée'])->assertForbidden();
        }
        $this->assertNull($student->fresh()->deactivated_at);
    }
}
