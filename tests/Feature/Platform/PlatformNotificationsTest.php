<?php

namespace Tests\Feature\Platform;

use App\Models\AcademicStructure\University;
use App\Models\Platform\SupportAccessGrant;
use App\Models\User;
use App\Modules\Platform\Application\PlatformIncidents;
use App\Modules\Platform\Application\PlatformNotices;
use App\Notifications\StaffActionNotice;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Cloche de la console plateforme : incidents, alertes du serveur et décisions d'accès d'assistance. */
final class PlatformNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
        config(['platform.support_access.enabled' => true, 'security.monitoring.alert_recipients' => []]);
        $this->platform = User::factory()->create(['password' => 'Mot-de-passe-1'])->assignRole('super-admin');
        $this->second = User::factory()->create()->assignRole('super-admin');
    }

    public function test_a_new_incident_rings_every_super_administrator_once(): void
    {
        $incidents = app(PlatformIncidents::class);
        $incidents->raise('login_failed:ip:1.2.3.4', 'Tentatives de connexion répétées', 'critical', 'login_failed');
        $incidents->raise('login_failed:ip:1.2.3.4', 'Tentatives de connexion répétées', 'critical', 'login_failed');
        $incidents->raise('health:disk', 'Disque presque plein', 'warning', 'platform_health_alert');

        foreach ([$this->platform, $this->second] as $user) {
            $notices = $user->notifications()->where('type', StaffActionNotice::class)->get();
            $this->assertCount(2, $notices); // l'incident répété n'en ajoute pas
            $this->assertSame(['Incident critique : Tentatives de connexion répétées', 'Incident : Disque presque plein'], $notices->sortBy('created_at')->pluck('data.title')->values()->all());
        }
        $this->assertTrue($this->platform->notifications->contains(fn ($notice) => $notice->data['url'] === '/app/dashboard/platform/monitoring'));
    }

    public function test_the_bell_is_shared_on_the_console_and_opens_only_console_pages(): void
    {
        app(PlatformNotices::class)->toSuperAdmins('Incident : test', 'Centre de sécurité', '/app/dashboard/platform/security');
        $notice = $this->platform->notifications()->sole();

        $this->actingAs($this->platform)->get(route('dashboard.platform.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('platformNotifications.unread_count', 1)
                ->where('platformNotifications.items.0.title', 'Incident : test')
                ->where('platformNotifications.items.0.open_url', route('dashboard.platform.notifications.open', $notice->id, false)));

        $this->post(route('dashboard.platform.notifications.open', $notice->id))->assertRedirect('/app/dashboard/platform/security');
        $this->assertNotNull($notice->fresh()->read_at);

        // Un lien hors de la console n'est jamais suivi ; la notification d'un autre compte reste introuvable.
        app(PlatformNotices::class)->send($this->platform, 'Piège', 'x', 'https://exemple.org/');
        $this->post(route('dashboard.platform.notifications.open', $this->platform->notifications()->whereNull('read_at')->sole()->id))->assertNotFound();
        $this->post(route('dashboard.platform.notifications.open', $this->second->notifications()->sole()->id))->assertNotFound();

        $this->post(route('dashboard.platform.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $this->platform->unreadNotifications()->count());
        $this->assertSame(1, $this->second->unreadNotifications()->count());
    }

    public function test_support_access_decisions_reach_the_requester_and_the_request_reaches_the_university(): void
    {
        University::create(['context_key' => 'current', 'code' => 'USK', 'name' => 'USK']);
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->platform)->post(route('dashboard.platform.support.request'), [
            'reason' => 'Diagnostic des inscriptions bloquées', 'duration' => 60, 'password' => 'Mot-de-passe-1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Demande d’accès d’assistance à examiner', $admin->notifications()->sole()->data['title']);

        $grant = SupportAccessGrant::query()->sole();
        $this->actingAs($admin)->post(route('dashboard.admin.support-access.refuse', $grant), ['reason' => 'Pas pendant les délibérations'])->assertSessionHasNoErrors();
        $notice = $this->platform->notifications()->sole();
        $this->assertSame('Accès d’assistance refusé', $notice->data['title']);
        $this->assertSame('Pas pendant les délibérations', $notice->data['comment']);
        $this->assertSame('/app/dashboard/platform/support', $notice->data['url']);
        $this->assertSame(0, $this->second->notifications()->count()); // seul le demandeur est concerné
    }
}
