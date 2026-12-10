<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SEC-V02 : un en-tête Host forgé ne doit jamais se retrouver dans un lien envoyé par email. */
final class HostHeaderPoisoningTest extends TestCase
{
    use RefreshDatabase;

    private function sentBodies(): string
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())
            ->map(fn ($sent) => $sent->getOriginalMessage()->getHtmlBody().$sent->getOriginalMessage()->getTextBody())
            ->implode("\n");
    }

    public function test_password_reset_link_ignores_a_forged_host_header(): void
    {
        config(['app.url' => 'https://universite.test', 'security.pin_root_url' => true]);
        User::factory()->create(['email' => 'victime@usk.test']);

        $this->post('http://attaquant.example/app/forgot-password', ['email' => 'victime@usk.test'])->assertStatus(303);

        $bodies = $this->sentBodies();
        $this->assertStringContainsString('https://universite.test/app/reset-password/', $bodies);
        $this->assertStringNotContainsString('attaquant.example', $bodies);
    }

    public function test_email_verification_link_ignores_a_forged_host_header(): void
    {
        config(['app.url' => 'https://universite.test', 'security.pin_root_url' => true]);
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('http://attaquant.example/app/email/verification-notification');

        $bodies = $this->sentBodies();
        $this->assertStringContainsString('https://universite.test/app/email/verify/', $bodies);
        $this->assertStringNotContainsString('attaquant.example', $bodies);
    }

    public function test_production_configuration_pins_the_root_url_by_default(): void
    {
        $config = fn (string $env) => (function () use ($env) {
            putenv('APP_ENV='.$env);
            $_ENV['APP_ENV'] = $env;
            $_SERVER['APP_ENV'] = $env;

            return require base_path('config/security.php');
        })();
        try {
            $this->assertTrue($config('production')['pin_root_url']);
            $this->assertFalse($config('local')['pin_root_url']);
        } finally {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
        }
    }
}
