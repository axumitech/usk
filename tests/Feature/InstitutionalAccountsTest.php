<?php

namespace Tests\Feature;

use App\Models\AcademicStructure\AcademicCycle;
use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicStructure\AcademicPromotion;
use App\Models\AcademicStructure\University;
use App\Models\Faculty;
use App\Models\User;
use App\Modules\Identity\Application\UseCases\ResetPassword;
use App\Modules\Progression\Application\AcademicLifecycle;
use App\Notifications\StaffInvitation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class InstitutionalAccountsTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\CreatesStudentContext;

    private const URL = '/app/dashboard/admin/accounts';

    private User $admin;

    private Faculty $faculty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->faculty = Faculty::create(['name' => 'Faculté de droit', 'code' => 'DRT']);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['last_name' => 'Kanza', 'first_name' => 'Marie', 'email' => 'Doyen@usk.test', 'roles' => ['dean'],
            'faculties' => [$this->faculty->id], 'permissions' => [], 'reason' => 'Nomination par décision rectorale'], $overrides);
    }

    public function test_an_administrator_opens_a_scoped_account_that_activates_itself_by_email(): void
    {
        Notification::fake();
        $this->actingAs($this->admin)->get(self::URL)->assertOk()->assertInertia(fn (Assert $page) => $page->component('dashboard/accounts/Index')->has('roles', 9));
        $this->post(self::URL, $this->payload(['permissions' => [AcademicLifecycle::GRADUATE]]))->assertStatus(303)->assertSessionHasNoErrors();
        $dean = User::where('email', 'doyen@usk.test')->sole();
        $this->assertTrue($dean->hasRole('dean') && $dean->can(AcademicLifecycle::GRADUATE) && $dean->can('approve academic progression'));
        $this->assertSame([$this->faculty->id], $dean->academicFaculties()->pluck('faculties.id')->all());
        $this->assertNull($dean->email_verified_at);
        $this->assertDatabaseHas('academic_audits', ['action' => 'institutional_account_created', 'entity_id' => $dean->id, 'actor_id' => $this->admin->id]);
        $token = null;
        Notification::assertSentTo($dean, StaffInvitation::class, function ($notice) use (&$token, $dean) {
            preg_match('#reset-password/([a-zA-Z0-9]+)#', $notice->toMail($dean)->viewData['actionUrl'], $match);

            return (bool) ($token = $match[1]);
        });
        $this->assertTrue(app(ResetPassword::class)->execute('doyen@usk.test', 'Nouveau2026', $token));
        $this->assertTrue($dean->fresh()->hasVerifiedEmail());
        $this->actingAs($dean->fresh())->get('/app/dashboard/admin/levels')->assertOk();
        $this->get('/app/dashboard/admin/finance')->assertForbidden();
        $this->get(self::URL)->assertForbidden();
    }

    public function test_access_requires_the_permission_and_a_university_wide_scope(): void
    {
        $scoped = User::factory()->create()->assignRole('admin');
        $scoped->academicFaculties()->attach($this->faculty);
        $secretary = User::factory()->create()->assignRole('academic-secretary');
        $target = User::factory()->create()->assignRole('user');
        foreach ([$scoped, $secretary, $target] as $actor) {
            $this->actingAs($actor)->get(self::URL)->assertForbidden();
            $this->post(self::URL, $this->payload())->assertForbidden();
            $this->put(self::URL.'/'.$target->id.'/access', ['roles' => ['rector'], 'reason' => 'Tentative interdite'])->assertForbidden();
            $this->put(self::URL.'/'.$this->admin->id.'/activation', ['active' => false, 'reason' => 'Tentative interdite'])->assertForbidden();
        }
        $this->assertFalse($target->fresh()->hasRole('rector'));
        $this->assertNull($this->admin->fresh()->deactivated_at);
    }

    public function test_privileged_and_unknown_roles_cannot_be_assigned(): void
    {
        $target = User::factory()->create()->assignRole('user');
        $this->actingAs($this->admin);
        foreach (['admin', 'super-admin', 'student', 'professor', 'inconnu'] as $role) {
            $this->put(self::URL.'/'.$target->id.'/access', ['roles' => [$role], 'reason' => 'Tentative interdite'])->assertSessionHasErrors('roles.0');
        }
        $this->put(self::URL.'/'.$target->id.'/access', ['roles' => ['dean'], 'permissions' => ['manage users'], 'faculties' => [$this->faculty->id], 'reason' => 'Tentative interdite'])
            ->assertSessionHasErrors('permissions.0');
        $this->assertSame(['user'], $target->fresh()->getRoleNames()->all());
        $platform = User::factory()->create()->assignRole('super-admin');
        $this->put(self::URL.'/'.$platform->id.'/access', ['roles' => [], 'reason' => 'Tentative interdite'])->assertForbidden();
        $this->put(self::URL.'/'.$this->admin->id.'/access', ['roles' => ['rector'], 'reason' => 'Auto-attribution'])->assertSessionHasErrors('account');
    }

    public function test_scopes_are_required_replaced_and_removed_with_their_function(): void
    {
        $department = AcademicDepartment::create(['name' => 'Droit privé', 'code' => 'DRP', 'faculty_id' => $this->faculty->id]);
        $target = User::factory()->create()->assignRole('professor');
        $url = self::URL.'/'.$target->id.'/access';
        $this->actingAs($this->admin);
        $this->put($url, ['roles' => ['dean'], 'reason' => 'Sans faculté'])->assertSessionHasErrors('faculties');
        $this->put($url, ['roles' => ['department-head'], 'reason' => 'Sans département'])->assertSessionHasErrors('departments');
        $this->put($url, ['roles' => ['department-head'], 'departments' => [$department->id], 'reason' => 'Nomination du chef'])->assertSessionHasNoErrors();
        $this->assertTrue($target->fresh()->hasRole('professor') && $target->fresh()->hasRole('department-head'));
        $this->assertDatabaseHas('department_staff', ['user_id' => $target->id, 'department_id' => $department->id]);
        $this->put($url, ['roles' => [], 'reason' => 'Fin de mandat du chef'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('department_staff', ['user_id' => $target->id]);
        $this->assertSame(['professor'], $target->fresh()->getRoleNames()->all());
        $this->assertSame(2, DB::table('academic_audits')->where('action', 'institutional_account_access')->where('entity_id', $target->id)->count());
    }

    public function test_deactivation_closes_access_and_keeps_the_last_administrator(): void
    {
        $other = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin);
        $this->put(self::URL.'/'.$this->admin->id.'/activation', ['active' => false, 'reason' => 'Auto-désactivation'])->assertSessionHasErrors('account');
        $this->put(self::URL.'/'.$other->id.'/activation', ['active' => false, 'reason' => 'Départ de l’université'])->assertSessionHasNoErrors();
        $this->assertNotNull($other->fresh()->deactivated_at);
        $this->assertFalse(User::administrators()->whereKey($other)->exists());
        $this->actingAs($other->fresh())->get('/app/dashboard')->assertRedirect(route('login.show'));
        // Le dernier administrateur institutionnel ne peut être ni désactivé ni limité à une faculté.
        $second = User::factory()->create()->assignRole(['dean']);
        $second->academicFaculties()->attach($this->faculty);
        $second->givePermissionTo('manage users');
        $service = app(\App\Modules\Identity\Application\Services\InstitutionalAccounts::class);
        foreach ([fn () => $service->activation($this->admin, $second, false, 'Tentative'),
            fn () => $service->access($this->admin, $second, ['roles' => [], 'faculties' => [$this->faculty->id], 'reason' => 'Tentative'])] as $attempt) {
            try {
                $attempt();
                $this->fail('Le dernier administrateur doit être conservé.');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertArrayHasKey('account', $exception->errors());
            }
        }
        $this->assertNull($this->admin->fresh()->deactivated_at);
    }

    public function test_a_representative_must_be_confirmed_in_the_promotion_and_keeps_the_student_space(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $university = University::create(['context_key' => 'current', 'code' => 'TEST', 'name' => 'Université de test']);
        $cycle = AcademicCycle::create(['university_id' => $university->id, 'name' => 'Licence', 'code' => 'L', 'normal_duration' => 3,
            'progression_mode' => 'annual', 'weighting_mode' => 'credits', 'periods' => []]);
        $program = AcademicProgram::create(['faculty_id' => $entry->level->faculty_id, 'academic_cycle_id' => $cycle->id, 'code' => 'LAW', 'name' => 'Droit']);
        $promotion = AcademicPromotion::create(['academic_program_id' => $program->id, 'level_id' => $entry->level_id,
            'academic_year_id' => $entry->academic_year_id, 'name' => 'Promotion', 'code' => 'L1']);
        $url = self::URL.'/'.$student->id.'/access';
        $payload = ['roles' => ['promotion-representative'], 'promotions' => [$promotion->id], 'reason' => 'Élection du représentant'];
        $this->actingAs($this->admin);
        $this->put($url, $payload)->assertSessionHasErrors('promotions');
        $entry->update(['academic_promotion_id' => $promotion->id]);
        $this->put($url, ['roles' => ['dean'], 'faculties' => [$this->faculty->id], 'reason' => 'Cumul interdit'])->assertSessionHasErrors('roles');
        $this->put($url, $payload)->assertSessionHasNoErrors();
        $student = $student->fresh();
        $this->actingAs($student)->get('/app/dashboard')->assertRedirect('/app/dashboard/student');
        $this->get('/app/dashboard/student')->assertOk()->assertInertia(fn (Assert $page) => $page->where('workspaces.0.key', 'student')->where('workspaces.1.key', 'representation'));
        $this->get('/app/dashboard/delegation?vue=promotion')->assertOk()->assertInertia(fn (Assert $page) => $page->has('promotions', 1));
        $this->get('/app/dashboard/admin/enrollments')->assertForbidden();
    }

    public function test_every_function_lands_on_an_authorised_page(): void
    {
        $department = AcademicDepartment::create(['name' => 'Droit privé', 'code' => 'DRP', 'faculty_id' => $this->faculty->id]);
        foreach (['rector', 'academic-secretary', 'dean', 'vice-dean', 'registrar', 'admissions-officer', 'finance-officer', 'department-head', 'admin', 'professor', 'user'] as $role) {
            $actor = User::factory()->create()->assignRole($role);
            if (in_array($role, \App\Support\UniversityRoles::FACULTY_STAFF, true)) {
                $actor->academicFaculties()->attach($this->faculty);
            }
            if ($role === 'department-head') {
                DB::table('department_staff')->insert(['user_id' => $actor->id, 'department_id' => $department->id]);
            }
            $this->actingAs($actor)->followingRedirects()->get('/app/dashboard')->assertOk();
            foreach (\App\Support\Workspaces::for($actor) as $space) {
                $this->followingRedirects()->get($space['href'])->assertOk();
            }
        }
    }

    public function test_the_institution_tab_is_refused_to_faculty_officers(): void
    {
        $dean = User::factory()->create()->assignRole('dean');
        $dean->academicFaculties()->attach($this->faculty);
        $this->actingAs($dean)->get('/app/dashboard/admin/academic-structure?tab=institution')->assertForbidden();
        $this->get('/app/dashboard/admin/academic-structure?tab=programs')->assertOk();
    }

    public function test_a_jury_seat_opens_only_that_session(): void
    {
        $teacher = User::factory()->create()->assignRole('professor');
        $this->actingAs($teacher)->get('/app/dashboard/admin/academic-results')->assertForbidden();
        $this->assertTrue(\App\Modules\Results\Application\ResultsAccess::eligible($teacher, $this->faculty->id));
        $student = User::factory()->create()->assignRole('student');
        $this->assertFalse(\App\Modules\Results\Application\ResultsAccess::eligible($student, $this->faculty->id));

        // A designation gives the right to decide in its own session, once present, and nowhere else.
        $session = fn (array $jury, array $attendance) => (new \App\Models\Student\AcademicDeliberation)->forceFill([
            'context' => ['faculty_id' => $this->faculty->id], 'jury' => $jury, 'attendance' => $attendance]);
        $access = app(\App\Modules\Results\Application\ResultsAccess::class);
        $refused = function (callable $check) {
            try {
                $check();
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                return $error->getStatusCode() === 403;
            }

            return false;
        };
        $own = $session(['ids' => [$teacher->id], 'chair' => 0], [$teacher->id]);
        $access->jury($teacher, $own);
        $this->assertTrue($refused(fn () => $access->jury($teacher, $own, chair: true)));
        $this->assertTrue($refused(fn () => $access->jury($teacher, $session(['ids' => [$teacher->id], 'chair' => 0], []))));
        $this->assertTrue($refused(fn () => $access->jury($teacher, $session(['ids' => [], 'chair' => 0], [$teacher->id]))));
        $teacher->forceFill(['deactivated_at' => now()])->save();
        $this->assertFalse(\App\Modules\Results\Application\ResultsAccess::eligible($teacher, $this->faculty->id));
        $this->assertTrue($refused(fn () => $access->jury($teacher, $own)));
    }
}
