<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** SEC-V03 (en-têtes de défense en profondeur) et SEC-V05 (limitation de la newsletter publique). */
final class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_a_nonce_based_content_security_policy(): void
    {
        $response = $this->get('/app/login')->assertOk();
        $policy = $response->headers->get('Content-Security-Policy');

        $this->assertNotNull($policy);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $policy);
        preg_match("/'nonce-([A-Za-z0-9]+)'/", $policy, $nonce);
        $this->assertStringNotContainsString("'unsafe-inline' ", explode(';', explode('script-src', $policy)[1])[0]);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
        foreach (["object-src 'none'", "base-uri 'self'", "frame-ancestors 'self'", "form-action 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }
        // Le script de routes Ziggy, seul script en ligne, porte le nonce de la réponse.
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $response->getContent());
        $this->assertSame('camera=(), microphone=(), geolocation=(), payment=(), usb=()', $response->headers->get('Permissions-Policy'));
        $this->assertFalse($response->headers->has('X-Powered-By'));
    }

    public function test_every_inline_script_of_the_pwa_shell_is_nonced(): void
    {
        $content = $this->get('/app/login')->getContent();
        preg_match_all('/<script(?![^>]*type="application\/ld\+json")([^>]*)>/', $content, $scripts);
        $this->assertNotEmpty($scripts[1]);
        foreach ($scripts[1] as $attributes) {
            $this->assertTrue(str_contains($attributes, 'nonce=') || str_contains($attributes, 'src='), 'Script sans nonce : <script'.$attributes.'>');
        }
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('https://localhost/app/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->get('http://localhost/app/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_report_only_and_off_modes(): void
    {
        config(['security.csp' => 'report-only']);
        $this->get('/app/login')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Content-Security-Policy-Report-Only');
        config(['security.csp' => 'off']);
        $this->get('/app/login')->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_realtime_server_is_allowed_for_websocket_connections(): void
    {
        config(['broadcasting.default' => 'reverb', 'security.realtime' => ['host' => 'temps-reel.usk.test', 'port' => 8443, 'scheme' => 'https']]);
        $policy = $this->get('/app/login')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("connect-src 'self' wss://temps-reel.usk.test:8443", $policy);
    }

    public function test_sandboxed_file_previews_keep_their_own_policy(): void
    {
        // Les aperçus de fichiers définissent une CSP plus stricte : le middleware ne la remplace pas.
        Route::get('/__security/preview', fn () => response('x', 200, ['Content-Security-Policy' => "sandbox; default-src 'none'"]))->middleware('web');
        $this->get('/__security/preview')->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
    }

    public function test_public_newsletter_endpoints_are_rate_limited(): void
    {
        RateLimiter::clear('newsletter');
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/newsletter/unsubscribe', ['email' => "inconnu{$attempt}@usk.test"])->assertNotFound();
        }
        $this->postJson('/api/newsletter/unsubscribe', ['email' => 'inconnu11@usk.test'])->assertStatus(429);
    }

    public function test_four_eyes_control_follows_the_environment(): void
    {
        $load = function (?string $value) {
            $value === null ? putenv('FINANCE_DUAL_CONTROL') : putenv('FINANCE_DUAL_CONTROL='.$value);
            unset($_ENV['FINANCE_DUAL_CONTROL'], $_SERVER['FINANCE_DUAL_CONTROL']);

            return (require base_path('config/finance.php'))['dual_control'];
        };
        try {
            $this->assertFalse($load(null));
            $this->assertTrue($load('true'));
        } finally {
            putenv('FINANCE_DUAL_CONTROL');
        }
    }
}
