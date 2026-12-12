<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 7 : le registre observe les commandes de sauvegarde sans en changer le résultat ; demandes motivées depuis la console. */
final class BackupLedgerTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-ledger-'.bin2hex(random_bytes(5));
        File::makeDirectory($this->root, 0700, true);
        config(['backup.directory' => $this->root, 'backup.public_key' => null, 'backup.require_encryption' => true, 'security.monitoring.alert_recipients' => []]);
        $this->platform = User::factory()->create()->assignRole('super-admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function archive(string $name = 'usk-20261212-020000-abc123.tar.uskbk'): string
    {
        File::put($this->root.'/'.$name, 'archive chiffrée simulée');
        File::put($this->root.'/'.$name.'.sha256', hash_file('sha256', $this->root.'/'.$name).'  '.$name."\n");

        return $this->root.'/'.$name;
    }

    public function test_a_refused_backup_is_recorded_with_its_cause_and_keeps_its_exit_code(): void
    {
        $this->artisan('usk:backup', ['--trigger' => 'schedule'])->assertFailed();
        $run = DB::table('backup_runs')->sole();
        $this->assertSame(['backup', 'schedule', 'failed'], [$run->kind, $run->trigger, $run->status]);
        $this->assertStringContainsString('BACKUP_PUBLIC_KEY absente', $run->message);
        $this->assertNotNull($run->finished_at);
    }

    public function test_a_check_records_the_archive_and_its_fingerprint(): void
    {
        $archive = $this->archive();
        $this->artisan('usk:backup-check')->assertSuccessful();
        $run = DB::table('backup_runs')->sole();
        $this->assertSame(['check', 'cli', 'succeeded'], [$run->kind, $run->trigger, $run->status]);
        $this->assertSame(basename($archive), $run->file);
        $this->assertSame(hash_file('sha256', $archive), $run->sha256);

        File::put($archive, 'altérée');
        $this->artisan('usk:backup-check')->assertFailed();
        $this->assertSame('failed', DB::table('backup_runs')->orderByDesc('id')->value('status'));
    }

    public function test_commands_work_even_when_the_ledger_cannot_write(): void
    {
        $this->archive();
        Schema::drop('backup_runs');
        $this->artisan('usk:backup-check')->assertSuccessful();
        $this->artisan('usk:backup')->assertFailed();
    }

    public function test_a_console_request_is_run_once_by_the_scheduler(): void
    {
        $this->actingAs($this->platform)->post(route('dashboard.platform.backups.request'), ['kind' => 'backup', 'reason' => 'Avant la mise à jour des tarifs'])->assertSessionHasNoErrors();
        $this->post(route('dashboard.platform.backups.request'), ['kind' => 'backup', 'reason' => 'Deuxième demande'])->assertSessionHasErrors('backup');
        $run = DB::table('backup_runs')->sole();
        $this->assertSame(['queued', 'console', $this->platform->id], [$run->status, $run->trigger, $run->requested_by]);
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_backup_requested', 'reason' => 'Avant la mise à jour des tarifs']);

        $this->artisan('usk:backup-requests')->assertSuccessful();
        $this->artisan('usk:backup-requests')->assertSuccessful();
        $run = DB::table('backup_runs')->sole();
        $this->assertSame(['failed', 'console'], [$run->status, $run->trigger], 'la demande est reprise, pas dupliquée');
    }

    public function test_a_check_request_and_a_restore_test_report(): void
    {
        $this->archive();
        $this->actingAs($this->platform)->post(route('dashboard.platform.backups.request'), ['kind' => 'check', 'reason' => 'Contrôle mensuel'])->assertSessionHasNoErrors();
        $this->artisan('usk:backup-requests')->assertSuccessful();
        $this->assertSame('succeeded', DB::table('backup_runs')->where('kind', 'check')->value('status'));

        $this->post(route('dashboard.platform.backups.restore-test'), ['file' => '../etc/passwd', 'succeeded' => true, 'notes' => 'Chemin interdit'])->assertSessionHasErrors('file');
        $this->post(route('dashboard.platform.backups.restore-test'), ['file' => 'usk-20261212-020000-abc123.tar.uskbk', 'succeeded' => true, 'tables' => 84,
            'notes' => 'Machine distante, usk:backup-open --verify-restore, 84 tables'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('backup_runs', ['kind' => 'restore_test', 'trigger' => 'report', 'status' => 'succeeded', 'tables' => 84]);
        $this->assertDatabaseHas('academic_audits', ['action' => 'platform_restore_test_recorded']);

        $this->get(route('dashboard.platform.operations'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard/platform/Operations')->where('canOperateBackups', true)
            ->where('backups.latest.file', 'usk-20261212-020000-abc123.tar.uskbk')->where('backups.count', 1)
            ->where('backups.lastRestoreTest', fn ($at) => $at !== null)->has('backups.runs', 2));
    }

    public function test_only_the_super_admin_operates_backups(): void
    {
        foreach (['admin', 'rector', 'finance-officer'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role))
                ->post(route('dashboard.platform.backups.request'), ['kind' => 'backup', 'reason' => 'Tentative non autorisée'])->assertForbidden();
        }
        $this->assertSame(0, DB::table('backup_runs')->count());
    }
}
