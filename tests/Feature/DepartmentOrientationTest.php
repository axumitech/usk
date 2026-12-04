<?php

namespace Tests\Feature;

use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\University;
use App\Models\AcademicYear;
use App\Models\Courses;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\Student\AcademicOffering;
use App\Models\Student\AcademicSemester;
use App\Models\User;
use App\Modules\Student\Application\Services\StudentAdmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStudentContext;
use Tests\TestCase;

class DepartmentOrientationTest extends TestCase
{
    use CreatesStudentContext, RefreshDatabase;

    public function test_student_department_choice_can_start_in_the_third_year_after_a_common_core(): void
    {
        $student = $this->studentContext();
        $first = $student->studentProfile->enrollments()->firstOrFail();
        $first->level->update(['code' => 'L1', 'title' => 'Licence 1']);
        $institution = University::create(['context_key' => 'current', 'code' => 'UNI', 'name' => 'Université']);
        $first->level->faculty->forceFill(['university_id' => $institution->id])->save();
        $department = AcademicDepartment::create([
            'faculty_id' => $first->level->faculty_id, 'code' => 'CHIR', 'name' => 'Chirurgie', 'is_active' => true,
        ]);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);
        $directory = route('dashboard.admin.faculties.index', ['faculty' => $first->level->faculty_id]);

        foreach ([1, 2, 3] as $year) {
            $entry = $first;
            $level = $first->level;
            if ($year > 1) {
                $level = Level::create(['faculty_id' => $first->level->faculty_id, 'code' => 'L'.$year, 'title' => 'Licence '.$year]);
                $application = Enrollment::create([
                    'student_id' => $student->id, 'level_id' => $level->id, 'academic_year_id' => $first->academic_year_id, 'status' => 'validated',
                ]);
                $entry = $first->replicate()->fill(['application_id' => $application->id, 'level_id' => $level->id]);
                $entry->save();
            }
            $level->departmentOptions()->attach($department->id);
            $config = route('dashboard.admin.academic-structure.department-options.update', $entry->level_id);
            if ($year === 3) {
                $this->put($config, ['student_department_choice_enabled' => false, 'department_ids' => []])
                    ->assertRedirect($directory)->assertSessionHasNoErrors();
            }
            $this->put($config, [
                'student_department_choice_enabled' => $year === 3,
                'department_ids' => $year === 3 ? [$department->id] : [],
            ])->assertRedirect($directory)->assertSessionHasNoErrors();
            $this->assertTrue($level->departmentOptions()->whereKey($department->id)->exists());

            $portal = '/app/dashboard/student/overview?academic='.$entry->id;
            $choose = '/app/dashboard/student/department?academic='.$entry->id;
            $this->actingAs($student)->get($portal)->assertOk()->assertInertia(fn (Assert $p) => $p
                ->has('department_options', $year === 3 ? 1 : 0));
            $response = $this->post($choose, ['academic_department_id' => $department->id]);
            if ($year === 3) {
                $response->assertRedirect($portal);
                $this->assertEquals($department->id, $entry->fresh()->academic_department_id);
            } else {
                $response->assertForbidden();
                $this->assertNull($entry->fresh()->academic_department_id);
            }
            $this->actingAs($admin);
        }

        $this->get($directory)->assertInertia(fn (Assert $p) => $p
            ->where('faculties.0.levels.0.student_department_choice_enabled', false)
            ->where('faculties.0.levels.1.student_department_choice_enabled', false)
            ->where('faculties.0.levels.2.student_department_choice_enabled', true));
    }

    public function test_clearing_all_unused_choices_redirects_to_the_selected_faculty(): void
    {
        $student = $this->studentContext();
        $level = $student->studentProfile->enrollments()->firstOrFail()->level;
        $institution = University::create(['context_key' => 'current', 'code' => 'UNI', 'name' => 'Université']);
        $level->faculty->forceFill(['university_id' => $institution->id])->save();
        $department = AcademicDepartment::create([
            'faculty_id' => $level->faculty_id, 'code' => 'CHIR', 'name' => 'Chirurgie', 'is_active' => true,
        ]);
        $level->departmentOptions()->attach($department->id);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $config = route('dashboard.admin.academic-structure.department-options.update', $level->id);
        $directory = route('dashboard.admin.faculties.index', ['faculty' => $level->faculty_id]);
        $headers = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

        $this->actingAs($admin)->withSession(['_previous' => ['url' => route('dashboard.index')]])
            ->putJson($config, [], $headers)->assertRedirect($directory)
            ->assertSessionHasErrors('department_ids')->assertSessionMissing('success');
        $this->assertTrue($level->departmentOptions()->whereKey($department->id)->exists());
        $this->get($directory)->assertInertia(fn (Assert $p) => $p
            ->component('dashboard/faculties/Index')->where('selectedFacultyId', $level->faculty_id)
            ->has('errors.department_ids'));

        $this->putJson($config, ['department_ids' => []], $headers)->assertRedirect($directory)
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Choix de département enregistrés.');
        $this->assertFalse($level->departmentOptions()->exists());
        $this->get($directory)->assertInertia(fn (Assert $p) => $p
            ->where('selectedFacultyId', $level->faculty_id)->has('faculties.0.levels.0.department_options', 0));
    }

    public function test_configured_choices_separate_courses_rooms_and_attendance_while_preserving_common_teaching(): void
    {
        // Department membership is historised: the choice precedes the specialised sessions.
        $this->travelTo('2026-10-15 09:00:00');
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->firstOrFail();
        $level = $entry->level;
        $institution = University::create(['context_key' => 'current', 'code' => 'UNI', 'name' => 'Université']);
        $level->faculty->forceFill(['university_id' => $institution->id])->save();
        $chirurgie = AcademicDepartment::create(['faculty_id' => $level->faculty_id, 'code' => 'CHIR', 'name' => 'Chirurgie', 'is_active' => true]);
        $pediatrie = AcademicDepartment::create(['faculty_id' => $level->faculty_id, 'code' => 'PED', 'name' => 'Pédiatrie', 'is_active' => true]);
        $unavailable = AcademicDepartment::create(['faculty_id' => $level->faculty_id, 'code' => 'INACT', 'name' => 'Inactif', 'is_active' => false]);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $config = route('dashboard.admin.academic-structure.department-options.update', $level->id);
        $portal = '/app/dashboard/student/overview?academic='.$entry->id;
        $choose = '/app/dashboard/student/department?academic='.$entry->id;
        $this->actingAs($student)->get($portal)->assertInertia(fn (Assert $p) => $p->has('department_options', 0));
        $this->put($config, ['department_ids' => [$chirurgie->id]])->assertForbidden();
        $this->actingAs($admin)->put($config, ['department_ids' => [$unavailable->id]])->assertSessionHasErrors('department_ids');
        $this->put($config, ['student_department_choice_enabled' => true, 'department_ids' => [$chirurgie->id, $pediatrie->id]])->assertRedirect();
        $this->get('/app/dashboard/admin/faculties')->assertInertia(fn (Assert $p) => $p->has('faculties.0.levels.0.department_options', 2));

        $offerings = collect([
            ['Anatomie', null], ['Techniques chirurgicales', $chirurgie->id], ['Pédiatrie clinique', $pediatrie->id],
        ])->map(function ($definition) use ($entry) {
            [$title, $department] = $definition;
            $course = Courses::forceCreate(['level_id' => $entry->level_id, 'title' => $title, 'credits' => 3, 'semester' => 1]);
            $this->post('/app/dashboard/admin/student-academic/offerings', [
                'course_id' => $course->id, 'academic_year_id' => $entry->academic_year_id,
                'academic_department_id' => $department, 'is_published' => true,
            ])->assertSessionHasNoErrors();

            return AcademicOffering::where('course_id', $course->id)->firstOrFail();
        });
        [$common, $surgery, $pediatrics] = $offerings->all();
        AcademicSemester::create(['academic_year_id' => $entry->academic_year_id, 'number' => 1, 'start_date' => '2026-10-01', 'end_date' => '2027-03-31']);
        $slot = fn ($offering, $room) => ['academic_offering_id' => $offering->id, 'starts_at' => '2026-11-02T08:00', 'ends_at' => '2026-11-02T10:00', 'room' => $room, 'is_published' => true, 'repeat_count' => 1];
        $this->post('/app/dashboard/admin/schedule', $slot($surgery, 'Salle chirurgie'))->assertSessionHasNoErrors();
        $this->post('/app/dashboard/admin/schedule', $slot($pediatrics, 'Salle chirurgie'))->assertSessionHasErrors('starts_at');
        $this->post('/app/dashboard/admin/schedule', $slot($pediatrics, 'Salle pédiatrie'))->assertSessionHasNoErrors();
        $this->post('/app/dashboard/admin/schedule', $slot($common, 'Amphithéâtre'))->assertSessionHasErrors('starts_at');

        $this->actingAs($student)->get($portal)->assertInertia(fn (Assert $p) => $p->has('department_options', 2)->has('courses', 1)->where('courses.0.course_id', $common->course_id));
        $this->post($choose, ['academic_department_id' => $unavailable->id])->assertSessionHasErrors('academic_department_id');
        $this->post($choose, ['academic_department_id' => $chirurgie->id])->assertRedirect($portal);
        $this->post($choose, ['academic_department_id' => $pediatrie->id])->assertSessionHasErrors('academic_department_id');
        $this->get($portal)->assertInertia(fn (Assert $p) => $p->where('department.name', 'Chirurgie')->has('department_options', 0)->has('courses', 2));
        $this->get('/app/dashboard/student/courses/'.$pediatrics->course_id.'?academic='.$entry->id)->assertNotFound();
        $this->get('/app/dashboard/student/schedule?academic='.$entry->id.'&week=2026-11-02')
            ->assertInertia(fn (Assert $p) => $p->has('sessions', 1)->where('sessions.0.room', 'Salle chirurgie'));

        $directory = '/app/dashboard/admin/student-academic?'.http_build_query([
            'tab' => 'students', 'view' => 'grid', 'faculty' => $level->faculty_id,
            'department' => $chirurgie->id, 'level' => $level->id,
        ]);
        $this->actingAs($admin)->get($directory)
            ->assertInertia(fn (Assert $p) => $p->where('filters.view', 'grid')->has('students.data', 1)
                ->where('students.data.0.id', $entry->id)->where('students.data.0.department', 'Chirurgie'));
        $this->get('/app/dashboard/admin/schedule/'.$pediatrics->sessions()->firstOrFail()->id.'/attendance')
            ->assertInertia(fn (Assert $p) => $p->has('students', 0));
        $this->get('/app/dashboard/admin/schedule/'.$surgery->sessions()->firstOrFail()->id.'/attendance')
            ->assertInertia(fn (Assert $p) => $p->has('students', 1)->where('students.0.id', $entry->id));
        $this->put($config, ['department_ids' => [$pediatrie->id]])->assertSessionHasErrors('department_ids');
        $directory = route('dashboard.admin.faculties.index', ['faculty' => $level->faculty_id]);
        $this->withSession(['_previous' => ['url' => route('dashboard.index')]])
            ->putJson($config, ['department_ids' => []], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'])
            ->assertRedirect($directory)->assertSessionMissing('success')->assertSessionHasErrors([
                'department_ids' => 'Un département utilisé par des inscriptions ou des enseignements doit rester associé à ce niveau.',
            ]);
        $this->assertCount(2, $level->departmentOptions()->get());
        $this->put($config, ['student_department_choice_enabled' => false, 'department_ids' => []])
            ->assertRedirect($directory)->assertSessionHasNoErrors();
        $this->assertEquals($chirurgie->id, $entry->fresh()->academic_department_id);
        $this->assertEquals($chirurgie->id, $surgery->fresh()->academic_department_id);
        $this->assertCount(2, $level->departmentOptions()->get());
        $this->actingAs($student)->get($portal)->assertInertia(fn (Assert $p) => $p
            ->where('department.name', 'Chirurgie')->has('department_options', 0)->has('courses', 2));

        $nextLevel = Level::create(['faculty_id' => $level->faculty_id, 'code' => 'L4', 'title' => 'Niveau suivant']);
        $this->actingAs($admin)->put(route('dashboard.admin.academic-structure.department-options.update', $nextLevel->id), [
            'department_ids' => [$chirurgie->id, $pediatrie->id],
        ])->assertSessionHasNoErrors();
        $year = AcademicYear::create(['title' => '2027-2028', 'start_date' => '2027-10-01', 'end_date' => '2028-09-30', 'status' => 'open']);
        $next = Enrollment::create(['student_id' => $student->id, 'level_id' => $nextLevel->id, 'academic_year_id' => $year->id, 'status' => 'validated', 'meta' => ['required_documents' => []]]);
        $this->assertEquals($chirurgie->id, app(StudentAdmissionService::class)->activate($next, $admin->id, false)->academic_department_id);
    }
}
