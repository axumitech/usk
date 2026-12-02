<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class ErrorPagesAndLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_framework_message_has_a_french_version(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $english = Arr::except(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"), ['custom', 'attributes']);
            $french = Arr::dot(require lang_path("fr/{$file}.php"));
            foreach (array_keys(Arr::dot($english)) as $key) {
                $this->assertNotEmpty($french[$key] ?? null, "{$file}.{$key}");
            }
        }
    }

    public function test_no_raw_key_reaches_the_user(): void
    {
        $this->assertSame('fr', app()->getLocale());
        $errors = Validator::make(['email' => 'x', 'reason' => 'a'], ['email' => 'email', 'reason' => 'min:10', 'title' => 'required'])->errors();
        $this->assertSame('Le champ adresse e-mail doit être une adresse e-mail valide.', $errors->first('email'));
        $this->assertSame('Le champ motif doit contenir au moins 10 caractères.', $errors->first('reason'));
        $this->assertSame('Le champ titre est obligatoire.', $errors->first('title'));
        $links = collect((new LengthAwarePaginator([1], 30, 10))->toArray()['links'])->pluck('label');
        $this->assertStringContainsString('Précédent', $links->first());
        $this->assertStringContainsString('Suivant', $links->last());
    }

    public function test_refused_missing_expired_and_throttled_pages_offer_a_way_back(): void
    {
        foreach ([403 => 'Accès non autorisé', 404 => 'Page introuvable', 419 => 'Page expirée', 429 => 'Trop de demandes'] as $status => $title) {
            Route::middleware('web')->get('/app/essai-'.$status, fn () => abort($status));
            $response = $this->actingAs(User::factory()->create())->from('/app/dashboard/profile')->get('/app/essai-'.$status)->assertStatus($status);
            $response->assertSee($title)->assertSee('Retour à mon espace')->assertSee('href="/app/dashboard"', false);
        }
        $this->get('/adresse-inconnue')->assertNotFound()->assertSee('Accueil')->assertDontSee('Retour à mon espace');
    }

    public function test_an_unknown_space_address_never_asks_a_signed_in_person_to_sign_in(): void
    {
        // The router answers before the session starts, so the way back opens the space itself.
        $this->actingAs(User::factory()->create())->get('/app/dashboard/adresse-inconnue-ordre-02')->assertNotFound()
            ->assertDontSee('Se connecter')->assertSee('href="/app/dashboard"', false)->assertSee('/assets/usk/logo.png', false);
        $this->get('/app/adresse-inconnue')->assertNotFound()->assertDontSee('Se connecter');
    }

    public function test_only_messages_written_by_the_application_are_shown(): void
    {
        Route::middleware('web')->get('/app/motif', fn () => abort(403, 'La consultation des cours est ouverte après confirmation.'));
        Route::middleware('web')->get('/app/technique', fn () => throw new \Illuminate\Auth\Access\AuthorizationException('This action is unauthorized.'));
        Route::middleware('web')->get('/app/motif-html', fn () => abort(403, '<script>alert(1)</script>'));
        $this->get('/app/motif')->assertForbidden()->assertSee('La consultation des cours est ouverte après confirmation.');
        $this->get('/app/technique')->assertForbidden()->assertDontSee('unauthorized')->assertSee('contactez l’administration');
        $this->get('/app/motif-html')->assertForbidden()->assertDontSee('<script>alert', false);
    }

    public function test_the_way_back_never_leaves_the_site(): void
    {
        Route::middleware('web')->get('/app/refus', fn () => abort(403));
        $this->get('/app/refus', ['referer' => 'https://exemple.test/piege'])->assertForbidden()->assertDontSee('exemple.test');
    }
}
