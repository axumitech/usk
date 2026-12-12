<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\Branding\BrandingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** PR 9 : brouillon contrôlé, publication, retour arrière ; l'identité par défaut ne change rien au rendu. */
final class BrandingPublicationTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private const GREEN = ['primary' => '#1d4e89', 'primary_hover' => '#2a5f9e', 'primary_dark' => '#0f2a4a', 'accent' => '#c08a2b', 'highlight' => '#f2c14e', 'ink' => '#1a2433'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Cache::flush();
        config(['security.monitoring.alert_recipients' => []]);
        $this->platform = User::factory()->create()->assignRole('super-admin');
    }

    private function draft(array $colors = self::GREEN, ?int $revision = null, string $motto = 'Savoir · Servir')
    {
        return $this->actingAs($this->platform)->put(route('dashboard.platform.branding.draft'), ['colors' => $colors, 'motto' => $motto, 'reason' => 'Nouvelle charte graphique', 'revision' => $revision]);
    }

    public function test_the_default_identity_renders_exactly_as_before(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-branding', $html);
        $this->assertStringContainsString('<meta name="theme-color" content="#073e32">', $html);
        $this->assertNull(app(BrandingService::class)->stylesheet());
        $this->assertSame([
            'name' => 'Université Simon Kimbangu', 'motto' => 'Science · Conscience · Vérité', 'logo' => '/assets/usk/logo.png',
            'phone' => '+243 894 465 813', 'email' => 'contact@universitesk.net', 'address' => 'N° 44, avenue Bongolo, quartier Kauka, Kalamu, Kinshasa, RDC',
        ], app(BrandingService::class)->identity(), 'mêmes valeurs que l’ancienne constante du front');
        $this->actingAs($this->platform)->get(route('dashboard.platform.index'))->assertInertia(fn (Assert $page) => $page->where('branding.motto', 'Science · Conscience · Vérité'));
    }

    public function test_a_draft_stays_invisible_until_published(): void
    {
        $this->draft()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('institution_brandings', ['version' => 1, 'status' => 'draft']);
        $this->assertNull(app(BrandingService::class)->stylesheet());
        $this->assertStringNotContainsString('data-branding', $this->get('/')->getContent());

        $this->post(route('dashboard.platform.branding.publish'), ['version' => 1, 'reason' => 'Validation par le rectorat'])->assertSessionHasNoErrors();
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('data-branding', $html);
        $this->assertStringContainsString('--green:#1d4e89', $html);
        $this->assertStringContainsString('--ds-brand:#1d4e89', $html);
        $this->assertStringContainsString('--color-slate-900:#0f2a4a', $html, 'la barre latérale suit la principale foncée');
        $this->assertStringContainsString('<meta name="theme-color" content="#1d4e89">', $html);
        $this->get(route('dashboard.platform.index'))->assertInertia(fn (Assert $page) => $page->where('branding.motto', 'Savoir · Servir'));
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_branding_published', 'actor_id' => $this->platform->id]);
        $this->assertDatabaseHas('security_events', ['event' => 'sensitive_change']);
    }

    public function test_insufficient_contrast_is_refused(): void
    {
        $this->draft(['primary' => '#9fd3c7'] + self::GREEN)->assertSessionHasErrors('colors');
        $this->draft(['ink' => 'red'] + self::GREEN)->assertSessionHasErrors('colors.ink');
        $this->assertDatabaseCount('institution_brandings', 0);
        $this->assertSame([], BrandingService::contrast(BrandingService::defaults()), 'l’identité par défaut passe les contrôles');
    }

    public function test_concurrent_edits_are_refused(): void
    {
        $this->draft()->assertSessionHasNoErrors();
        $this->draft(revision: null)->assertSessionHasErrors('revision');
        $this->draft(revision: 1, motto: 'Deuxième passage')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('institution_brandings', 1);
        $this->post(route('dashboard.platform.branding.publish'), ['version' => 7, 'reason' => 'Mauvais numéro de brouillon'])->assertSessionHasErrors('revision');
    }

    public function test_rollback_republishes_the_previous_version_then_the_default(): void
    {
        $this->draft()->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.branding.publish'), ['version' => 1, 'reason' => 'Première charte'])->assertSessionHasNoErrors();
        $this->draft(['primary' => '#5b1a3a'] + self::GREEN)->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.branding.publish'), ['version' => 2, 'reason' => 'Deuxième charte'])->assertSessionHasNoErrors();
        $this->assertSame('#5b1a3a', app(BrandingService::class)->themeColor());

        $this->post(route('dashboard.platform.branding.rollback'), ['current' => 1, 'reason' => 'Lecture périmée de la page'])->assertSessionHasErrors('revision');
        $this->post(route('dashboard.platform.branding.rollback'), ['current' => 2, 'reason' => 'La couleur ne convient pas'])->assertSessionHasNoErrors();
        $this->assertSame('#1d4e89', app(BrandingService::class)->themeColor());
        $this->assertDatabaseHas('institution_brandings', ['version' => 3, 'status' => 'published', 'restored_from' => 1]);
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_branding_rolled_back']);

        $this->post(route('dashboard.platform.branding.rollback'), ['current' => 3, 'reason' => 'Annuler le retour arrière'])->assertSessionHasNoErrors();
        $this->assertSame('#5b1a3a', app(BrandingService::class)->themeColor(), 'la version en ligne juste avant la n° 3 était la n° 2');
        $this->assertSame(1, DB::table('institution_brandings')->where('status', 'published')->count());
    }

    public function test_rolling_back_the_first_publication_restores_the_default_identity(): void
    {
        $this->draft()->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.branding.publish'), ['version' => 1, 'reason' => 'Première charte'])->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.branding.rollback'), ['current' => 1, 'reason' => 'Retour à l’identité d’origine'])->assertSessionHasNoErrors();
        $this->assertNull(app(BrandingService::class)->stylesheet(), 'plus de version antérieure : identité par défaut');
        $this->assertStringNotContainsString('data-branding', $this->get('/')->getContent());
        $this->assertSame('Science · Conscience · Vérité', app(BrandingService::class)->identity()['motto']);
    }

    public function test_a_tampered_row_cannot_inject_css(): void
    {
        DB::table('institution_brandings')->insert(['version' => 1, 'status' => 'published', 'motto' => 'x', 'reason' => 'ligne modifiée à la main',
            'colors' => json_encode(['primary' => 'red}body{display:none'] + self::GREEN), 'created_at' => now(), 'updated_at' => now()]);
        $css = (string) app(BrandingService::class)->stylesheet();
        $this->assertStringNotContainsString('display:none', $css);
        $this->assertStringContainsString('--green:#073e32', $css, 'valeur invalide remplacée par la couleur par défaut');
    }

    public function test_the_console_page_is_reserved_to_the_platform(): void
    {
        $this->actingAs($this->platform)->get(route('dashboard.platform.branding'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard/platform/Branding')->where('published.version', null)->where('draft', null)->has('rules', 7));
        $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('dashboard.platform.branding'))->assertForbidden();
        $this->put(route('dashboard.platform.branding.draft'), ['colors' => self::GREEN, 'motto' => 'x', 'reason' => 'Tentative hors console'])->assertForbidden();
    }
}
