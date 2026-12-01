<?php

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\Site;
use App\Models\User;
use App\Modules\Blog\Infrastructure\Persistence\Eloquent\Models\PostModel;
use App\Modules\Identity\Application\UseCases\LoginUser;
use App\Modules\Identity\Application\UseCases\ResetPassword;
use App\Modules\Identity\Domain\Exceptions\TooManyLoginAttemptsException;
use App\Modules\Identity\Infrastructure\Security\CacheLoginRateLimiter;
use App\Support\Revision;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Tests\TestCase;

final class Ordre01SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function account(array $overrides = []): array
    {
        return array_replace(['first_name' => 'Aline', 'last_name' => 'Mbuyi', 'gender' => 'female', 'nationality_code' => 'CD',
            'email' => 'aline@example.com', 'password' => 'Recette2026', 'password_confirmation' => 'Recette2026'], $overrides);
    }

    private function institutionalAdmin(): User
    {
        return User::factory()->create()->assignRole('admin');
    }

    public function test_the_sixth_attempt_is_refused_with_a_readable_delay(): void
    {
        $limiter = new CacheLoginRateLimiter;
        foreach (range(1, 5) as $attempt) {
            $limiter->hit('cible@example.com');
        }
        $this->travel(61)->seconds();
        try {
            $limiter->ensureIsNotLimited('CIBLE@example.com ');
            $this->fail('Le compte devait être temporairement bloqué.');
        } catch (TooManyLoginAttemptsException $exception) {
            $this->assertMatchesRegularExpression('/^Trop de tentatives\. Réessayez dans \d+ minutes?\.$/', $exception->getMessage());
        }
    }

    public function test_the_default_cache_is_persistent_outside_the_test_environment(): void
    {
        $source = file_get_contents(config_path('cache.php'));
        $this->assertStringContainsString("env('CACHE_STORE', env('CACHE_DRIVER', 'database'))", $source);
        $this->assertNotSame('array', config('cache.stores.database.driver'));
    }

    public function test_preflight_refuses_a_volatile_cache_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['cache.default' => 'array']);
        Artisan::call('app:preflight', ['--production' => true]);
        $this->assertStringContainsString('CACHE_STORE', Artisan::output());
    }

    public function test_an_address_designates_one_account_whatever_its_case(): void
    {
        $this->post('/app/register', $this->account(['email' => '  Aline@Example.COM ']))->assertRedirect(route('dashboard.index'));
        $this->assertDatabaseHas('users', ['email' => 'aline@example.com']);
        $this->post('/app/logout');
        $this->post('/app/register', $this->account(['email' => 'ALINE@example.com']))->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
        $this->post('/app/login', ['email' => 'ALINE@EXAMPLE.COM', 'password' => 'Recette2026'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_the_database_itself_refuses_a_second_case_variant(): void
    {
        User::factory()->create(['email' => 'seul@example.com']);
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        $row = (array) DB::table('users')->first();
        unset($row['id']);
        DB::table('users')->insert(['email' => 'SEUL@example.com'] + $row);
    }

    public function test_migration_normalises_addresses_and_keeps_every_colliding_account(): void
    {
        $migration = require database_path('migrations/2026_12_01_130000_secure_user_identity.php');
        $migration->down();
        $row = fn (string $email) => ['last_name' => 'A', 'first_name' => 'B', 'email' => $email, 'password' => 'x', 'created_at' => now(), 'updated_at' => now()];
        DB::table('users')->insert([$row('Unique@Example.com'), $row('double@example.com'), $row('Double@example.com')]);
        $migration->up();
        $this->assertEqualsCanonicalizing(['unique@example.com', 'double@example.com', 'Double@example.com'], DB::table('users')->pluck('email')->all());
        $this->assertTrue(Schema::hasColumn('users', 'deactivated_at'));
        $this->assertSame(1, Artisan::call('usk:email-collisions'));
        $this->assertStringContainsString('Double@example.com', Artisan::output());
    }

    public function test_concurrent_registration_returns_a_form_error_and_one_account(): void
    {
        // Le second envoi franchit la validation avant que le premier ne soit enregistré.
        User::saving(function (User $user) {
            if ($user->email === 'aline@example.com' && ! DB::table('users')->where('email', $user->email)->exists()) {
                DB::table('users')->insert(['last_name' => 'A', 'first_name' => 'B', 'email' => $user->email, 'password' => 'x']);
            }
        });
        $this->post('/app/register', $this->account())->assertRedirect(route('register.show'))->assertSessionHasErrors('email');
        $this->assertSame(1, DB::table('users')->where('email', 'aline@example.com')->count());
        $this->assertGuest();
    }

    public function test_new_passwords_follow_the_policy_and_existing_accounts_keep_working(): void
    {
        foreach (['court1', 'uniquementdeslettres', '1234567890'] as $password) {
            $this->post('/app/register', $this->account(['password' => $password, 'password_confirmation' => $password]))->assertSessionHasErrors('password');
        }
        User::factory()->create(['email' => 'ancien@example.com', 'password' => bcrypt('ancien')]);
        $this->post('/app/login', ['email' => 'ancien@example.com', 'password' => 'ancien'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_registration_is_throttled_with_a_french_message(): void
    {
        foreach (range(1, 6) as $attempt) {
            $this->post('/app/register', $this->account(['password' => 'x']));
        }
        $this->post('/app/register', $this->account())->assertStatus(303)->assertRedirect(route('register.show'))->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Trop de tentatives', session('errors')->first('email'));
        $this->postJson('/app/register', $this->account())->assertStatus(429)->assertJsonStructure(['message']);
        $this->assertSame(0, User::count());
    }

    public function test_password_reset_accepts_another_case_and_is_throttled(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com']);
        $token = Password::createToken($user);
        $this->assertTrue(app(ResetPassword::class)->execute('RESET@Example.com', 'Nouveau2026', $token));
        $this->assertSame($user->id, app(LoginUser::class)->execute('reset@example.com', 'Nouveau2026'));
        foreach (range(1, 6) as $attempt) {
            $this->post('/app/reset-password', ['email' => 'reset@example.com', 'token' => 'abc', 'password' => 'Nouveau2026', 'password_confirmation' => 'Nouveau2026']);
        }
        $this->post('/app/reset-password', ['email' => 'reset@example.com', 'token' => 'abc'])->assertRedirect(route('password.request'));
    }

    public function test_an_invalid_oauth_return_goes_back_to_login_without_error_500(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);
        $this->get('/auth/google/callback')->assertRedirect(route('login.show'))->assertSessionHasErrors('email');
        $this->get('/auth/inconnu/callback')->assertNotFound();
        $this->assertGuest();
    }

    public function test_malformed_identifiers_are_not_found_instead_of_server_errors(): void
    {
        $admin = $this->institutionalAdmin();
        $this->actingAs($admin);
        foreach (['finance/receipts/abc/verify', 'finance/receipts/12/verify', 'blog/abc', 'blog/99999999999999999999999', 'faculties/abc',
            'app/dashboard/admin/faculties/abc', 'app/dashboard/admin/enrollments/abc', 'app/dashboard/admin/posts/abc/edit',
            'app/dashboard/admin/finance/payments/abc/receipt', 'app/dashboard/admin/student-academic/99999999999999999999999',
            'app/dashboard/admin/academic-years/99999999999999999999', 'app/dashboard/enrollments/pas-un-uuid',
            'app/dashboard/enrollments/pas-un-uuid/edit', 'app/dashboard/admin/levels/details/1e5'] as $path) {
            $this->assertSame(404, $this->get('/'.$path)->status(), $path);
        }
        $this->get('/verifier/document/inconnu')->assertNotFound();
    }

    public function test_public_contents_require_the_permission_and_a_university_wide_scope(): void
    {
        $faculty = Faculty::create(['name' => 'Faculté de droit', 'code' => 'DRT']);
        $post = PostModel::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'Rentrée', 'slug' => 'rentree', 'status' => 'draft', 'author_id' => User::factory()->create()->id]);
        $scoped = $this->institutionalAdmin();
        $scoped->academicFaculties()->attach($faculty);
        $noPermission = User::factory()->create()->assignRole('academic-secretary');
        $student = User::factory()->create()->assignRole('student');
        $base = '/app/dashboard/admin';
        foreach ([$scoped, $noPermission, $student] as $actor) {
            $this->actingAs($actor);
            foreach (['/posts', '/dashboard/blog/rentree', '/site', '/seo'] as $path) {
                $this->get($base.$path)->assertForbidden();
            }
            $this->post($base.'/posts', ['title' => 'Intrusion'])->assertForbidden();
            $this->put($base.'/posts/'.$post->id, ['title' => 'Intrusion'])->assertForbidden();
            $this->delete($base.'/posts/'.$post->id)->assertForbidden();
            $this->post($base.'/dashboard/blog/categories', ['name' => 'Intrusion'])->assertForbidden();
            $this->put($base.'/site/1', ['siteName' => 'Intrusion'])->assertForbidden();
            $this->put($base.'/seo/settings', [])->assertForbidden();
            $this->put($base.'/seo/pages', [])->assertForbidden();
            $this->put($base.'/seo/legal/privacy', [])->assertForbidden();
        }
        $this->assertSame('Rentrée', $post->fresh()->title);
        $this->assertDatabaseCount('categories', 0);
        $this->actingAs($this->institutionalAdmin());
        foreach (['/posts', '/dashboard/blog/rentree', '/site', '/seo'] as $path) {
            $this->get($base.$path)->assertOk();
        }
    }

    public function test_two_posts_may_share_a_title_and_a_stale_edit_is_refused(): void
    {
        $this->actingAs($this->institutionalAdmin());
        foreach (range(1, 3) as $copy) {
            $this->post('/app/dashboard/admin/posts', ['title' => 'Rentrée académique', 'excerpt' => 'Extrait', 'content' => 'Texte', 'status' => 'draft'])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(['rentree-academique', 'rentree-academique-2', 'rentree-academique-3'], PostModel::orderBy('id')->pluck('slug')->all());
        $post = PostModel::first();
        $url = '/app/dashboard/admin/posts/'.$post->id;
        $revision = Revision::of($post, ['views', 'likes', 'comments_count']);
        DB::table('posts')->increment('views');
        $this->put($url, ['title' => 'Première version', 'revision' => $revision])->assertSessionHasNoErrors();
        $this->put($url, ['title' => 'Version périmée', 'revision' => $revision])->assertSessionHasErrors('revision');
        $this->assertSame('Première version', $post->fresh()->title);
    }

    public function test_site_and_seo_refuse_a_stale_edit(): void
    {
        $this->actingAs($this->institutionalAdmin());
        $revision = Revision::of(Site::first());
        $url = '/app/dashboard/admin/site/1';
        $this->put($url, ['siteName' => 'USK', 'revision' => $revision])->assertSessionHasNoErrors();
        $this->put($url, ['siteName' => 'Écrasement', 'revision' => $revision])->assertSessionHasErrors('revision');
        $this->assertSame('USK', Site::first()->site_name);
        $payload = ['path' => '/', 'title' => 'Accueil', 'indexable' => true, 'revision' => Revision::of(null)];
        $this->put('/app/dashboard/admin/seo/pages', $payload)->assertSessionHasNoErrors();
        $this->put('/app/dashboard/admin/seo/pages', ['title' => 'Écrasement'] + $payload)->assertSessionHasErrors('revision');
    }

    public function test_a_deactivated_account_can_neither_sign_in_nor_continue_its_session(): void
    {
        $user = User::factory()->create(['email' => 'parti@example.com'])->assignRole('user');
        $this->actingAs($user)->get('/app/dashboard/enrollments')->assertOk();
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->get('/app/dashboard/enrollments')->assertRedirect(route('login.show'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/app/login', ['email' => 'parti@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sqlite_is_configured_to_wait_and_to_serialise_writes(): void
    {
        $this->assertGreaterThanOrEqual(5000, config('database.connections.sqlite.busy_timeout'));
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));
        $this->assertSame('WAL', config('database.connections.sqlite.journal_mode'));
        if (DB::getDriverName() === 'sqlite') {
            $this->assertSame(1, (int) DB::selectOne('pragma foreign_keys')->foreign_keys);
        }
    }
}
