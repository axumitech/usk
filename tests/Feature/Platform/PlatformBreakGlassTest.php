<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** PR 5 : deux super administrateurs actifs au minimum ; récupération depuis le serveur, motivée et auditée. */
final class PlatformBreakGlassTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_the_second_to_last_super_admin_cannot_be_suspended(): void
    {
        [$first, $second] = User::factory()->count(2)->create()->each->assignRole('super-admin')->all();
        $this->actingAs($first)->post(route('dashboard.platform.accounts.suspend', $second), ['reason' => 'Essai sur le compte de secours'])
            ->assertSessionHasErrors(['account' => 'Refusé : la plateforme doit garder au moins deux super administrateurs actifs (compte de secours). Désignez-en un autre avant de suspendre celui-ci.']);
        $this->assertNull($second->fresh()->deactivated_at);
        $this->assertDatabaseMissing('academic_audits', ['action' => 'platform_account_suspended']);
    }

    public function test_with_three_super_admins_one_can_be_suspended(): void
    {
        [$first, $second, $third] = User::factory()->count(3)->create()->each->assignRole('super-admin')->all();
        $this->actingAs($first)->post(route('dashboard.platform.accounts.suspend', $third), ['reason' => 'Départ de la personne'])->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.accounts.suspend', $second), ['reason' => 'Plus que deux comptes'])->assertSessionHasErrors('account');
        $this->assertDatabaseHas('security_events', ['event' => 'sensitive_change', 'user_id' => $first->id]);
    }

    public function test_recovery_command_reactivates_a_suspended_super_admin(): void
    {
        $locked = User::factory()->create(['email' => 'secours@usk.test', 'deactivated_at' => now()])->assignRole('super-admin');

        $this->artisan('usk:platform-recover', ['email' => 'secours@usk.test'])->assertFailed();
        $this->artisan('usk:platform-recover', ['email' => 'secours@usk.test', '--reason' => 'Identité vérifiée en présence par le recteur'])
            ->expectsConfirmation('Réactiver le super administrateur secours@usk.test ?', 'yes')->assertSuccessful();

        $this->assertNull($locked->fresh()->deactivated_at);
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_account_recovered', 'entity_id' => $locked->id, 'actor_id' => null]);
        $this->artisan('usk:audit-verify')->assertSuccessful();
    }

    public function test_recovery_command_refuses_other_accounts(): void
    {
        User::factory()->create(['email' => 'etudiant@usk.test', 'deactivated_at' => now()])->assignRole('student');
        $this->artisan('usk:platform-recover', ['email' => 'etudiant@usk.test', '--reason' => 'Tentative de détournement'])->assertFailed();
        $this->assertNotNull(User::where('email', 'etudiant@usk.test')->value('deactivated_at'));
        $this->assertSame(0, DB::table('academic_audits')->count());
    }
}
