<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get('/app/register');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/auth/Signup')
            ->where('nationalities.CD', 'République démocratique du Congo (RDC)')
            ->where('nationalities.CG', 'République du Congo (Congo-Brazzaville)'));
    }

    public function test_new_users_can_register()
    {
        $this->seed(RolePermissionSeeder::class);
        $response = $this->post('/app/register', [
            'first_name' => 'Test',
            'last_name' => 'User',
            'gender' => 'other',
            'nationality_code' => 'CD',
            'email' => 'test@example.com',
            'password' => 'Recette2026',
            'password_confirmation' => 'Recette2026',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard.index', absolute: false));
        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertSame('CD', $user->nationality_code);
        $this->assertSame('national', $user->feeCategoryFromNationality());
    }

    public function test_registration_succeeds_when_the_mail_server_is_unreachable(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->useUnreachableMailServer();

        $this->post('/app/register', [
            'first_name' => 'Test',
            'last_name' => 'User',
            'gender' => 'other',
            'nationality_code' => 'CD',
            'email' => 'sans-mail@example.com',
            'password' => 'Recette2026',
            'password_confirmation' => 'Recette2026',
        ])->assertRedirect(route('dashboard.index', absolute: false));

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'sans-mail@example.com']);
    }

    public function test_registration_rejects_missing_and_unrecognized_nationalities(): void
    {
        $account = [
            'first_name' => 'Test',
            'last_name' => 'User',
            'gender' => 'other',
            'email' => 'test@example.com',
            'password' => 'Recette2026',
            'password_confirmation' => 'Recette2026',
        ];

        $this->from('/app/register')->post('/app/register', $account)->assertSessionHasErrors('nationality_code');
        $this->post('/app/register', $account + ['nationality_code' => 'XX'])->assertSessionHasErrors('nationality_code');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => $account['email']]);
    }

    public function test_registration_says_when_the_email_already_exists(): void
    {
        User::factory()->create(['email' => 'deja@example.com']);

        $this->post('/app/register', [
            'first_name' => 'Test',
            'last_name' => 'User',
            'gender' => 'other',
            'nationality_code' => 'CD',
            'email' => ' Deja@Example.com ',
            'password' => 'Recette2026',
            'password_confirmation' => 'Recette2026',
        ])->assertRedirectToRoute('register.show')
            ->assertSessionHasErrors(['email' => 'Cette adresse email existe déjà. Connectez-vous ou utilisez une autre adresse.']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_validation_returns_to_the_form_when_the_previous_page_is_public(): void
    {
        $this->get('/app/register')->assertOk();
        $this->get('/')->assertOk();
        $this->post('/app/register', ['email' => 'adresse-invalide'], [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertRedirectToRoute('register.show')
            ->assertSessionHasErrors(['email' => 'Saisissez une adresse email valide.']);

        $this->get('/app/register')->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/auth/Signup')
            ->where('errors.email', 'Saisissez une adresse email valide.'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    private function useUnreachableMailServer(): void
    {
        // Port 1 : connexion refusée immédiatement, comme un SMTP arrêté ou mal configuré.
        config([
            'mail.default' => 'unreachable',
            'mail.mailers.unreachable' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2],
        ]);
    }
}
