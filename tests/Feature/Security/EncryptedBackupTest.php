<?php

namespace Tests\Feature\Security;

use App\Support\BackupVault;
use App\Support\DatabaseBackups;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/** Lot D : sauvegardes chiffrées par clé publique, récupérées hors site, surveillées et restaurables. */
final class EncryptedBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $storage;

    private string $default;

    private array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-lot-d-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->root.'/storage/app/private/dossiers', 0700, true);
        $this->storage = storage_path();
        $this->default = config('database.default');
        $this->keys = BackupVault::keypair();
        File::put($this->root.'/secret.key', $this->keys['secret']);
        config(['mail.default' => 'array', 'security.monitoring.alert_recipients' => ['securite@universite.test'],
            'backup.directory' => $this->root.'/sauvegardes', 'backup.public_key' => $this->keys['public'], 'backup.require_encryption' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('backup_test');
        config(['database.default' => $this->default]);
        $this->app->useStoragePath($this->storage);
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** Base SQLite de production simulée, avec une pièce justificative privée. */
    private function useSourceDatabase(): void
    {
        touch($this->root.'/source.sqlite');
        config(['database.default' => 'backup_test', 'database.connections.backup_test' => ['driver' => 'sqlite', 'database' => $this->root.'/source.sqlite',
            'foreign_key_constraints' => true, 'journal_mode' => 'WAL', 'prefix' => '']]);
        Schema::create('releves', fn ($table) => $table->id());
        Schema::create('security_events', function ($table) {
            $table->id();
            foreach (['event', 'severity', 'identifier', 'ip', 'user_agent', 'method', 'path', 'context'] as $column) {
                $table->string($column)->nullable();
            }
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        DB::table('releves')->insert([['id' => 1], ['id' => 2]]);
        $this->app->useStoragePath($this->root.'/storage');
        File::put($this->root.'/storage/app/private/dossiers/piece.pdf', 'MARQUEUR-PIECE-PRIVEE');
    }

    private function run_(string $command, array $options = []): int
    {
        return $this->withoutMockingConsoleOutput()->artisan($command, $options);
    }

    private function subjects(): array
    {
        return array_map(fn ($sent) => $sent->getOriginalMessage()->getSubject(), iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
    }

    private function latestArchive(): string
    {
        $files = File::glob($this->root.'/sauvegardes/*'.DatabaseBackups::EXTENSION);
        $this->assertCount(1, $files);

        return $files[0];
    }

    private function refused(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('accepté : '.$message);
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function test_the_vault_round_trips_and_detects_any_alteration(): void
    {
        $plain = $this->root.'/clair.bin';
        File::put($plain, random_bytes(2_621_440)); // 2,5 Mio : plusieurs blocs
        BackupVault::encrypt($plain, $this->root.'/c.uskbk', $this->keys['public']);
        BackupVault::decrypt($this->root.'/c.uskbk', $this->root.'/d.bin', $this->keys['secret']);
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $this->root.'/d.bin'));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->root.'/c.uskbk')), -4));

        $this->refused(fn () => BackupVault::decrypt($this->root.'/c.uskbk', $this->root.'/x1', BackupVault::keypair()['secret']), 'Clé secrète incorrecte');
        $this->refused(fn () => BackupVault::decrypt($this->root.'/c.uskbk', $this->root.'/x2', $this->keys['public']), 'invalide');
        $this->refused(fn () => BackupVault::encrypt($plain, $this->root.'/c.uskbk', $this->keys['public']), 'existe déjà');

        $bytes = File::get($this->root.'/c.uskbk');
        $variants = [
            'altéré' => substr_replace($bytes, chr(ord($bytes[2_000_000]) ^ 1), 2_000_000, 1),
            'tronqué' => substr($bytes, 0, 1_048_576 + 17 + 6 + 4 + 80 + 24),
            'complété' => $bytes.'x',
        ];
        foreach ($variants as $name => $content) {
            File::put($this->root."/{$name}.uskbk", $content);
            try {
                BackupVault::decrypt($this->root."/{$name}.uskbk", $this->root."/{$name}.out", $this->keys['secret']);
                $this->fail("sauvegarde {$name} acceptée");
            } catch (RuntimeException) {
                $this->assertFileDoesNotExist($this->root."/{$name}.out", 'aucune sortie partielle');
            }
        }
    }

    public function test_backup_is_encrypted_leaves_no_plaintext_and_restores_on_an_isolated_machine(): void
    {
        $this->useSourceDatabase();

        $this->assertSame(0, $this->run_('usk:backup'));
        $archive = $this->latestArchive();
        $this->assertSame([], File::directories($this->root.'/sauvegardes'), 'aucune copie en clair conservée');
        $this->assertSame([], File::glob($this->root.'/sauvegardes/*.tar'));
        $this->assertStringNotContainsString('MARQUEUR-PIECE-PRIVEE', File::get($archive));
        $this->assertStringNotContainsString('CREATE TABLE', File::get($archive));
        $this->assertFileExists($archive.'.sha256');
        $this->assertTrue(DB::table('security_events')->where('event', 'backup_completed')->exists());

        DB::table('releves')->insert(['id' => 3]);
        $this->assertSame(0, $this->run_('usk:backup-open', ['file' => $archive, 'target' => $this->root.'/ouverte', '--key-file' => $this->root.'/secret.key', '--verify-restore' => true]));
        $this->assertSame('MARQUEUR-PIECE-PRIVEE', File::get($this->root.'/ouverte/files/private/dossiers/piece.pdf'));
        $this->assertSame(3, DB::table('releves')->count(), 'la base en service n’est jamais touchée');

        $this->assertSame(1, $this->run_('usk:backup-open', ['file' => $archive, 'target' => $this->root.'/ouverte', '--key-file' => $this->root.'/secret.key']), 'destination existante');
        File::append($archive, 'x');
        $this->assertSame(1, $this->run_('usk:backup-open', ['file' => $archive, 'target' => $this->root.'/autre', '--key-file' => $this->root.'/secret.key']), 'empreinte');
    }

    public function test_production_refuses_an_unencrypted_backup_and_alerts(): void
    {
        $this->useSourceDatabase();
        config(['backup.public_key' => null]);

        $this->assertSame(1, $this->run_('usk:backup'));
        $this->assertDirectoryDoesNotExist($this->root.'/sauvegardes');
        $this->assertTrue(DB::table('security_events')->where('event', 'backup_failed')->exists());
        $this->assertSame(['[Sécurité] Échec de la sauvegarde'], $this->subjects());
    }

    public function test_postgresql_is_dumped_without_exposing_the_password_and_checked_with_pg_restore(): void
    {
        $this->app->useStoragePath($this->root.'/storage');
        File::put($this->root.'/storage/app/private/dossiers/piece.pdf', 'pièce');
        $stub = $this->root.'/bin';
        File::makeDirectory($stub);
        File::put($stub.'/pg_dump', "#!/usr/bin/env bash\nprintf '%s\\n' \"\$@\" > \"$stub/args\"\nprintf '%s' \"\$PGPASSWORD|\$PGSSLMODE\" > \"$stub/env\"\nfor a in \"\$@\"; do case \$a in --file=*) printf 'PGDMP-contenu' > \"\${a#--file=}\";; esac; done\n");
        File::put($stub.'/pg_restore', "#!/usr/bin/env bash\ngrep -q PGDMP \"\$2\" || exit 1\nprintf '1; TABLE DATA public users\\n2; TABLE DATA public student_payments\\n'\n");
        chmod($stub.'/pg_dump', 0755);
        chmod($stub.'/pg_restore', 0755);
        config(['backup.pg_dump' => $stub.'/pg_dump', 'backup.pg_restore' => $stub.'/pg_restore',
            'database.connections.prod_pg' => ['driver' => 'pgsql', 'host' => 'db.interne', 'port' => 5433, 'database' => 'usk', 'username' => 'usk_backup', 'password' => 'mot-de-passe-test', 'sslmode' => 'require']]);

        $backups = app(DatabaseBackups::class);
        config(['database.default' => 'prod_pg']);
        try {
            $created = $backups->create($this->root.'/sauvegardes');
        } finally {
            config(['database.default' => $this->default]);
        }
        $this->assertSame(['pgsql', 2, 1], [$created['engine'], $created['tables'], $created['files']]);
        $args = File::get($stub.'/args');
        $this->assertStringNotContainsString('mot-de-passe-test', $args, 'mot de passe absent de la ligne de commande');
        $this->assertStringContainsString('--host=db.interne', $args);
        $this->assertStringContainsString('--format=custom', $args);
        $this->assertSame('mot-de-passe-test|require', File::get($stub.'/env'));

        $archive = $backups->seal($created['directory'], $this->keys['public']);
        $opened = $backups->open($archive, $this->root.'/ouverte', $this->keys['secret']);
        $this->assertSame('pgsql', $opened['engine']);
        $this->assertSame(2, $backups->inspectDump($opened['directory'].'/database.pgdump'));
    }

    public function test_a_missing_stale_or_altered_backup_raises_an_alert(): void
    {
        $this->useSourceDatabase();
        $this->assertSame(1, $this->run_('usk:backup-check'), 'aucune sauvegarde');

        $this->run_('usk:backup');
        $archive = $this->latestArchive();
        $this->assertSame(0, $this->run_('usk:backup-check'));

        touch($archive, now()->subHours(30)->getTimestamp());
        $this->assertSame(1, $this->run_('usk:backup-check'), 'trop ancienne');
        touch($archive);
        File::put($archive.'.sha256', str_repeat('0', 64).'  x');
        $this->assertSame(1, $this->run_('usk:backup-check'), 'altérée');

        $this->assertSame(3, DB::table('security_events')->where('event', 'backup_stale')->count());
        $this->assertContains('[Sécurité] Sauvegarde absente, ancienne ou altérée', $this->subjects());
    }

    public function test_keygen_writes_the_secret_offline_and_never_replaces_a_key(): void
    {
        $file = $this->root.'/cle-secrete';
        $this->assertSame(0, $this->run_('usk:backup-keygen', ['secret-file' => $file]));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
        $secret = File::get($file);
        $this->assertSame(1, $this->run_('usk:backup-keygen', ['secret-file' => $file]));
        $this->assertSame($secret, File::get($file));
    }

    public function test_the_offsite_pull_never_overwrites_and_rejects_altered_archives(): void
    {
        if (! is_executable('/usr/bin/rsync') && trim((string) shell_exec('command -v rsync')) === '') {
            $this->markTestSkipped('rsync absent');
        }
        $this->useSourceDatabase();
        $this->run_('usk:backup');
        $archive = $this->latestArchive();
        $script = base_path('deploy/backup-pull.sh');

        $first = Process::run([$script, $this->root.'/sauvegardes/', $this->root.'/hors-site']);
        $this->assertTrue($first->successful(), $first->errorOutput());
        $copy = $this->root.'/hors-site/'.basename($archive);
        $this->assertFileEquals($archive, $copy);

        File::append($archive, 'rançongiciel');
        $this->assertTrue(Process::run([$script, $this->root.'/sauvegardes/', $this->root.'/hors-site'])->successful());
        $this->assertNotSame(File::get($archive), File::get($copy), 'la copie hors site n’est pas remplacée');

        File::append($copy, 'x');
        $altered = Process::run([$script, $this->root.'/sauvegardes/', $this->root.'/hors-site']);
        $this->assertFalse($altered->successful());
        $this->assertStringContainsString('ARCHIVE ALTÉRÉE', $altered->errorOutput());
    }

    public function test_deployment_backs_up_before_migrating_and_stops_if_the_backup_fails(): void
    {
        $workflow = Yaml::parseFile(base_path('.github/workflows/deploy.yml'));
        $scripts = collect($workflow['jobs'])->flatMap(fn ($job) => $job['steps'] ?? [])->pluck('with.script')->filter()
            ->filter(fn ($script) => str_contains($script, 'migrate --force'));
        $this->assertCount(1, $scripts);
        $script = $scripts->first();

        $backup = strpos($script, 'artisan usk:backup');
        $this->assertNotFalse($backup, 'sauvegarde absente du déploiement');
        $this->assertLessThan(strpos($script, 'artisan migrate --force'), $backup, 'sauvegarde avant la migration');
        $this->assertStringStartsWith('set -e', ltrim($script), 'un échec de sauvegarde arrête le déploiement');
        $this->assertStringNotContainsString('usk:backup ||', $script);
    }
}
