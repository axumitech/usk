<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Courses;
use App\Models\Enrollment;
use App\Models\Level;
use App\Models\Professor;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Models\Student\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStudentContext;
use Tests\TestCase;

final class StudentPeersTest extends TestCase
{
    use CreatesStudentContext, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-11 10:00:00');
    }

    public function test_only_active_classmates_of_the_same_year_and_level_are_listed(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $classmate = $this->classmate($entry, 'Amani', 'Kabeya');
        $otherLevel = Level::create(['faculty_id' => $entry->level->faculty_id, 'title' => 'Autre niveau', 'code' => 'T9']);
        $this->classmate($entry, 'Autre', 'Classe', ['level_id' => $otherLevel->id]);
        $pastYear = AcademicYear::create(['title' => '2025-2026', 'start_date' => '2025-10-01', 'end_date' => '2026-09-30', 'status' => 'closed']);
        $this->classmate($entry, 'Ancienne', 'Annee', ['academic_year_id' => $pastYear->id]);
        $this->classmate($entry, 'Pas', 'Confirme', ['enrollment_status' => 'pending']);

        $this->actingAs($student)->get(route('dashboard.student.colleagues'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard/student/Colleagues')
                ->where('unavailable', null)
                ->has('colleagues', 1)
                ->where('colleagues.0.first_name', 'Amani')
                ->where('colleagues.0.last_name', 'Kabeya')
                ->where('colleagues.0.photo_url', null)
                ->where('colleagues.0.details', [])
                ->missing('colleagues.0.id')
                ->missing('colleagues.0.matricule'));

        $response = $this->get(route('dashboard.student.colleagues'));
        $this->assertStringNotContainsString((string) $classmate->id.'"', (string) json_encode($response->viewData('page')['props']['colleagues']));
    }

    public function test_unshared_fields_never_leave_the_server(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $classmate = $this->classmate($entry, 'Grace', 'Mbuyi');
        $classmate->profile->forceFill([
            'personal_details' => ['phone' => '+243 812 345 678', 'home_address' => '12 avenue secrète', 'birth_date' => '2004-03-21', 'emergency_phone' => '+243 999'],
            'shared_fields' => ['phone', 'birthday', 'emergency_phone'],
        ])->save();

        $response = $this->actingAs($student)->get(route('dashboard.student.colleagues'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('colleagues.0.details', 2)
                ->where('colleagues.0.details.0.field', 'phone')
                ->where('colleagues.0.details.0.value', '+243 812 345 678')
                ->where('colleagues.0.details.1.field', 'birthday')
                ->where('colleagues.0.details.1.value', '21 mars'));
        $payload = json_encode($response->viewData('page')['props']);
        $this->assertStringNotContainsString('avenue secrète', $payload);
        $this->assertStringNotContainsString('+243 999', $payload);
        $this->assertStringNotContainsString('2004', $payload);
        $this->assertStringNotContainsString($classmate->profile->user->email, $payload);
    }

    public function test_photos_are_served_only_when_shared_and_through_an_authorized_route(): void
    {
        Storage::fake('local');
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $classmate = $this->classmate($entry, 'Esther', 'Nsimba');
        $path = UploadedFile::fake()->image('portrait.png', 20, 20)->store('student-profiles/'.$classmate->student_profile_id, 'local');
        $classmate->profile->forceFill(['photo_path' => $path, 'photo_mime' => 'image/png'])->save();

        $page = $this->actingAs($student)->get(route('dashboard.student.colleagues'))->viewData('page');
        $this->assertNull($page['props']['colleagues'][0]['photo_url']);
        $key = $page['props']['colleagues'][0]['key'];
        $this->get(route('dashboard.student.colleagues.photo', ['key' => $key]))->assertNotFound();

        $classmate->profile->forceFill(['shared_fields' => ['photo']])->save();
        $url = $this->get(route('dashboard.student.colleagues'))->viewData('page')['props']['colleagues'][0]['photo_url'];
        $this->assertStringStartsWith('/app/dashboard/student/colleagues/'.$key.'/photo', $url);
        $this->assertStringContainsString('no-store', (string) $this->get($url)->assertOk()->headers->get('Cache-Control'));

        // Un étudiant d'une autre classe ne peut pas réutiliser la clé.
        $this->actingAs($this->outsider($entry))->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_non_students_and_past_year_enrollments_cannot_see_colleagues(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard.student.colleagues'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('dashboard.student.teachers'))->assertForbidden();
        $this->actingAs(User::factory()->create())->put(route('dashboard.student.sharing.update'), ['fields' => []])->assertForbidden();

        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $this->classmate($entry, 'Visible', 'Seulement', []);
        $entry->academicYear->update(['start_date' => '2025-10-01', 'end_date' => '2026-09-30', 'status' => 'closed']);

        $this->actingAs($student)->get(route('dashboard.student.colleagues'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('colleagues', 0)->whereType('unavailable', 'string'));
    }

    public function test_student_chooses_what_to_share_and_name_is_always_shared(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();

        $this->actingAs($student)->get(route('dashboard.student.index', ['section' => 'profile', 'view' => 'settings']))
            ->assertInertia(fn (Assert $page) => $page->where('sharing.selected', [])->has('sharing.fields', 9));

        $this->put(route('dashboard.student.sharing.update'), ['fields' => ['email', 'first_name']])->assertSessionHasErrors('fields.1');
        $this->put(route('dashboard.student.sharing.update'), ['fields' => ['phone', 'photo']])->assertStatus(303);
        $this->assertSame(['photo', 'phone'], $entry->profile->fresh()->shared_fields);

        $classmate = $this->classmate($entry, 'Lecteur', 'Collègue');
        $this->actingAs($classmate->profile->user)->get(route('dashboard.student.colleagues'))
            ->assertInertia(fn (Assert $page) => $page->where('colleagues.0.first_name', $student->first_name)->has('colleagues.0.details', 0));

        $this->actingAs($student)->put(route('dashboard.student.sharing.update'), ['fields' => []])->assertStatus(303);
        $this->assertSame([], $entry->profile->fresh()->shared_fields);
    }

    public function test_teachers_of_the_student_courses_are_listed_with_professional_information_only(): void
    {
        Storage::fake('local');
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $lead = $this->professor('Paul', 'Lumbu', ['speciality' => 'Algèbre', 'biography' => 'Docteur en mathématiques.', 'phone' => '+243 811 000 000', 'birth_date' => '1970-01-02']);
        $assistant = $this->professor('Rose', 'Kiala');
        $foreign = $this->professor('Hors', 'Cours');
        $this->offering($entry, 'Algèbre linéaire', $lead, $assistant);
        $otherLevel = Level::create(['faculty_id' => $entry->level->faculty_id, 'title' => 'Autre niveau', 'code' => 'T9']);
        $this->offering($entry, 'Autre cours', $foreign, null, ['level_id' => $otherLevel->id]);
        $portrait = UploadedFile::fake()->image('p.png', 20, 20)->store('professor-portraits/'.$lead->id, 'local');
        $lead->forceFill(['photo' => $portrait])->save();

        $response = $this->actingAs($student)->get(route('dashboard.student.teachers'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard/student/Teachers')
                ->has('teachers', 2)
                ->where('teachers.0.last_name', 'Kiala')
                ->where('teachers.0.courses.0.role', 'Assistant')
                ->where('teachers.1.last_name', 'Lumbu')
                ->where('teachers.1.speciality', 'Algèbre')
                ->where('teachers.1.courses.0.title', 'Algèbre linéaire')
                ->where('teachers.1.courses.0.role', 'Titulaire')
                ->missing('teachers.1.email')
                ->missing('teachers.1.phone')
                ->missing('teachers.1.id'));
        $props = $response->viewData('page')['props'];
        $payload = json_encode($props['teachers']);
        $this->assertStringNotContainsString('+243 811', $payload);
        $this->assertStringNotContainsString($lead->email, $payload);
        $this->assertStringNotContainsString('Hors', $payload);

        $this->get($props['teachers'][1]['photo_url'])->assertOk();
        $this->actingAs($this->outsider($entry))->get($props['teachers'][1]['photo_url'])->assertNotFound();
    }

    private function classmate(AcademicEnrollment $entry, string $first, string $last, array $overrides = []): AcademicEnrollment
    {
        $user = User::factory()->create(['first_name' => $first, 'last_name' => $last]);
        $user->assignRole(Role::findOrCreate('student', 'web'));
        $application = Enrollment::create(['student_id' => $user->id, 'level_id' => $entry->level_id, 'academic_year_id' => $entry->academic_year_id, 'status' => 'validated']);
        $profile = StudentProfile::create(['user_id' => $user->id, 'student_status' => 'active', 'matricule' => 'MAT-'.Str::random(6)]);

        return AcademicEnrollment::create($overrides + [
            'student_profile_id' => $profile->id, 'application_id' => $application->id, 'level_id' => $entry->level_id,
            'academic_year_id' => $entry->academic_year_id, 'enrollment_status' => 'confirmed', 'currency' => 'USD',
        ]);
    }

    private function outsider(AcademicEnrollment $entry): User
    {
        $level = Level::create(['faculty_id' => $entry->level->faculty_id, 'title' => 'Niveau voisin', 'code' => 'T8']);

        return $this->classmate($entry, 'Autre', 'Promotion', ['level_id' => $level->id])->profile->user;
    }

    private function professor(string $first, string $last, array $fields = []): Professor
    {
        return Professor::create($fields + ['first_name' => $first, 'last_name' => $last, 'email' => Str::uuid().'@example.test', 'is_active' => true]);
    }

    private function offering(AcademicEnrollment $entry, string $title, Professor $lead, ?Professor $assistant, array $fields = []): AcademicOffering
    {
        $course = (new Courses)->forceFill(['level_id' => $fields['level_id'] ?? $entry->level_id, 'title' => $title, 'code' => Str::random(10), 'semester' => 1]);
        $course->save();

        return AcademicOffering::create($fields + ['academic_year_id' => $entry->academic_year_id, 'level_id' => $entry->level_id,
            'course_id' => $course->id, 'is_published' => true, 'professor_id' => $lead->id, 'assistant_professor_id' => $assistant?->id]);
    }
}
