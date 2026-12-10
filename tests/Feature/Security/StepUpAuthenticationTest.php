<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\RequireRecentTwoFactor;
use App\Models\User;
use App\Modules\Identity\Application\Services\Totp;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Lot E : un code récent est exigé avant les opérations sensibles, même dans une session déjà ouverte. */
final class StepUpAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private string $secret;

    private User $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        $service = app(TwoFactorAuthentication::class);
        $service->begin($this->platform);
        $this->secret = $this->platform->fresh()->two_factor_secret;
        $service->confirm($this->platform, Totp::code($this->secret, Totp::currentStep() - 1));
        $this->platform = $this->platform->fresh();
        $this->target = User::factory()->create()->assignRole('user');
    }

    private function delegate(): TestResponse
    {
        return $this->post(route('dashboard.platform.delegate'), ['email' => $this->target->email, 'operation' => 'grant',
            'reason' => 'Délégation de recette', 'current_password' => 'password']);
    }

    public function test_a_stolen_session_cannot_perform_a_sensitive_operation_without_a_fresh_code(): void
    {
        $this->actingAs($this->platform)->get(route('dashboard.platform.index'))->assertOk();

        $this->delegate()->assertRedirect(route('dashboard.account.two-factor.verify'));
        $this->assertFalse($this->target->fresh()->hasRole('admin'), 'opération non exécutée');
        $this->get(route('dashboard.account.two-factor.verify'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard/account/TwoFactorConfirm')->where('warning', fn ($warning) => str_contains($warning, 'Opération sensible')));

        $this->post(route('dashboard.account.two-factor.verify.store'), ['code' => '000000'])
            ->assertRedirect(route('dashboard.account.two-factor.verify'))->assertSessionHasErrors('code');
        $this->assertTrue(DB::table('security_events')->where('event', 'two_factor_failed')->where('user_id', $this->platform->id)->exists());

        $this->post(route('dashboard.account.two-factor.verify.store'), ['code' => Totp::code($this->secret, Totp::currentStep())])
            ->assertRedirect(route('dashboard.platform.index'));
        $this->delegate()->assertSessionHasNoErrors();
        $this->assertTrue($this->target->fresh()->hasRole('admin'));
        $this->assertTrue(DB::table('security_events')->where('event', 'step_up_confirmed')->exists());
    }

    public function test_the_confirmation_expires(): void
    {
        $this->actingAs($this->platform)->withSession([RequireRecentTwoFactor::SESSION => now()->getTimestamp()]);
        $this->travel(11)->minutes();

        $this->delegate()->assertRedirect(route('dashboard.account.two-factor.verify'));
        $this->assertFalse($this->target->fresh()->hasRole('admin'));
    }

    public function test_logging_in_with_the_second_factor_counts_as_a_fresh_confirmation(): void
    {
        $this->post('/app/login', ['email' => $this->platform->email, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.verify'), ['code' => Totp::code($this->secret, Totp::currentStep())])->assertRedirect();

        $this->delegate()->assertSessionHasNoErrors();
        $this->assertTrue($this->target->fresh()->hasRole('admin'));
    }

    public function test_api_clients_get_a_clear_refusal(): void
    {
        $this->actingAs($this->platform)->postJson(route('dashboard.platform.delegate'), [])
            ->assertForbidden()->assertJsonPath('confirm_url', route('dashboard.account.two-factor.verify'));
    }

    public function test_repeated_wrong_codes_close_the_session(): void
    {
        $this->actingAs($this->platform);
        foreach (range(1, 5) as $attempt) {
            $this->post(route('dashboard.account.two-factor.verify.store'), ['code' => '000000']);
        }
        $this->post(route('dashboard.account.two-factor.verify.store'), ['code' => Totp::code($this->secret, Totp::currentStep())])
            ->assertRedirect(route('login.show'));
        $this->assertGuest();
        $this->assertTrue(DB::table('security_events')->where('event', 'two_factor_locked')->exists());
    }

    public function test_ordinary_operations_and_accounts_without_mfa_are_unchanged(): void
    {
        $this->actingAs($this->platform)->put(route('dashboard.account.password'), ['current_password' => 'password',
            'password' => 'NouveauMotDePasse2026', 'password_confirmation' => 'NouveauMotDePasse2026'])->assertSessionHasNoErrors();

        $withoutMfa = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($withoutMfa)->delegate()->assertSessionHasNoErrors();
        $this->assertTrue($this->target->fresh()->hasRole('admin'), 'sans MFA (développement), aucune revalidation ; en production la MFA est obligatoire');
    }

    public function test_every_protected_operation_exists_and_is_a_write_route(): void
    {
        $routes = config('security.mfa.step_up_routes');
        $this->assertGreaterThanOrEqual(30, count($routes));
        foreach ($routes as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "route inconnue : {$name}");
            $this->assertEmpty(array_intersect($route->methods(), ['GET', 'HEAD']), "{$name} n’est pas une écriture");
            $this->assertContains(RequireRecentTwoFactor::class, $route->gatherMiddleware(), "{$name} non protégée");
        }
    }
}
