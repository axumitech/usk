<?php

namespace Tests\Feature\Platform;

use App\Models\AcademicStructure\University;
use App\Models\User;
use App\Modules\Platform\Application\InstitutionStatus;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** PR 3 : statuts de l'établissement, sessions arrêtées, données intactes, super administrateur jamais bloqué. */
final class InstitutionSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->student = User::factory()->create()->assignRole('student');
        University::create(['context_key' => 'current', 'code' => 'USK', 'name' => 'USK', 'is_active' => true, 'revision' => 3]);
    }

    /** @return TestResponse<Response> */
    private function change(string $status, int $revision, bool $signOut = false, string $reason = 'Recette de la PR 3')
    {
        return $this->actingAs($this->platform)->post(route('dashboard.platform.institution.status'), ['status' => $status, 'revision' => $revision, 'reason' => $reason, 'sign_out' => $signOut]);
    }

    public function test_suspension_closes_the_application_to_everyone_but_the_super_admin(): void
    {
        $this->change(InstitutionStatus::SUSPENDED, 3, reason: 'Retard de paiement de la licence')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('universities', ['status' => 'suspended', 'is_active' => false, 'suspension_reason' => 'Retard de paiement de la licence', 'revision' => 4]);

        foreach ([$this->student, $this->admin] as $user) {
            $this->actingAs($user)->get('/app/dashboard')->assertStatus(503)->assertInertia(fn (AssertableInertia $page) => $page
                ->component('dashboard/platform/Unavailable')->where('status', 'suspended')->where('reason', 'Retard de paiement de la licence'));
            $this->actingAs($user)->post('/app/dashboard/account/two-factor')->assertStatus(503);
            $this->actingAs($user)->postJson('/api/site', [])->assertStatus(503);
        }
        $this->actingAs($this->platform)->get('/app/dashboard/platform')->assertOk();
        $this->actingAs($this->platform)->get(route('dashboard.platform.institution.edit'))->assertOk();
    }

    public function test_public_site_login_and_logout_stay_open(): void
    {
        $this->change(InstitutionStatus::SUSPENDED, 3)->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/')->assertOk();
        $this->get('/app/login')->assertOk();
        $this->get('/app/dashboard')->assertRedirect('/app/login');
        $this->actingAs($this->student)->post('/app/logout')->assertRedirect();
    }

    public function test_setup_lets_the_administration_in_and_maintenance_does_not(): void
    {
        $this->change(InstitutionStatus::SETUP, 3)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/app/dashboard')->assertOk();
        $this->actingAs($this->student)->get('/app/dashboard')->assertStatus(503);
        $this->assertDatabaseHas('universities', ['status' => 'setup', 'is_active' => true]);

        $this->change(InstitutionStatus::MAINTENANCE, 4)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/app/dashboard')->assertStatus(503);
    }

    public function test_sign_out_revokes_only_the_excluded_accounts(): void
    {
        config(['session.driver' => 'database']);
        foreach ([$this->platform, $this->admin, $this->student] as $user) {
            DB::table('sessions')->insert(['id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
            DB::table('personal_access_tokens')->insert(['tokenable_type' => $user->getMorphClass(), 'tokenable_id' => $user->id, 'name' => 'mobile', 'token' => hash('sha256', 'token-'.$user->id), 'abilities' => '["*"]']);
        }
        $before = $this->student->fresh()->getRememberToken();
        User::factory()->create()->assignRole('student'); // sans session : écarté mais pas compté comme déconnecté

        $this->change(InstitutionStatus::SETUP, 3, signOut: true)->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, '1 compte(s) déconnecté(s)'));

        $this->assertSame(['session-'.$this->platform->id, 'session-'.$this->admin->id], DB::table('sessions')->where('id', 'like', 'session-%')->orderBy('user_id')->pluck('id')->all());
        $this->assertSame([$this->platform->id, $this->admin->id], DB::table('personal_access_tokens')->orderBy('tokenable_id')->pluck('tokenable_id')->map(fn ($id) => (int) $id)->all());
        $this->assertNotSame($before, $this->student->fresh()->getRememberToken());
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_institution_status_changed', 'reason' => 'Recette de la PR 3']);
    }

    public function test_without_sign_out_sessions_stop_at_their_next_request_only(): void
    {
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'student-session', 'user_id' => $this->student->id, 'payload' => '', 'last_activity' => time()]);
        $this->change(InstitutionStatus::SUSPENDED, 3)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sessions', ['id' => 'student-session']);
    }

    public function test_reactivation_restores_access_and_keeps_every_row(): void
    {
        $ignored = ['universities', 'academic_audits', 'security_events', 'sessions', 'cache', 'cache_locks', 'jobs'];
        $snapshot = fn () => collect(Schema::getTableListing(schemaQualified: false))
            ->reject(fn ($table) => in_array($table, $ignored, true) || str_starts_with($table, 'sqlite_'))
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
        $rows = $snapshot();

        $this->change(InstitutionStatus::SUSPENDED, 3)->assertSessionHasNoErrors();
        $this->change(InstitutionStatus::ACTIVE, 4, reason: 'Licence réglée, réouverture')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('universities', ['status' => 'active', 'is_active' => true, 'suspended_at' => null, 'suspension_reason' => null]);
        $this->actingAs($this->student)->get('/app/dashboard')->assertOk();
        $this->assertSame($rows, $snapshot());
        $this->assertSame(
            [['active', 'suspended'], ['suspended', 'active']],
            DB::table('academic_audits')->where('action', 'platform_institution_status_changed')->orderBy('id')->get()
                ->map(fn ($row) => [json_decode($row->data, true)['from'], json_decode($row->data, true)['to']])->all(),
        );
    }

    public function test_stale_revision_same_status_and_other_roles_are_refused(): void
    {
        $this->change(InstitutionStatus::SUSPENDED, 2)->assertSessionHasErrors('revision');
        $this->change(InstitutionStatus::ACTIVE, 3)->assertSessionHasErrors('status');
        $this->actingAs($this->admin)->post(route('dashboard.platform.institution.status'), ['status' => 'suspended', 'revision' => 3, 'reason' => 'Tentative non autorisée'])->assertForbidden();
        $this->assertDatabaseHas('universities', ['status' => 'active', 'revision' => 3]);
    }
}
