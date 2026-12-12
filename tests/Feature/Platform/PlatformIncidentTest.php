<?php

namespace Tests\Feature\Platform;

use App\Models\Platform\PlatformIncident;
use App\Models\User;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\PlatformIncidents;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** PR 4 : les alertes ouvrent des incidents dédupliqués ; prise en charge et résolution auditées ; purge à 12 mois. */
final class PlatformIncidentTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
    }

    public function test_a_repeated_alert_increments_the_open_incident(): void
    {
        $monitor = app(SecurityMonitor::class);
        $monitor->record('malware_blocked', SecurityMonitor::CRITICAL, null, ['signature' => 'EICAR']);
        $monitor->record('malware_blocked', SecurityMonitor::CRITICAL, null, ['signature' => 'EICAR']);

        $incident = PlatformIncident::sole();
        $this->assertSame(['Fichier malveillant bloqué', 'open', 'critical', 2], [$incident->title, $incident->status, $incident->severity, $incident->occurrences]);
    }

    public function test_the_super_admins_own_changes_do_not_open_incidents_but_others_do(): void
    {
        $monitor = app(SecurityMonitor::class);
        $monitor->record('sensitive_change', SecurityMonitor::WARNING, $this->platform, ['audit_id' => 1, 'action' => 'platform_module_disabled']);
        $this->assertDatabaseCount('platform_incidents', 0);

        $monitor->record('sensitive_change', SecurityMonitor::WARNING, User::factory()->create()->assignRole('admin'), ['audit_id' => 2, 'action' => 'academic_access_rule_created']);
        $this->assertDatabaseCount('platform_incidents', 1);
    }

    public function test_acknowledge_then_resolve_with_notes_and_audit(): void
    {
        app(SecurityMonitor::class)->record('antivirus_unavailable', SecurityMonitor::CRITICAL);
        $incident = PlatformIncident::sole();
        $this->actingAs($this->platform);

        $this->post(route('dashboard.platform.security.incident', $incident), ['status' => 'acknowledged', 'note' => 'Je regarde le service ClamAV'])->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.security.incident', $incident), ['status' => 'acknowledged', 'note' => 'Deuxième prise en charge'])->assertSessionHasErrors('incident');
        $this->post(route('dashboard.platform.security.incident', $incident), ['status' => 'resolved', 'note' => 'Service redémarré, analyses OK'])->assertSessionHasNoErrors();

        $incident->refresh();
        $this->assertSame('resolved', $incident->status);
        $this->assertSame($this->platform->id, $incident->resolved_by);
        $this->assertStringContainsString('ClamAV', $incident->notes);
        $this->assertStringContainsString('Service redémarré', $incident->notes);
        $this->assertSame(['acknowledged', 'resolved'], DB::table('academic_audits')->where('action', 'platform_incident_updated')->orderBy('id')->get()->map(fn ($row) => json_decode($row->data, true)['to'])->all());

        app(SecurityMonitor::class)->record('antivirus_unavailable', SecurityMonitor::CRITICAL);
        $this->assertSame(['resolved', 'open'], PlatformIncident::orderBy('id')->pluck('status')->all(), 'le problème revient après résolution : nouvel incident');
    }

    public function test_a_resolved_incident_reopens_as_a_new_one(): void
    {
        $incident = PlatformIncident::create(['title' => 'Ancien', 'severity' => 'warning', 'status' => 'resolved', 'source' => 'x', 'fingerprint' => hash('sha256', 'cle'), 'opened_at' => now(), 'last_seen_at' => now()]);
        app(PlatformIncidents::class)->raise('cle', 'Nouveau', 'warning', 'x');
        $this->assertSame(2, PlatformIncident::count());
        $this->assertSame(1, $incident->fresh()->occurrences);
    }

    public function test_prune_removes_only_old_security_events_and_never_the_audit(): void
    {
        DB::table('security_events')->insert([
            ['event' => 'login_failed', 'severity' => 'warning', 'created_at' => now()->subMonths(13)],
            ['event' => 'login_failed', 'severity' => 'warning', 'created_at' => now()->subMonths(11)],
        ]);
        $audits = DB::table('academic_audits')->count();

        $this->artisan('usk:security-prune')->assertSuccessful();

        $this->assertSame(1, DB::table('security_events')->count());
        $this->assertSame($audits + 1, DB::table('academic_audits')->count());
        $this->assertDatabaseHas('academic_audits', ['action' => 'security_events_pruned']);
        $this->artisan('usk:audit-verify')->assertSuccessful();
    }

    public function test_other_roles_cannot_handle_incidents(): void
    {
        $incident = PlatformIncident::create(['title' => 'X', 'severity' => 'warning', 'status' => 'open', 'source' => 'x', 'fingerprint' => 'f', 'opened_at' => now(), 'last_seen_at' => now()]);
        $this->actingAs(User::factory()->create()->assignRole('admin'))
            ->post(route('dashboard.platform.security.incident', $incident), ['status' => 'resolved', 'note' => 'Tentative non autorisée'])->assertForbidden();
        $this->assertSame('open', $incident->fresh()->status);
    }
}
