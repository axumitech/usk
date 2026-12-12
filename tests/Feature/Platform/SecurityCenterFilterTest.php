<?php

namespace Tests\Feature\Platform;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 4 : connexions, événements et audit filtrés et paginés ; accès réservé ; audit jamais modifiable. */
final class SecurityCenterFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create(['email' => 'plateforme@usk.test'])->assignRole('super-admin');
    }

    private function event(string $event, string $severity, array $extra = []): void
    {
        DB::table('security_events')->insert(['event' => $event, 'severity' => $severity, 'created_at' => now(), ...$extra]);
    }

    public function test_logins_tab_finds_a_failed_login_by_ip_and_account(): void
    {
        $this->event('login_failed', 'warning', ['identifier' => 'intrus@exemple.test', 'ip' => '203.0.113.7']);
        $this->event('login_succeeded', 'info', ['user_id' => $this->platform->id, 'ip' => '198.51.100.2']);
        $this->event('malware_blocked', 'critical', ['ip' => '203.0.113.7']);

        $this->actingAs($this->platform)->get(route('dashboard.platform.security'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('dashboard/platform/Security')
                ->where('rows.total', 2)->where('summary.failed_logins', 1)->where('filters.tab', 'logins'));

        $this->get(route('dashboard.platform.security', ['q' => '203.0.113', 'event' => 'login_failed']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 1)
                ->where('rows.data.0.account', 'intrus@exemple.test')->where('rows.data.0.label', 'Connexion échouée'));
        $this->get(route('dashboard.platform.security', ['q' => 'plateforme@usk']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 1)->where('rows.data.0.event', 'login_succeeded'));
        $this->get(route('dashboard.platform.security', ['tab' => 'events', 'severity' => 'critical']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 1)->where('rows.data.0.event', 'malware_blocked'));
    }

    public function test_audit_tab_finds_a_rights_change_and_a_module_pause(): void
    {
        AcademicAudit::create(['actor_id' => $this->platform->id, 'action' => 'institutional_admin_granted', 'entity_type' => 'users', 'entity_id' => 9, 'reason' => 'Nouvel administrateur']);
        AcademicAudit::create(['actor_id' => $this->platform->id, 'action' => 'platform_module_paused', 'entity_type' => 'module_states', 'entity_id' => 1, 'reason' => 'Réparation des frais']);
        AcademicAudit::create(['actor_id' => null, 'action' => 'student_enrolled', 'entity_type' => 'academic_enrollments', 'entity_id' => 3]);

        $this->actingAs($this->platform)->get(route('dashboard.platform.security', ['tab' => 'audit']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 3));
        $this->get(route('dashboard.platform.security', ['tab' => 'audit', 'action' => 'institutional_admin_granted']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 1)->where('rows.data.0.actor', 'plateforme@usk.test'));
        $this->get(route('dashboard.platform.security', ['tab' => 'audit', 'q' => 'réparation']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 1)->where('rows.data.0.action', 'platform_module_paused'));
        $this->get(route('dashboard.platform.security', ['tab' => 'audit', 'platform' => '1']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 2));
    }

    public function test_pagination_period_and_invalid_filters(): void
    {
        foreach (range(1, 30) as $i) {
            $this->event('login_failed', 'warning', ['identifier' => "compte{$i}@exemple.test", 'created_at' => now()->subDays($i % 3)]);
        }
        $this->actingAs($this->platform)->get(route('dashboard.platform.security', ['page' => 2]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 30)->where('rows.current_page', 2)->has('rows.data', 5));
        $this->get(route('dashboard.platform.security', ['from' => now()->toDateString(), 'to' => now()->toDateString()]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('rows.total', 10));
        $this->get(route('dashboard.platform.security', ['tab' => 'drop table', 'severity' => 'x', 'from' => '2026-99', 'event' => "x'; --"]))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('filters.tab', 'logins')->where('filters.event', '')->where('filters.from', null));
    }

    public function test_only_the_super_admin_opens_the_security_center(): void
    {
        foreach (['admin', 'rector', 'student'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role))->get(route('dashboard.platform.security'))->assertForbidden();
        }
    }

    public function test_audit_rows_cannot_be_changed_or_deleted(): void
    {
        $audit = AcademicAudit::create(['actor_id' => $this->platform->id, 'action' => 'institutional_admin_granted', 'entity_type' => 'users', 'entity_id' => 9, 'reason' => 'Original']);
        try {
            $audit->forceFill(['reason' => 'Falsifié'])->save();
        } catch (\Throwable) {
        }
        try {
            $audit->delete();
        } catch (\Throwable) {
        }
        $this->assertDatabaseHas('academic_audits', ['id' => $audit->id, 'reason' => 'Original']);
        $this->artisan('usk:audit-verify')->assertSuccessful();
    }
}
