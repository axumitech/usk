<?php

namespace Tests\Feature;

use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicStructure\AcademicPromotion;
use App\Models\AcademicStructure\University;
use App\Models\Classes;
use App\Models\Courses;
use App\Models\Intake;
use App\Models\Level;
use App\Models\Professor;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Models\Student\CourseRegistration;
use App\Models\User;
use App\Modules\AcademicStructure\Application\Services\CurriculumService;
use App\Modules\AcademicStructure\Application\Services\StructureService;
use App\Modules\Student\Application\Services\AcademicEnrollmentService;
use App\Modules\Student\Application\Services\PedagogicalAutomation;
use App\Modules\Student\Application\Services\PedagogicalInterventions;
use App\Modules\Teaching\Application\Services\CourseRegistrationService;
use App\Modules\Teaching\Application\Services\TeachingOfferingService;
use App\Modules\Teaching\Application\Services\TeachingTeam;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStudentContext;
use Tests\TestCase;

class OrientationAndPedagogyTest extends TestCase
{
    use CreatesStudentContext, RefreshDatabase;

    private const REASON = 'Décision pédagogique validée par le responsable.';

    private User $admin;

    private AcademicProgram $program;

    /** A student placed in the given year of a four-year program without fixed department. */
    private function studentInYear(int $year, array $program = []): array
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->firstOrFail();
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::findOrCreate('admin', 'web'));
        $structure = app(StructureService::class);
        $common = ['revision' => 0, 'reason' => self::REASON, 'is_active' => true];
        $university = $structure->save('university', $common + ['code' => 'UNI', 'name' => 'Université'], $this->admin);
        $entry->level->faculty->forceFill(['university_id' => $university->id])->save();
        $entry->academicYear->forceFill(['university_id' => $university->id])->save();
        $cycle = $structure->save('cycle', $common + ['code' => 'LIC', 'name' => 'Licence', 'normal_duration' => 4, 'progression_mode' => 'annual', 'weighting_mode' => 'credits', 'periods' => [['code' => 'S1', 'name' => 'Semestre 1']]], $this->admin);
        // Codes deliberately unrelated to L1, L2, L3: the rule relies on the position in the program.
        $levels = collect([1, 2, 3, 4])->map(fn ($position) => $position === $year ? tap($entry->level)->update(['code' => 'ANNEE', 'title' => 'Année courante'])
            : Level::create(['faculty_id' => $entry->level->faculty_id, 'code' => 'AUTRE'.chr(64 + $position), 'title' => 'Autre '.$position, 'is_active' => true]));
        $this->program = $structure->save('program', $common + $program + ['code' => 'PROG', 'name' => 'Médecine', 'faculty_id' => $entry->level->faculty_id, 'academic_cycle_id' => $cycle->id, 'level_ids' => $levels->pluck('id')->all()], $this->admin);
        $department = AcademicDepartment::create(['faculty_id' => $entry->level->faculty_id, 'code' => 'CHIR', 'name' => 'Chirurgie', 'is_active' => true]);
        $entry->level->departmentOptions()->attach($department->id);

        return [$student, $entry->fresh(), $department];
    }

    private function choose(User $student, AcademicEnrollment $entry, int $department)
    {
        return $this->actingAs($student)->post('/app/dashboard/student/department?academic='.$entry->id, ['academic_department_id' => $department]);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([1, false])]
    #[\PHPUnit\Framework\Attributes\TestWith([2, false])]
    #[\PHPUnit\Framework\Attributes\TestWith([3, true])]
    #[\PHPUnit\Framework\Attributes\TestWith([4, true])]
    public function test_the_default_rule_refuses_the_first_two_years_and_opens_the_third(int $year, bool $open): void
    {
        [$student, $entry, $department] = $this->studentInYear($year);
        $this->actingAs($student)->get('/app/dashboard/student/overview?academic='.$entry->id)
            ->assertInertia(fn (Assert $p) => $p->has('department_options', $open ? 1 : 0)
                ->where('department_notice', $open ? null : 'Le choix du département se fait à partir de la 3ᵉ année de votre parcours.'));
        $response = $this->choose($student, $entry, $department->id);
        $open ? $response->assertRedirect() : $response->assertForbidden();
        $this->assertEquals($open ? $department->id : null, $entry->fresh()->academic_department_id);
        $this->assertDatabaseCount('academic_enrollment_changes', $open ? 1 : 0);
    }

    public function test_the_administration_changes_the_level_per_program_and_for_the_institution_with_history(): void
    {
        [$student, $entry, $department] = $this->studentInYear(2);
        $this->choose($student, $entry, $department->id)->assertForbidden();
        $payload = fn (array $extra) => ['code' => 'PROG', 'name' => 'Médecine', 'is_active' => true, 'reason' => self::REASON,
            'revision' => (int) $this->program->fresh()->revision, 'faculty_id' => $this->program->faculty_id,
            'academic_cycle_id' => $this->program->academic_cycle_id, 'level_ids' => $this->program->levels->pluck('id')->all()] + $extra;
        $url = route('dashboard.admin.academic-structure.references', ['kind' => 'program', 'id' => $this->program->id]);

        $this->actingAs($student)->post($url, $payload(['department_choice_year' => 2]))->assertForbidden();
        $this->actingAs($this->admin)->post($url, $payload(['department_choice_year' => 2]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academic_audits', ['action' => 'department_orientation_rule_changed', 'entity_id' => $this->program->id, 'actor_id' => $this->admin->id]);
        $this->choose($student, $entry, $department->id)->assertRedirect();
        $this->assertEquals($department->id, $entry->fresh()->academic_department_id);

        // Closing the orientation afterwards never rewrites what was decided.
        $this->actingAs($this->admin)->post($url, $payload(['department_choice_year' => 0]))->assertSessionHasNoErrors();
        $this->assertEquals($department->id, $entry->fresh()->academic_department_id);
        $change = DB::table('academic_enrollment_changes')->sole();
        $this->assertNull(json_decode($change->before, true)['academic_department_id']);
        $this->assertEquals($department->id, json_decode($change->after, true)['academic_department_id']);
        $this->assertEquals($student->id, $change->actor_id);
    }

    public function test_the_institution_default_is_configurable_without_code(): void
    {
        [$student, $entry, $department] = $this->studentInYear(1);
        $this->choose($student, $entry, $department->id)->assertForbidden();
        University::query()->update(['department_choice_year' => 1]);
        $this->choose($student, $entry, $department->id)->assertRedirect();
    }

    public function test_a_level_decision_prevails_and_can_return_to_the_rule(): void
    {
        [$student, $entry, $department] = $this->studentInYear(2);
        $config = route('dashboard.admin.academic-structure.department-options.update', $entry->level_id);
        $this->actingAs($this->admin)->put($config, ['student_department_choice_enabled' => true, 'department_ids' => [$department->id]])->assertSessionHasNoErrors();
        $this->assertTrue($entry->level->fresh()->student_department_choice_overridden);
        $this->put($config, ['follow_rule' => true, 'department_ids' => [$department->id]])->assertSessionHasNoErrors();
        $this->assertFalse($entry->level->fresh()->student_department_choice_overridden);
        $this->choose($student, $entry, $department->id)->assertForbidden();
    }

    public function test_incompatible_departments_are_refused(): void
    {
        [$student, $entry, $department] = $this->studentInYear(3);
        $unlisted = AcademicDepartment::create(['faculty_id' => $entry->level->faculty_id, 'code' => 'X', 'name' => 'Hors niveau', 'is_active' => true]);
        $inactive = AcademicDepartment::create(['faculty_id' => $entry->level->faculty_id, 'code' => 'Y', 'name' => 'Inactif', 'is_active' => false]);
        $entry->level->departmentOptions()->attach($inactive->id);
        foreach ([$unlisted, $inactive] as $refused) {
            $this->choose($student, $entry, $refused->id)->assertSessionHasErrors('academic_department_id');
        }
        $this->assertNull($entry->fresh()->academic_department_id);
        $this->choose($student, $entry, $department->id)->assertSessionHasNoErrors();
    }

    public function test_two_successive_submissions_keep_the_first_choice_and_one_history_line(): void
    {
        [$student, $entry, $department] = $this->studentInYear(3);
        $other = AcademicDepartment::create(['faculty_id' => $entry->level->faculty_id, 'code' => 'PED', 'name' => 'Pédiatrie', 'is_active' => true]);
        $entry->level->departmentOptions()->attach($other->id);
        $this->choose($student, $entry, $department->id)->assertSessionHasNoErrors();
        $this->choose($student, $entry, $department->id)->assertSessionHasNoErrors();
        $this->choose($student, $entry, $other->id)->assertSessionHasErrors('academic_department_id');
        $this->assertEquals($department->id, $entry->fresh()->academic_department_id);
        $this->assertDatabaseCount('academic_enrollment_changes', 1);
    }

    public function test_a_program_without_orientation_is_never_blocked(): void
    {
        [$student, $entry, $department] = $this->studentInYear(3, ['department_choice_year' => 0]);
        [, , , $offering] = $this->teachable($entry);
        $this->assertDatabaseCount('academic_course_registrations', 1);
        $this->actingAs($student)->get('/app/dashboard/student/courses?academic='.$entry->id)
            ->assertInertia(fn (Assert $p) => $p->has('department_options', 0)->has('courses', 1)->has('pedagogy_notices', 0));
        $this->choose($student, $entry, $department->id)->assertForbidden();
        $this->assertNotNull($offering);
    }

    public function test_a_delegated_secretary_manages_departments_without_being_sent_to_a_forbidden_page(): void
    {
        [, $entry, $department] = $this->studentInYear(3);
        $secretary = User::factory()->create();
        $secretary->assignRole(Role::findOrCreate('academic-secretary', 'web'));
        $secretary->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('manage academic access', 'web'));
        $destination = route('dashboard.admin.faculties.index', ['faculty' => $entry->level->faculty_id]);
        $this->actingAs($secretary)->put(route('dashboard.admin.academic-structure.department-options.update', $entry->level_id), [
            'student_department_choice_enabled' => true, 'department_ids' => [$department->id],
        ])->assertRedirect($destination)->assertSessionHasNoErrors();
        $this->get($destination)->assertOk()->assertInertia(fn (Assert $p) => $p->where('manageFaculties', false));
        $this->post(route('dashboard.admin.faculties.store'), [])->assertForbidden();
        $this->delete(route('dashboard.admin.faculties.destroy', $entry->level->faculty_id))->assertForbidden();
    }

    public function test_publication_registers_the_right_audience_once_and_respects_manual_withdrawals(): void
    {
        [$student, $entry] = $this->studentInYear(1);
        [$item, , , $offering] = $this->teachable($entry);
        $registration = CourseRegistration::sole();
        $this->assertSame('mandatory', $registration->mode);

        $automation = app(PedagogicalAutomation::class);
        $this->assertSame(0, $automation->forEnrollment($entry, $this->admin, self::REASON)['registered']);
        $this->assertDatabaseCount('academic_course_registrations', 1);

        app(CourseRegistrationService::class)->withdraw($registration, $this->admin, self::REASON);
        $automation->forEnrollment($entry, $this->admin, self::REASON);
        $this->assertSame(0, $offering->registrations()->whereNull('withdrawn_at')->count());
        $this->assertNotNull($item);
        $this->assertNotNull($student);
    }

    public function test_confirmation_assigns_the_only_group_and_registers_the_courses(): void
    {
        [, $entry] = $this->studentInYear(1);
        $group = $this->group($entry, 'A');
        $entry->update(['enrollment_status' => 'under_review']);
        [, , , $offering] = $this->teachable($entry);
        $this->assertDatabaseCount('academic_course_registrations', 0);
        config(['student.enrollment_requires_first_installment' => false]);
        app(AcademicEnrollmentService::class)->transition($entry->fresh(), $this->admin, [
            'operation_key' => (string) Str::uuid(), 'enrollment_status' => 'confirmed', 'reason' => self::REASON,
        ]);
        $this->assertEquals($group->id, $entry->fresh()->class_id);
        $this->assertSame(1, $offering->registrations()->whereNull('withdrawn_at')->count());
        $this->assertDatabaseHas('academic_enrollment_changes', ['academic_enrollment_id' => $entry->id, 'reason' => 'Groupe unique de la promotion : affectation automatique.']);
    }

    public function test_department_choice_opens_the_specialised_course_and_closes_nothing_common(): void
    {
        [$student, $entry, $department] = $this->studentInYear(3);
        [, , , $common] = $this->teachable($entry, null, 'COMMUN');
        [, , , $special] = $this->teachable($entry, $department->id, 'SPECIAL');
        $this->assertSame(0, $special->registrations()->count());
        $this->choose($student, $entry, $department->id)->assertSessionHasNoErrors();
        $this->assertSame(1, $special->registrations()->whereNull('withdrawn_at')->count());
        $this->assertSame(1, $common->registrations()->whereNull('withdrawn_at')->count());
    }

    public function test_a_program_owned_by_a_department_attaches_it_without_any_choice(): void
    {
        [, $entry, $department] = $this->studentInYear(1);
        $this->program->update(['academic_department_id' => $department->id]);
        $this->teachable($entry, $department->id);
        $this->assertEquals($department->id, $entry->fresh()->academic_department_id);
        $this->assertSame(1, CourseRegistration::whereNull('withdrawn_at')->count());
    }

    public function test_interventions_list_several_groups_and_assign_them_in_bulk_within_scope(): void
    {
        [$student, $entry] = $this->studentInYear(1);
        $a = $this->group($entry, 'A');
        $this->group($entry, 'B');
        $this->teachable($entry);
        $url = route('dashboard.admin.student-academic.interventions.index', ['category' => 'group']);
        $this->actingAs($student)->get($url)->assertForbidden();
        $this->actingAs($this->admin)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('dashboard/studentAcademic/Interventions')->has('entries.data', 1)->has('entries.data.0.groups', 2));
        foreach (array_keys(PedagogicalInterventions::CATEGORIES) as $category) {
            $this->get(route('dashboard.admin.student-academic.interventions.index', ['category' => $category]))->assertOk();
        }
        $assign = route('dashboard.admin.student-academic.interventions.group', $entry->academic_year_id);
        $payload = ['enrollments' => [$entry->id], 'class_id' => $a->id, 'reason' => self::REASON];
        $this->post($assign, ['enrollments' => [$entry->id, 999999]] + $payload)->assertSessionHasErrors('enrollments');
        $this->assertNull($entry->fresh()->class_id);

        $outside = User::factory()->create();
        $outside->assignRole('admin');
        $faculty = DB::table('faculties')->insertGetId(['name' => 'Autre faculté', 'code' => 'AUTRE']);
        $outside->academicFaculties()->attach($faculty);
        $this->actingAs($outside)->post($assign, $payload)->assertSessionHasErrors('enrollments');

        $this->actingAs($this->admin)->post($assign, $payload)->assertStatus(303)->assertSessionHasNoErrors();
        $this->assertEquals($a->id, $entry->fresh()->class_id);
    }

    public function test_bulk_synchronisation_repairs_an_incomplete_file_and_names_unpublished_courses(): void
    {
        config(['student.automatic_pedagogical_sync' => false]);
        [$student, $entry] = $this->studentInYear(1);
        $this->teachable($entry);
        $this->assertDatabaseCount('academic_course_registrations', 0);
        config(['student.automatic_pedagogical_sync' => true]);
        $url = route('dashboard.admin.student-academic.interventions.index', ['category' => 'registrations']);
        $this->actingAs($this->admin)->get($url)->assertInertia(fn (Assert $p) => $p->has('entries.data', 1));
        $sync = route('dashboard.admin.student-academic.interventions.synchronise', $entry->academic_year_id);
        $this->actingAs($student)->post($sync, ['enrollments' => [$entry->id], 'reason' => self::REASON])->assertForbidden();
        $this->actingAs($this->admin)->post($sync, ['enrollments' => [$entry->id], 'reason' => self::REASON])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('academic_course_registrations', 1);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->has('entries.data', 0)->has('missingOfferings', 0));
        AcademicOffering::query()->update(['is_published' => false]);
        $this->get($url)->assertInertia(fn (Assert $p) => $p->has('missingOfferings', 1));
    }

    private function teachable(AcademicEnrollment $entry, ?int $department = null, string $code = 'EC1'): array
    {
        $course = (new Courses)->forceFill(['level_id' => $entry->level_id, 'code' => $code, 'title' => 'Cours '.$code, 'credits' => 3, 'semester' => 1]);
        $course->save();
        $curricula = app(CurriculumService::class);
        $version = $entry->fresh()->curriculumVersion;
        if (! $version) {
            $special = (new Courses)->forceFill(['level_id' => $entry->level_id, 'code' => 'SPECIAL', 'title' => 'Cours spécial', 'credits' => 3, 'semester' => 1]);
            $items = [['source_course_id' => $course->id, 'credits' => '3.00', 'coefficient' => '1.000']];
            if ($code === 'COMMUN') {
                $special->save();
                $items[] = ['source_course_id' => $special->id, 'credits' => '3.00', 'coefficient' => '1.000'];
            }
            // One level is enough for the curriculum; it keeps its position in the program.
            DB::table('academic_program_levels')->where('level_id', '!=', $entry->level_id)->delete();
            $this->program->unsetRelation('levels');
            $version = $curricula->draft(['academic_program_id' => $this->program->id, 'academic_year_id' => $entry->academic_year_id, 'code' => 'V1', 'name' => 'Maquette', 'reason' => self::REASON], $this->admin);
            $version = $curricula->saveDraft($version->id, ['revision' => (int) $version->revision, 'reason' => self::REASON, 'units' => [[
                'level_id' => $entry->level_id, 'period_code' => 'S1', 'code' => 'UE1', 'name' => 'UE', 'credit_rule' => 'independent', 'expected_credits' => '6.00', 'items' => $items,
            ]]], $this->admin);
            $level = collect($curricula->levelWorkspace($version, $this->program))->firstWhere('id', $entry->level_id);
            $version = $curricula->approveLevel($version->id, $entry->level_id, $version->revision, $level['signature'], $this->admin);
            $version = $curricula->transition($version->id, 'validate', $version->revision, self::REASON, $this->admin);
            $version = $curricula->transition($version->id, 'publish', $version->revision, self::REASON, $this->admin);
            if ($entry->fresh()->curriculum_version_id === null) {
                $curricula->bind($version->id, $entry->id, $this->admin, self::REASON);
            }
        }
        $source = Courses::where('level_id', $entry->level_id)->where('code', $code)->orderBy('id')->firstOrFail();
        $item = $version->units()->with('items')->get()->flatMap->items->firstWhere('source_course_id', $source->id);
        $service = app(TeachingOfferingService::class);
        $offering = $service->create($this->admin, ['academic_year_id' => $entry->academic_year_id, 'curriculum_item_id' => $item->id, 'reason' => self::REASON]);
        DB::table('academic_offerings')->where('id', $offering->id)->update(['academic_department_id' => $department]);
        $offering = $offering->fresh();
        $teacher = Professor::create(['first_name' => 'Anne', 'last_name' => 'Enseignante', 'email' => Str::uuid().'@example.test', 'is_active' => true]);
        app(TeachingTeam::class)->change($offering, $this->admin, ['professor_id' => $teacher->id, 'role' => 'lead', 'action' => 'assign', 'reason' => self::REASON]);
        $service->transition($offering, $this->admin, 'publish', self::REASON);

        return [$item, $version, $teacher, $offering->fresh()];
    }

    private function group(AcademicEnrollment $entry, string $name): Classes
    {
        $promotion = AcademicPromotion::firstOrCreate(['academic_program_id' => $this->program->id, 'academic_year_id' => $entry->academic_year_id, 'level_id' => $entry->level_id], ['code' => 'PROMO', 'name' => 'Promotion', 'is_active' => true]);
        $intake = Intake::create(['name' => $name, 'start_date' => '2026-10-01', 'end_date' => '2027-09-30']);
        $group = Classes::create(['level_id' => $entry->level_id, 'faculty_id' => $entry->level->faculty_id, 'intake_id' => $intake->id, 'status' => 'OPEN']);
        $group->forceFill(['academic_promotion_id' => $promotion->id])->save();

        return $group;
    }
}
