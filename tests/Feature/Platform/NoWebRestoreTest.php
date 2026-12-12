<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** PR 7 : aucune restauration ni commande système depuis le navigateur ; la console ne fait que consigner les tests. */
final class NoWebRestoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_http_code_restores_opens_or_runs_a_backup(): void
    {
        $forbidden = ['usk:restore', 'usk:backup-open', 'usk:backup', 'SqliteBackups', 'DatabaseBackups', 'BackupVault', 'Artisan::call', 'Process::', 'shell_exec', 'proc_open', 'exec('];
        $files = Finder::create()->files()->name('*.php')->in([app_path('Http'), ...glob(app_path('Modules/*/Infrastructure/Http'))]);
        foreach ($files as $file) {
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsString($needle, $file->getContents(), $file->getRelativePathname().' ne doit pas appeler '.$needle);
            }
        }
    }

    public function test_no_web_route_restores(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri())->filter(fn ($uri) => str_contains($uri, 'restore'));
        $this->assertSame(['app/dashboard/platform/backups/restore-tests'], $routes->values()->all());
    }

    public function test_recording_a_restore_test_touches_no_file(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-norestore-'.bin2hex(random_bytes(5));
        File::makeDirectory($root, 0700, true);
        File::put($root.'/usk-a.tar.uskbk', 'archive');
        config(['backup.directory' => $root]);
        $before = hash_file('sha256', $root.'/usk-a.tar.uskbk');

        $this->actingAs(User::factory()->create()->assignRole('super-admin'))
            ->post(route('dashboard.platform.backups.restore-test'), ['file' => 'usk-a.tar.uskbk', 'succeeded' => true, 'notes' => 'Test fait sur la machine distante'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['usk-a.tar.uskbk'], array_map('basename', glob($root.'/*')));
        $this->assertSame($before, hash_file('sha256', $root.'/usk-a.tar.uskbk'));
        File::deleteDirectory($root);
    }
}
