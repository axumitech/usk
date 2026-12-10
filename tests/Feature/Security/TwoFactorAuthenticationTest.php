<?php

namespace Tests\Feature\Security;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Modules\Identity\Application\Services\Totp;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as ProviderUser;
use Tests\TestCase;

/** SEC-V06 : vérification en deux étapes (TOTP) pour les comptes du personnel. */
final class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    /** Compte avec MFA active ; le secret est renvoyé pour calculer les codes. */
    private function protectedUser(string $role = 'finance-officer'): array
    {
        $user = User::factory()->create()->assignRole($role);
        $service = app(TwoFactorAuthentication::class);
        $service->begin($user);
        $secret = $user->fresh()->two_factor_secret;
        $codes = $service->confirm($user, Totp::code($secret, Totp::currentStep() - 1));

        return [$user->fresh(), $secret, $codes];
    }

    public function test_totp_matches_the_rfc_6238_reference_vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // « 12345678901234567890 » en base32
        $this->assertSame('287082', Totp::code($secret, Totp::currentStep(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::currentStep(1111111109)));
        $this->assertSame('005924', Totp::code($secret, Totp::currentStep(1234567890)));
        $this->assertSame(32, strlen(Totp::generateSecret()));
    }

    public function test_a_code_cannot_be_replayed_and_old_codes_are_refused(): void
    {
        $secret = Totp::generateSecret();
        $now = 1_800_000_000;
        $code = Totp::code($secret, Totp::currentStep($now));
        $step = Totp::verify($secret, $code, null, $now);
        $this->assertNotNull($step);
        $this->assertNull(Totp::verify($secret, $code, $step, $now), 'rejeu du même code');
        $this->assertNull(Totp::verify($secret, Totp::code($secret, Totp::currentStep($now) - 3), null, $now), 'code trop ancien');
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
    }

    public function test_password_alone_does_not_open_a_session_for_a_protected_account(): void
    {
        [$user, $secret] = $this->protectedUser();

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get('/app/dashboard')->assertRedirect(route('login.show'));

        // Sans Referer (pages en no-referrer), l'erreur doit revenir sur l'écran du code, pas sur la connexion.
        $this->post('/app/two-factor-challenge', ['code' => '000000'])->assertRedirect(route('two-factor.challenge'))->assertSessionHasErrors('code');
        $this->post('/app/two-factor-challenge', ['code' => ''])->assertRedirect(route('two-factor.challenge'))->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->get('/app/two-factor-challenge')->assertOk();

        $this->post('/app/two-factor-challenge', ['code' => Totp::code($secret, Totp::currentStep())])->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_accepted_code_is_refused_on_the_next_sign_in(): void
    {
        [$user, $secret] = $this->protectedUser();
        $code = Totp::code($secret, Totp::currentStep());

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/app/two-factor-challenge', ['code' => $code])->assertRedirect(route('dashboard.index'));
        $this->post('/app/logout');

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/app/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_recovery_codes_work_once_and_are_audited(): void
    {
        [$user, , $codes] = $this->protectedUser();
        $this->assertCount(8, $codes);

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/app/two-factor-challenge', ['code' => strtoupper($codes[0])])->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticatedAs($user);
        $this->post('/app/logout');

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/app/two-factor-challenge', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertSame(7, app(TwoFactorAuthentication::class)->remainingRecoveryCodes($user->fresh()));
        $this->assertTrue(AcademicAudit::where('action', 'two_factor_recovery_code_used')->where('entity_id', $user->id)->exists());
    }

    public function test_repeated_wrong_codes_lock_the_challenge(): void
    {
        [$user, $secret] = $this->protectedUser();
        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        foreach (range(1, 5) as $attempt) {
            $this->post('/app/two-factor-challenge', ['code' => sprintf('%06d', $attempt)]);
        }
        $this->post('/app/two-factor-challenge', ['code' => Totp::code($secret, Totp::currentStep())])
            ->assertRedirect(route('login.show'))->assertSessionHasErrors('email');
        $this->assertGuest();

        // Repasser le mot de passe ne réinitialise pas le compteur du second facteur.
        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/app/two-factor-challenge', ['code' => Totp::code($secret, Totp::currentStep())])->assertRedirect(route('login.show'));
        $this->assertGuest();
    }

    public function test_challenge_requires_a_recent_password_step(): void
    {
        $this->get('/app/two-factor-challenge')->assertRedirect(route('login.show'));
        $this->post('/app/two-factor-challenge', ['code' => '123456'])->assertRedirect(route('login.show'));

        [$user] = $this->protectedUser();
        $this->post('/app/login', ['email' => $user->email, 'password' => 'password']);
        $this->travel(6)->minutes();
        $this->get('/app/two-factor-challenge')->assertRedirect(route('login.show'));
    }

    public function test_social_sign_in_also_requires_the_second_factor(): void
    {
        [$user] = $this->protectedUser();
        $provider = (new ProviderUser)->setRaw(['email_verified' => true])->map(['id' => 'provider-id', 'email' => $user->email, 'name' => 'Agent']);
        Socialite::shouldReceive('driver->user')->once()->andReturn($provider);

        $this->get('/auth/google/callback')->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
    }

    public function test_enrolment_needs_the_password_and_a_valid_code(): void
    {
        $user = User::factory()->create()->assignRole('dean');
        $this->actingAs($user);

        $this->post('/app/dashboard/account/two-factor', ['current_password' => 'wrong'])->assertRedirect(route('dashboard.account'))->assertSessionHasErrors('current_password');
        $this->assertNull($user->fresh()->two_factor_secret);

        $this->post('/app/dashboard/account/two-factor', ['current_password' => 'password'])->assertRedirect();
        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotNull($secret);
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'), 'secret chiffré en base');
        $this->get('/app/dashboard/account')->assertInertia(fn (Assert $page) => $page->where('twoFactor.enabled', false)->where('twoFactor.qrCode', fn ($qr) => str_starts_with($qr, 'data:image/svg+xml;base64,')));

        $this->post('/app/dashboard/account/two-factor/confirm', ['code' => '000000'])->assertRedirect(route('dashboard.account'))->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $this->post('/app/dashboard/account/two-factor/confirm', ['code' => Totp::code($secret, Totp::currentStep())])->assertRedirect();
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->get('/app/dashboard/account')->assertInertia(fn (Assert $page) => $page->where('twoFactor.enabled', true)->where('twoFactor.qrCode', null)->where('twoFactor.secret', null));
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
    }

    public function test_disabling_needs_the_password_and_a_code(): void
    {
        [$user, $secret] = $this->protectedUser('admin');
        $this->actingAs($user);

        $this->delete('/app/dashboard/account/two-factor', ['current_password' => 'password', 'code' => '000000'])->assertRedirect(route('dashboard.account'))->assertSessionHasErrors('code');
        $this->delete('/app/dashboard/account/two-factor', ['current_password' => 'wrong', 'code' => Totp::code($secret, Totp::currentStep())])->assertSessionHasErrors('current_password');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);

        $this->delete('/app/dashboard/account/two-factor', ['current_password' => 'password', 'code' => Totp::code($secret, Totp::currentStep())])->assertRedirect();
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
        $this->assertTrue(AcademicAudit::where('action', 'two_factor_disabled')->where('entity_id', $user->id)->exists());
    }

    public function test_enforcement_sends_privileged_roles_to_enrolment_only_when_enabled(): void
    {
        $finance = User::factory()->create()->assignRole('finance-officer');
        $student = User::factory()->create()->assignRole('student');

        $this->actingAs($finance)->get('/app/dashboard')->assertOk();

        config(['security.mfa.enforce' => true]);
        $this->actingAs($finance)->get('/app/dashboard')->assertRedirect(route('dashboard.account'));
        $this->actingAs($finance)->get('/app/dashboard/admin/finance')->assertRedirect(route('dashboard.account'));
        $this->actingAs($finance)->getJson('/app/dashboard/admin/finance')->assertForbidden();
        $this->actingAs($finance)->get('/app/dashboard/account')->assertOk();
        $this->actingAs($student)->get('/app/dashboard')->assertOk();

        [$enrolled] = $this->protectedUser('finance-officer');
        $this->actingAs($enrolled)->get('/app/dashboard')->assertOk();
    }

    public function test_operator_reset_requires_a_reason_and_is_audited(): void
    {
        [$user] = $this->protectedUser();

        $this->artisan('usk:two-factor-reset', ['email' => $user->email, '--reason' => 'court'])->assertFailed();
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);

        $this->artisan('usk:two-factor-reset', ['email' => strtoupper($user->email), '--reason' => 'Téléphone perdu, identité vérifiée au guichet'])
            ->expectsConfirmation("Réinitialiser la vérification en deux étapes de {$user->email} et fermer toutes ses sessions ?", 'yes')
            ->assertSuccessful();
        $this->assertNull($user->fresh()->two_factor_secret);
        $audit = AcademicAudit::where('action', 'two_factor_reset')->where('entity_id', $user->id)->first();
        $this->assertNotNull($audit);
        $this->assertNull($audit->actor_id);

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticatedAs($user);
    }

    /** Lot A : obligation MFA et sessions chiffrées par défaut en production, sans changer le développement local. */
    public function test_production_defaults_enforce_mfa_and_encrypt_sessions(): void
    {
        $load = fn (string $env, string $file) => (function () use ($env, $file) {
            putenv('APP_ENV='.$env);
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $env;

            return require base_path("config/{$file}.php");
        })();
        // Les défauts sont testés sans la valeur éventuelle d'un .env local.
        $saved = [];
        foreach (['SESSION_ENCRYPT', 'SECURITY_MFA_ENFORCE'] as $name) {
            $saved[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
        try {
            $this->assertTrue($load('production', 'security')['mfa']['enforce']);
            $this->assertTrue($load('production', 'session')['encrypt']);
            $this->assertFalse($load('local', 'security')['mfa']['enforce']);
            $this->assertFalse($load('local', 'session')['encrypt']);
        } finally {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
            foreach ($saved as $name => [$env, $envArray, $server]) {
                if ($env !== false) {
                    putenv($name.'='.$env);
                }
                if ($envArray !== null) {
                    $_ENV[$name] = $envArray;
                }
                if ($server !== null) {
                    $_SERVER[$name] = $server;
                }
            }
        }
    }
}
