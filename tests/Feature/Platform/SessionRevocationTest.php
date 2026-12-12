<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 5 : sessions listées sans leur identifiant ; fermeture d'une session ou de toutes, effective immédiatement. */
final class SessionRevocationTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        $this->student = User::factory()->create()->assignRole('student');
        foreach (['phone-session', 'laptop-session'] as $i => $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $this->student->id, 'ip_address' => "198.51.100.{$i}", 'user_agent' => 'Navigateur '.$i, 'payload' => '', 'last_activity' => time() - $i]);
        }
        DB::table('personal_access_tokens')->insert(['tokenable_type' => $this->student->getMorphClass(), 'tokenable_id' => $this->student->id, 'name' => 'mobile', 'token' => hash('sha256', 't'), 'abilities' => '["*"]']);
    }

    /** @return list<array<string, mixed>> */
    private function sessions(): array
    {
        $sessions = [];
        $this->actingAs($this->platform)->get(route('dashboard.platform.accounts.show', $this->student))
            ->assertInertia(function (AssertableInertia $page) use (&$sessions) {
                $sessions = $page->toArray()['props']['account']['sessions'];
            });

        return $sessions;
    }

    public function test_sessions_are_listed_without_their_identifier(): void
    {
        $sessions = $this->sessions();
        $this->assertCount(2, $sessions);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $sessions[0]['reference']);
        $this->assertStringNotContainsString('phone-session', json_encode($sessions));
        $this->assertSame('198.51.100.0', $sessions[0]['ip']);
    }

    public function test_closing_one_session_keeps_the_others(): void
    {
        $reference = $this->sessions()[0]['reference'];
        $this->post(route('dashboard.platform.accounts.revoke', $this->student), ['reason' => 'Téléphone perdu', 'session' => $reference])->assertSessionHasNoErrors();

        $this->assertSame(['laptop-session'], DB::table('sessions')->where('user_id', $this->student->id)->pluck('id')->all());
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
        $this->post(route('dashboard.platform.accounts.revoke', $this->student), ['reason' => 'Deuxième tentative', 'session' => $reference])->assertSessionHasErrors('session');
    }

    public function test_closing_all_sessions_revokes_tokens_and_remember_me(): void
    {
        $before = $this->student->getRememberToken();
        $this->actingAs($this->platform)->post(route('dashboard.platform.accounts.revoke', $this->student), ['reason' => 'Compte partagé, on coupe tout'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_starts_with($message, '2 session(s)'));

        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->student->id)->count());
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertNotSame($before, $this->student->fresh()->getRememberToken());
        $this->assertNull($this->student->fresh()->deactivated_at, 'fermer les sessions ne suspend pas le compte');
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_sessions_revoked', 'entity_id' => $this->student->id, 'reason' => 'Compte partagé, on coupe tout']);
    }

    public function test_closing_ones_own_sessions_keeps_the_current_one(): void
    {
        DB::table('sessions')->insert(['id' => 'old-admin-session', 'user_id' => $this->platform->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->platform)->post(route('dashboard.platform.accounts.revoke', $this->platform), ['reason' => 'Je ferme mes autres appareils'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'old-admin-session']);
        $this->get(route('dashboard.platform.accounts.index'))->assertOk();
    }

    public function test_a_forged_reference_is_rejected(): void
    {
        $this->actingAs($this->platform)->post(route('dashboard.platform.accounts.revoke', $this->student), ['reason' => 'Référence forgée', 'session' => 'phone-session'])->assertSessionHasErrors('session');
        $this->assertSame(2, DB::table('sessions')->where('user_id', $this->student->id)->count());
    }
}
