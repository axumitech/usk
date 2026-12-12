<?php

namespace Tests\Feature\Platform;

use App\Models\AcademicStructure\University;
use App\Models\Platform\SupportAccessGrant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** PR 11 : accès d'assistance motivé, approuvé par l'université, en lecture seule, limité dans le temps et révocable. */
final class SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        config(['platform.support_access.enabled' => true, 'security.monitoring.alert_recipients' => []]);
        University::create(['context_key' => 'current', 'code' => 'USK', 'name' => 'USK']);
        $this->platform = User::factory()->create(['password' => 'Mot-de-passe-1'])->assignRole('super-admin');
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    private function ask(int $minutes = 120, string $password = 'Mot-de-passe-1')
    {
        return $this->actingAs($this->platform)->post(route('dashboard.platform.support.request'), [
            'reason' => 'Diagnostic des inscriptions bloquées', 'duration' => $minutes, 'password' => $password,
        ]);
    }

    private function grant(): SupportAccessGrant
    {
        return SupportAccessGrant::query()->latest('id')->firstOrFail();
    }

    private function approve(): void
    {
        $this->actingAs($this->admin)->post(route('dashboard.admin.support-access.approve', $this->grant()), ['reason' => 'Accord du secrétariat'])->assertSessionHasNoErrors();
    }

    public function test_nothing_opens_without_a_reason_a_password_and_an_approval(): void
    {
        $this->actingAs($this->platform)->post(route('dashboard.platform.support.request'), ['reason' => 'court', 'duration' => 120, 'password' => 'Mot-de-passe-1'])
            ->assertSessionHasErrors('reason');
        $this->ask(password: 'faux')->assertSessionHasErrors('password');
        $this->ask(minutes: 600)->assertSessionHasErrors('duration');
        $this->assertDatabaseCount('support_access_grants', 0);

        $this->ask()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_support_access_requested', 'actor_id' => $this->platform->id]);
        $this->ask()->assertSessionHasErrors('reason'); // une seule demande ouverte à la fois
        $this->get(route('dashboard.admin.faculties.index'))->assertForbidden(); // en attente : rien n'est ouvert
    }

    public function test_an_approved_access_reads_the_administration_and_never_writes(): void
    {
        $this->ask();
        $this->actingAs($this->admin)->get(route('dashboard.admin.support-access.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard/supportAccess/Index')->where('grants.0.status', 'pending'));
        $this->approve();
        $this->assertDatabaseHas('academic_audits', ['action' => 'support_access_approved', 'actor_id' => $this->admin->id]);
        $this->assertDatabaseHas('security_events', ['event' => 'sensitive_change']);

        $this->actingAs($this->platform->fresh());
        // Les props partagées suivent la lecture : menus d'administration visibles, rôle réel inchangé.
        $this->get(route('dashboard.admin.faculties.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('supportAccess.role', 'requester')->where('supportAccess.scope', 'read')
                ->where('auth.user.administration', true)->where('auth.user.roles', ['super-admin'])
                ->where('auth.user.permissions', fn ($names) => collect($names)->contains('manage users')));
        $this->get(route('dashboard.admin.academic-structure.index'))->assertOk();
        $this->get(route('dashboard.platform.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.user.administration', false));
        $this->get(route('dashboard.index', ['espace' => 'administration']))->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard/index/Index'));
        $this->assertDatabaseHas('security_events', ['event' => 'support_access_used', 'user_id' => $this->platform->id]);

        $this->post(route('dashboard.admin.faculties.store'), ['name' => 'Faculté pirate'])->assertForbidden();
        $this->get(route('dashboard.admin.finance.export'))->assertForbidden();
        $this->get(route('dashboard.admin.support-access.index'))->assertForbidden();
        $this->assertSame(['super-admin'], $this->platform->fresh()->getRoleNames()->all(), 'aucun rôle n’est attribué en base');

        $this->actingAs($this->admin)->get(route('dashboard.admin.faculties.index'))
            ->assertInertia(fn (Assert $page) => $page->where('supportAccess.role', 'institution')->where('supportAccess.requester', $this->platform->full_name));
    }

    public function test_the_access_expires_by_itself(): void
    {
        $this->ask(60);
        $this->approve();
        $this->travel(59)->minutes();
        $this->actingAs($this->platform->fresh())->get(route('dashboard.admin.faculties.index'))->assertOk();
        $this->travel(2)->minutes();
        $this->actingAs($this->platform->fresh())->get(route('dashboard.admin.faculties.index'))->assertForbidden();
        $this->get(route('dashboard.platform.support'))->assertInertia(fn (Assert $page) => $page->where('active', null)->where('history.0.status', 'expired'));
    }

    public function test_the_university_revokes_and_the_requester_ends_early(): void
    {
        $this->ask();
        $this->approve();
        $this->actingAs($this->admin)->post(route('dashboard.admin.support-access.revoke', $this->grant()), ['reason' => 'Intervention terminée'])->assertSessionHasNoErrors();
        $this->actingAs($this->platform->fresh())->get(route('dashboard.admin.faculties.index'))->assertForbidden();
        $this->assertDatabaseHas('academic_audits', ['action' => 'support_access_revoked', 'actor_id' => $this->admin->id]);

        $this->ask();
        $this->approve();
        // Terminé depuis un écran d'administration : retour à la console, jamais vers la page devenue interdite.
        $this->actingAs($this->platform->fresh())->from(route('dashboard.admin.faculties.index'))->post(route('dashboard.platform.support.end', $this->grant()))
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard.platform.support'));
        $this->get(route('dashboard.admin.faculties.index'))->assertForbidden();
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_support_access_ended', 'actor_id' => $this->platform->id]);
    }

    public function test_refusal_needs_a_reason_and_only_the_university_admin_decides(): void
    {
        $this->ask();
        $grant = $this->grant();
        $this->actingAs($this->admin)->post(route('dashboard.admin.support-access.refuse', $grant), ['reason' => 'non'])->assertSessionHasErrors('reason');
        foreach (['academic-secretary', 'dean', 'finance-officer', 'rector', 'student'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role))->post(route('dashboard.admin.support-access.approve', $grant))->assertForbidden();
        }
        $this->actingAs($this->platform)->post(route('dashboard.admin.support-access.approve', $grant))->assertForbidden();
        $this->actingAs($this->admin)->post(route('dashboard.admin.support-access.refuse', $grant), ['reason' => 'Pas de besoin identifié'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('dashboard.admin.support-access.approve', $grant))->assertSessionHasErrors('reason');
        $this->actingAs($this->platform)->get(route('dashboard.admin.faculties.index'))->assertForbidden();
        $this->assertDatabaseHas('academic_audits', ['action' => 'support_access_refused']);
    }

    public function test_the_switch_and_the_command_close_every_access(): void
    {
        $this->ask();
        $this->approve();
        config(['platform.support_access.enabled' => false]);
        $this->actingAs($this->platform->fresh())->get(route('dashboard.admin.faculties.index'))->assertForbidden();
        $this->ask()->assertSessionHasErrors('reason');

        config(['platform.support_access.enabled' => true]);
        $this->artisan('usk:support-access-revoke-all', ['--reason' => 'court'])->assertFailed();
        $this->artisan('usk:support-access-revoke-all', ['--reason' => 'Retour arrière de la PR 11'])->expectsOutput('1 accès d’assistance révoqué(s).')->assertSuccessful();
        $this->actingAs($this->platform->fresh())->get(route('dashboard.admin.faculties.index'))->assertForbidden();
        $this->assertSame(1, DB::table('academic_audits')->where('action', 'support_access_revoked')->whereNull('actor_id')->count());
    }

    public function test_a_stale_request_can_no_longer_be_approved(): void
    {
        $this->ask();
        $this->travel(25)->hours();
        $this->actingAs($this->admin)->post(route('dashboard.admin.support-access.approve', $this->grant()))->assertSessionHasErrors('reason');
        $this->ask()->assertSessionHasNoErrors(); // une demande périmée n'empêche pas d'en refaire une
    }
}
