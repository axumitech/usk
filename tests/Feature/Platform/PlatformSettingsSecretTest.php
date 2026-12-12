<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Application\Monitoring\PlatformAlerts;
use App\Modules\Platform\Application\Settings\PlatformSettings;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** PR 10 : paramètres non secrets modifiables, secrets présentés par leur seule présence, retour aux valeurs de config/*. */
final class PlatformSettingsSecretTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Cache::flush();
        $this->platform = User::factory()->create()->assignRole('super-admin');
    }

    private function settings(): PlatformSettings
    {
        return $this->app->make(PlatformSettings::class);
    }

    private function save(array $values, ?string $revision = null)
    {
        return $this->actingAs($this->platform)->put(route('dashboard.platform.settings.update'), [
            'values' => $values, 'reason' => 'Ajustement des seuils d’alerte', 'revision' => $revision ?? $this->settings()->revision(),
        ]);
    }

    public function test_no_secret_value_ever_reaches_the_page(): void
    {
        $secrets = [
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'mail.mailers.smtp.password' => 'smtp-Secret-4242',
            'services.whasend.key' => 'whasend-Secret-9191', 'services.google.client_secret' => 'google-Secret-7373',
            'backup.public_key' => 'age1secretpublickeyvalue', 'database.connections.pgsql.password' => 'pg-Secret-5151',
        ];
        config($secrets + ['mail.default' => 'smtp', 'services.facebook.client_secret' => null]);

        $response = $this->actingAs($this->platform)->get(route('dashboard.platform.settings'))->assertOk();
        $body = $response->getContent();
        foreach ($secrets as $value) {
            $this->assertStringNotContainsString($value, $body);
        }
        $response->assertInertia(fn (Assert $page) => $page->component('dashboard/platform/Settings')
            ->where('secrets', fn ($rows) => collect($rows)->every(fn ($row) => array_keys((array) $row) === ['label', 'variable', 'configured', 'required']))
            ->where('secrets.2', ['label' => 'Mot de passe du serveur de courriel', 'variable' => 'MAIL_PASSWORD', 'configured' => true, 'required' => true])
            ->where('secrets.7.configured', false));
    }

    public function test_changing_an_alert_threshold_takes_effect(): void
    {
        $default = config('operations.alerts.disk_percent');
        $this->save(['disk_percent' => 60, 'scheduler_silence_minutes' => '12'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('platform_settings', ['key' => 'disk_percent', 'updated_by' => $this->platform->id]);
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_settings_updated', 'actor_id' => $this->platform->id]);
        $this->assertDatabaseHas('security_events', ['event' => 'sensitive_change']);

        $this->settings()->apply(); // requête suivante
        $this->assertSame(60, config('operations.alerts.disk_percent'));
        $rules = collect(app(PlatformAlerts::class)->rules())->keyBy('id');
        $this->assertSame('plus de 60 %', $rules['disk']['threshold']);
        $this->assertSame('plus de 12 min sans signal', $rules['scheduler']['threshold']);

        $this->actingAs($this->platform)->get(route('dashboard.platform.settings'))->assertInertia(fn (Assert $page) => $page
            ->where('settings.0.value', 60)->where('settings.0.default', $default)->where('settings.0.overridden', true));
    }

    public function test_the_default_value_removes_the_override_and_the_switch_restores_config(): void
    {
        $this->save(['disk_percent' => 60, 'memory_percent' => 70])->assertSessionHasNoErrors();
        $this->settings()->apply();
        $this->save(['disk_percent' => 85])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('platform_settings', ['key' => 'disk_percent']);
        $this->assertDatabaseHas('platform_settings', ['key' => 'memory_percent']);

        config(['platform.settings_overrides' => false]); // bascule de retour arrière
        $this->settings()->apply();
        $this->assertSame(90, config('operations.alerts.memory_percent'));
    }

    public function test_invalid_values_are_refused_and_stored_garbage_is_ignored(): void
    {
        $this->save(['disk_percent' => 120])->assertSessionHasErrors('values.disk_percent');
        $this->save(['disk_percent' => '7.5'])->assertSessionHasErrors('values.disk_percent');
        $this->save(['alert_recipients' => "ok@usk.test\npas-une-adresse"])->assertSessionHasErrors('values.alert_recipients');
        $this->save(['app_key' => 'x'])->assertSessionHasErrors('values');
        $this->assertDatabaseCount('platform_settings', 0);

        DB::table('platform_settings')->insert(['key' => 'disk_percent', 'value' => json_encode('<script>'), 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget(PlatformSettings::CACHE);
        $this->settings()->apply();
        $this->assertSame(85, config('operations.alerts.disk_percent'), 'une ligne altérée retombe sur la valeur de config/*');
    }

    public function test_concurrent_changes_are_refused(): void
    {
        $stale = $this->settings()->revision();
        $this->save(['disk_percent' => 60])->assertSessionHasNoErrors();
        $this->save(['memory_percent' => 70], $stale)->assertSessionHasErrors('revision');
        $this->assertDatabaseMissing('platform_settings', ['key' => 'memory_percent']);
    }

    public function test_a_recipient_change_is_reported_to_the_current_recipients(): void
    {
        Mail::fake();
        config(['security.monitoring.alert_recipients' => ['actuel@usk.test']]);
        $this->save(['alert_recipients' => "Nouveau@usk.test\nnouveau@usk.test"])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('platform_settings', ['key' => 'alert_recipients', 'value' => json_encode(['nouveau@usk.test'])]);
        $this->assertSame(['actuel@usk.test'], config('security.monitoring.alert_recipients'), 'la requête garde les destinataires actuels');
        $audit = DB::table('academic_audits')->where('action', 'platform_settings_updated')->first();
        $this->assertSame(['from' => ['actuel@usk.test'], 'to' => ['nouveau@usk.test']], json_decode($audit->data, true)['changes']['alert_recipients']);
    }

    public function test_the_page_is_reserved_to_the_platform(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->get(route('dashboard.platform.settings'))->assertForbidden();
        $this->actingAs($admin)->put(route('dashboard.platform.settings.update'), ['values' => ['disk_percent' => 60], 'reason' => 'Tentative', 'revision' => str_repeat('a', 40)])->assertForbidden();
        $this->assertDatabaseCount('platform_settings', 0);
    }
}
