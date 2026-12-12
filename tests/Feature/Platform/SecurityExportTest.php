<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\SecurityCenter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** PR 4 : export CSV audité, IP masquées par défaut, export complet sur motif, sans secret ni formule. */
final class SecurityExportTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        DB::table('security_events')->insert([
            ['event' => 'login_failed', 'severity' => 'warning', 'identifier' => 'intrus@exemple.test', 'ip' => '203.0.113.7', 'user_agent' => '=HYPERLINK("x")', 'created_at' => now()],
            ['event' => 'login_failed', 'severity' => 'warning', 'identifier' => 'autre@exemple.test', 'ip' => '2001:db8:85a3::8a2e:370:7334', 'user_agent' => 'Firefox', 'created_at' => now()],
        ]);
    }

    public function test_default_export_masks_ip_addresses_and_is_audited(): void
    {
        $response = $this->actingAs($this->platform)->post(route('dashboard.platform.security.export'), ['tab' => 'logins']);
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();

        $this->assertStringContainsString('203.0.x.x', $csv);
        $this->assertStringContainsString('2001:db8:x:x:x:x:x:x', $csv);
        $this->assertStringNotContainsString('203.0.113.7', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDatabaseHas('academic_audits', ['actor_id' => $this->platform->id, 'action' => 'platform_security_exported', 'entity_type' => 'security_events']);
    }

    public function test_full_export_requires_a_reason_and_raises_an_alert(): void
    {
        $this->actingAs($this->platform)->post(route('dashboard.platform.security.export'), ['tab' => 'logins', 'full' => '1'])->assertSessionHasErrors('reason');
        $this->assertDatabaseMissing('academic_audits', ['action' => 'platform_security_exported_full']);

        $csv = $this->post(route('dashboard.platform.security.export'), ['tab' => 'logins', 'full' => '1', 'reason' => 'Plainte déposée pour intrusion'])->streamedContent();
        $this->assertStringContainsString('203.0.113.7', $csv);
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_security_exported_full', 'reason' => 'Plainte déposée pour intrusion']);
        $this->assertDatabaseHas('security_events', ['event' => 'sensitive_change', 'user_id' => $this->platform->id]);
    }

    public function test_exports_follow_filters_and_carry_no_secret(): void
    {
        $this->platform->forceFill(['two_factor_secret' => 'SECRET-TOTP-VALUE'])->save();
        $csv = $this->actingAs($this->platform)->post(route('dashboard.platform.security.export'), ['tab' => 'events', 'q' => 'intrus'])->streamedContent();
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1);

        $audit = $this->post(route('dashboard.platform.security.export'), ['tab' => 'audit'])->streamedContent();
        foreach (['SECRET-TOTP-VALUE', $this->platform->password, 'remember_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $csv.$audit);
        }
        $this->assertStringContainsString('platform_security_exported', $audit);
    }

    public function test_ip_masking(): void
    {
        $this->assertSame('10.20.x.x', SecurityCenter::maskIp('10.20.30.40'));
        $this->assertSame('fe80:0:x:x:x:x:x:x', SecurityCenter::maskIp('fe80:0::1'));
        $this->assertNull(SecurityCenter::maskIp(null));
    }

    public function test_other_roles_cannot_export(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'))->post(route('dashboard.platform.security.export'), ['tab' => 'logins'])->assertForbidden();
        $this->assertDatabaseCount('academic_audits', 0);
    }
}
