<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Application\Monitoring\PlatformAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** PR 7 : sauvegarde absente, ancienne ou en échec : alerte et incident, résolus au retour à la normale. */
final class BackupFreshnessAlertTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-fresh-'.bin2hex(random_bytes(5));
        File::makeDirectory($this->root, 0700, true);
        config(['backup.directory' => $this->root, 'backup.max_age_hours' => 26, 'security.monitoring.alert_recipients' => []]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function state(string $rule): string
    {
        return collect(app(PlatformAlerts::class)->rules())->firstWhere('id', $rule)['state'];
    }

    public function test_backup_age_drives_the_alert(): void
    {
        $this->assertSame('alert', $this->state('backup'), 'aucune archive');
        File::put($this->root.'/usk-a.tar.uskbk', 'x');
        touch($this->root.'/usk-a.tar.uskbk', time() - 30 * 3600);
        $this->assertSame('alert', $this->state('backup'), 'archive de 30 h');
        File::put($this->root.'/usk-b.tar.uskbk', 'y');
        $this->assertSame('ok', $this->state('backup'));
    }

    public function test_a_failed_backup_opens_an_incident_until_the_next_success(): void
    {
        $this->assertSame('unknown', $this->state('backup_failed'));
        $this->artisan('usk:backup')->assertFailed(); // clé publique absente : échec inscrit au registre
        $this->assertSame('alert', $this->state('backup_failed'));
        app(PlatformAlerts::class)->evaluate();
        $this->assertSame('open', DB::table('platform_incidents')->where('fingerprint', hash('sha256', 'health:backup_failed'))->value('status'));

        DB::table('backup_runs')->insert(['kind' => 'backup', 'trigger' => 'schedule', 'status' => 'succeeded', 'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        app(PlatformAlerts::class)->evaluate();
        $this->assertSame('resolved', DB::table('platform_incidents')->where('fingerprint', hash('sha256', 'health:backup_failed'))->value('status'));
    }
}
