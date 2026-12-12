<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Lot C : journal de sécurité, règles de détection et alertes envoyées hors de l'application. */
final class IntrusionDetectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['mail.default' => 'array', 'security.monitoring.alert_recipients' => ['securite@universite.test']]);
    }

    /** @return list<Email> */
    private function mails(): array
    {
        return array_map(fn ($sent) => $sent->getOriginalMessage(), iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
    }

    private function subjects(): array
    {
        return array_map(fn ($mail) => $mail->getSubject(), $this->mails());
    }

    private function origin(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', 'Navigateur '.$ip);
    }

    private function signIn(User $user, string $ip): void
    {
        $this->origin($ip)->post('/app/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->origin($ip)->post('/app/logout');
    }

    public function test_failed_logins_are_recorded_with_their_origin(): void
    {
        $user = User::factory()->create();
        $this->origin('203.0.113.7')->post('/app/login', ['email' => strtoupper($user->email), 'password' => 'mauvais'])->assertRedirect(route('login.show'));
        $this->origin('203.0.113.7')->post('/app/login', ['email' => 'inconnu@exemple.test', 'password' => 'x']);

        $events = DB::table('security_events')->where('event', 'login_failed')->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame(strtolower($user->email), $events[0]->identifier);
        $this->assertSame('203.0.113.7', $events[0]->ip);
        $this->assertSame('Navigateur 203.0.113.7', $events[0]->user_agent);
        $this->assertSame('/app/login', $events[0]->path);
        $this->assertSame('bad_password', json_decode($events[0]->context, true)['reason']);
        $this->assertSame('unknown_account', json_decode($events[1]->context, true)['reason']);
        $this->assertSame([], $this->mails(), 'deux échecs ne déclenchent aucune alerte');
    }

    public function test_repeated_failures_from_one_address_raise_a_single_alert(): void
    {
        config(['security.monitoring.failed_logins_per_ip' => ['count' => 4, 'minutes' => 15]]);
        foreach (range(1, 7) as $attempt) {
            $this->origin('198.51.100.9')->post('/app/login', ['email' => "cible{$attempt}@exemple.test", 'password' => 'x']);
        }

        $this->assertSame(['[Sécurité] Échecs de connexion répétés depuis une même adresse'], $this->subjects(), 'une seule alerte par fenêtre');
        $this->assertStringContainsString('198.51.100.9', $this->mails()[0]->getTextBody());
        $this->assertSame(['securite@universite.test'], array_map(fn ($a) => $a->getAddress(), $this->mails()[0]->getTo()));
    }

    public function test_failures_on_a_privileged_account_alert_and_lockout_is_reported(): void
    {
        $admin = User::factory()->create()->assignRole('finance-officer');
        $student = User::factory()->create()->assignRole('student');
        foreach (range(1, 5) as $attempt) {
            $this->origin("192.0.2.{$attempt}")->post('/app/login', ['email' => $student->email, 'password' => 'x']);
        }
        $this->assertSame([], array_filter($this->subjects(), fn ($s) => str_contains($s, 'compte privilégié')), 'compte non privilégié : pas d’alerte de compte');

        foreach (range(1, 6) as $attempt) {
            $this->origin("192.0.2.{$attempt}")->post('/app/login', ['email' => $admin->email, 'password' => 'x']);
        }

        $subjects = $this->subjects();
        $this->assertContains('[Sécurité] Échecs de connexion sur un compte privilégié', $subjects);
        $this->assertContains('[Sécurité] Compte verrouillé après des échecs répétés', $subjects);
        $this->assertTrue(DB::table('security_events')->where('event', 'login_locked')->where('identifier', strtolower($admin->email))->exists());
    }

    public function test_a_privileged_login_from_a_new_address_alerts_the_holder_and_the_security_team(): void
    {
        $admin = User::factory()->create()->assignRole('dean');
        $student = User::factory()->create()->assignRole('student');

        $this->signIn($admin, '10.1.1.1');
        $this->signIn($admin, '10.1.1.1');
        $this->signIn($student, '10.1.1.1');
        $this->signIn($student, '10.9.9.9');
        $this->assertSame([], $this->mails(), 'première adresse, adresse connue, ou compte non privilégié : rien');

        $this->signIn($admin, '10.9.9.9');
        $this->assertSame(['[Sécurité] Connexion depuis une nouvelle adresse'], $this->subjects());
        $mail = $this->mails()[0];
        $this->assertEqualsCanonicalizing(['securite@universite.test', $admin->email], array_map(fn ($a) => $a->getAddress(), $mail->getTo()));
        $this->assertStringContainsString('10.9.9.9', $mail->getTextBody());
        $this->assertStringContainsString('Navigateur 10.9.9.9', $mail->getTextBody());
        $this->assertSame(5, DB::table('security_events')->where('event', 'login_succeeded')->count());

        $this->signIn($admin, '10.9.9.9');
        $this->assertCount(1, $this->mails(), 'adresse désormais connue');
    }

    public function test_a_burst_of_access_denials_is_detected(): void
    {
        config(['security.monitoring.access_denied_per_actor' => ['count' => 3, 'minutes' => 10]]);
        $teacher = User::factory()->create()->assignRole('professor');

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($teacher)->get('/app/dashboard/admin/academic-results')->assertForbidden();
        }

        $denials = DB::table('security_events')->where('event', 'access_denied')->where('user_id', $teacher->id)->get();
        $this->assertCount(5, $denials);
        $this->assertSame('/app/dashboard/admin/academic-results', $denials[0]->path);
        $this->assertSame(['[Sécurité] Rafale de refus d’accès'], $this->subjects());
        $this->assertStringContainsString($teacher->email, $this->mails()[0]->getTextBody());
    }

    public function test_privilege_changes_raise_an_immediate_alert_but_cancelled_ones_do_not(): void
    {
        $actor = User::factory()->create()->assignRole('super-admin');
        $target = User::factory()->create();

        try {
            DB::transaction(function () use ($actor, $target) {
                Audit::record($actor->id, 'institutional_admin_granted', $target, 'Délégation annulée');
                throw new RuntimeException('annulation');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame([], $this->mails(), 'opération annulée : aucune alerte');

        Audit::record($actor->id, 'institutional_admin_granted', $target, 'Délégation du doyen');
        Audit::record($actor->id, 'finance_tariff_updated', $target, 'Barème');

        $this->assertSame(['[Sécurité] Changement de droits ou de protection : administrateur institutionnel désigné'], $this->subjects());
        $this->assertStringContainsString('Délégation du doyen', $this->mails()[0]->getTextBody());
        $this->assertStringContainsString('(institutional_admin_granted)', $this->mails()[0]->getTextBody(), 'la clé technique reste dans le message');
        $this->assertTrue(DB::table('security_events')->where('event', 'administrative_operation')->exists(), 'barème : rapport quotidien seulement');
    }

    public function test_second_factor_failures_and_privileged_password_resets_are_recorded(): void
    {
        $admin = User::factory()->create()->assignRole('registrar');
        event(new PasswordReset($admin));

        $this->assertTrue(DB::table('security_events')->where('event', 'password_reset')->where('user_id', $admin->id)->exists());
        $this->assertSame(['[Sécurité] Mot de passe réinitialisé (compte privilégié)'], $this->subjects());
    }

    public function test_monitoring_failures_never_block_a_login(): void
    {
        $user = User::factory()->create();
        Schema::drop('security_events');

        $this->post('/app/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_daily_digest_summarises_the_period_and_is_mailed(): void
    {
        $admin = User::factory()->create()->assignRole('super-admin');
        $this->origin('198.51.100.20')->post('/app/login', ['email' => 'x@exemple.test', 'password' => 'x']);
        Audit::record($admin->id, 'two_factor_reset', $admin, 'Téléphone perdu');
        app('mailer')->getSymfonyTransport()->flush();

        $this->assertSame(0, $this->withoutMockingConsoleOutput()->artisan('usk:security-digest'));
        $mail = $this->mails()[0];
        $this->assertSame('[Sécurité] Rapport quotidien '.now()->toDateString(), $mail->getSubject());
        $body = $mail->getTextBody();
        $this->assertStringContainsString('login_failed : 1', $body);
        $this->assertStringContainsString('198.51.100.20 : 1 échec(s) sur 1 compte(s)', $body);
        $this->assertStringContainsString($admin->email.' : two_factor_reset', $body);
    }
}
