<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Support\SqliteBackups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class InstallationAndBackupTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = ['--email' => 'Premiere@Universite.CD', '--last-name' => 'Mbuyi', '--first-name' => 'Aline'];

    public function test_the_first_administrators_receive_a_personal_link_and_no_known_password(): void
    {
        Notification::fake();
        $this->artisan('usk:install', self::ADMIN + ['--platform-email' => 'plateforme@universite.cd', '--platform-last-name' => 'Nsimba', '--platform-first-name' => 'Paul'])
            ->assertSuccessful();
        $admin = User::where('email', 'premiere@universite.cd')->sole();
        $platform = User::where('email', 'plateforme@universite.cd')->sole();
        $this->assertSame(['admin'], $admin->roles->pluck('name')->all());
        $this->assertSame(['super-admin'], $platform->roles->pluck('name')->all());
        $this->assertFalse(Hash::check('password', $admin->password));
        $this->assertFalse($admin->hasVerifiedEmail());
        Notification::assertSentTo([$admin, $platform], StaffInvitation::class);
        $this->assertDatabaseHas('academic_audits', ['action' => 'institution_installed', 'actor_id' => $admin->id]);
    }

    public function test_the_activation_link_opens_the_administrator_space(): void
    {
        Notification::fake();
        Artisan::call('usk:install', self::ADMIN + ['--show-links' => true]);
        $this->assertSame(1, preg_match('#reset-password/([^?\s]+)\?#', Artisan::output(), $match) ?: preg_match('#/([a-f0-9]{64})\?#', Artisan::output(), $match));
        $this->post(route('password.update'), ['token' => $match[1], 'email' => 'premiere@universite.cd',
            'password' => 'Recette2026', 'password_confirmation' => 'Recette2026'])->assertSessionHasNoErrors();
        $this->post('/app/login', ['email' => 'premiere@universite.cd', 'password' => 'Recette2026'])->assertRedirect();
        $this->assertAuthenticated();
        $this->get(route('dashboard.index', ['espace' => 'administration']))->assertOk();
    }

    public function test_running_the_installation_again_never_adds_an_administrator(): void
    {
        Notification::fake();
        $this->artisan('usk:install', self::ADMIN)->assertSuccessful();
        $this->artisan('usk:install', ['--email' => 'intrus@universite.cd', '--last-name' => 'X', '--first-name' => 'Y'])->assertSuccessful();
        $this->assertDatabaseMissing('users', ['email' => 'intrus@universite.cd']);
        $this->artisan('usk:install')->assertSuccessful();
        $this->assertSame(1, User::count());
    }

    public function test_the_installation_refuses_incomplete_or_already_used_identities(): void
    {
        $this->artisan('usk:install')->assertFailed();
        $this->artisan('usk:install', ['--email' => 'adresse', '--last-name' => 'X', '--first-name' => 'Y'])->assertFailed();
        User::factory()->create(['email' => 'premiere@universite.cd']);
        $this->artisan('usk:install', self::ADMIN)->assertFailed();
        $this->assertSame(1, User::count());
    }

    public function test_demonstration_data_are_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        $users = User::count();
        foreach ([[false, 'MotDePasse-tres-long'], [true, 'password']] as [$allowed, $password]) {
            config(['academic_demo.allowed' => $allowed, 'academic_demo.password' => $password]);
            try {
                Artisan::call('db:seed', ['--force' => true]);
                $this->fail('Les données fictives devaient être refusées.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('usk:install', $exception->getMessage());
            }
        }
        $this->assertSame($users, User::count());
    }

    public function test_production_preflight_detects_demonstration_accounts_and_known_passwords(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        Artisan::call('app:preflight', ['--production' => true, '--database' => true]);
        $output = Artisan::output();
        $this->assertStringContainsString('usk:install', $output);
        $this->assertStringContainsString('MAIL_MAILER', $output);
        User::factory()->create(['email' => 'admin@usk.test'])->syncRoles('admin');
        Artisan::call('app:preflight', ['--production' => true, '--database' => true]);
        $output = Artisan::output();
        $this->assertStringContainsString('@usk.test', $output);
        $this->assertStringContainsString('mot de passe public', $output);
    }

    public function test_a_sqlite_backup_is_restored_identically_and_never_overwrites(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-backup-'.bin2hex(random_bytes(6));
        File::makeDirectory($root.'/storage/app/private/dossiers', 0700, true);
        $default = config('database.default');
        $storage = storage_path();
        try {
            touch($root.'/source.sqlite');
            config(['database.default' => 'backup_test', 'database.connections.backup_test' => ['driver' => 'sqlite', 'database' => $root.'/source.sqlite',
                'foreign_key_constraints' => true, 'journal_mode' => 'WAL', 'prefix' => '']]);
            Schema::create('releves', fn ($table) => $table->id()->from(1));
            DB::table('releves')->insert([['id' => 1], ['id' => 2]]);
            $this->app->useStoragePath($root.'/storage');
            File::put($root.'/storage/app/private/dossiers/piece.pdf', 'pièce privée');
            $backups = new SqliteBackups;
            $backup = $backups->create($root.'/sauvegardes');
            DB::table('releves')->insert(['id' => 3]);

            $restored = $backups->restore($backup['directory'], $root.'/restauration');
            $this->assertSame(2, $restored['rows']);
            $this->assertSame('pièce privée', File::get($restored['files'].'/private/dossiers/piece.pdf'));
            $this->assertSame(3, DB::table('releves')->count());
            $this->assertRefused(fn () => $backups->restore($backup['directory'], $root.'/restauration'), 'existe déjà');
            File::append($backup['directory'].'/database.sqlite', 'x');
            $this->assertRefused(fn () => $backups->restore($backup['directory'], $root.'/autre'), 'altérée');
        } finally {
            DB::purge('backup_test');
            config(['database.default' => $default]);
            $this->app->useStoragePath($storage);
            File::deleteDirectory($root);
        }
    }

    private function assertRefused(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }
        $this->fail('Refus attendu : '.$message);
    }
}
