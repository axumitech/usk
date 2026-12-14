<?php

namespace Tests\Feature;

use App\Models\AcademicStructure\AcademicCycle;
use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicStructure\AcademicPromotion;
use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\AcademicYear;
use App\Models\Classes;
use App\Models\Courses;
use App\Models\Enrollment;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\Professor;
use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicLifecycleCase;
use App\Models\Student\AcademicOffering;
use App\Models\Student\AcademicOfficialResult;
use App\Models\Student\AcademicProgression;
use App\Models\Student\AcademicResultRule;
use App\Models\Student\AcademicSubmission;
use App\Models\Student\AssessmentRecord;
use App\Models\Student\CourseRegistration;
use App\Models\Student\FinanceTariff;
use App\Models\Student\StudentPaymentProof;
use App\Models\User;
use App\Modules\AcademicStructure\Application\Services\CurriculumService;
use App\Notifications\ProfessorInvitationNotice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Recette complète par requêtes HTTP, sur une base sans donnée de démonstration.
 * Tous les acteurs sont créés par les écrans ou commandes de l'application ; aucun rôle ni droit n'est posé directement.
 */
final class Ordre01FullJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const REASON = 'Décision documentée pendant la recette.';

    private const PASSWORD = 'Recette-USK-2026';

    private const ADMIN = '/app/dashboard/admin';

    /** @var array<string, User> */
    private array $staff = [];

    private User $admin;

    private Faculty $faculty;

    private AcademicProgram $program;

    /** @var list<Level> */
    private array $levels = [];

    private AcademicDepartment $department;

    private User $teacher;

    public function test_a_candidate_becomes_a_graduate_through_the_application_only(): void
    {
        Storage::fake('local');
        Storage::fake('temp');
        $this->at('2026-09-01 09:00');
        $this->institution();
        $year = $this->year('2026-2027', '2026-10-01', '2027-09-30');
        $first = $this->pedagogy($year, '2026-2027');
        $this->tariff($year, 0);

        $this->at('2026-10-05 09:00');
        [$student, $application] = $this->apply($year);
        $entry = $this->admit($student, $application);
        $this->pay($student, $entry);
        $this->assertSame('confirmed', $entry->fresh()->enrollment_status);

        // Orientation : fermée en première année par la règle du programme.
        $this->actingAs($student)->post('/app/dashboard/student/department?academic='.$entry->id, ['academic_department_id' => $this->department->id])->assertForbidden();
        $this->pedagogicalChecks($student, $entry, $first);

        $result = $this->teachAndDeliberate($student, $entry, $first, '2026-11', 'next', null);
        $next = $this->year('2027-2028', '2027-10-01', '2028-09-30', open: false);
        $target = $this->renew($student, $entry, $result, $next);

        $this->at('2027-10-10 09:00');
        $this->pay($student, $target);
        $this->assertSame('confirmed', $target->fresh()->enrollment_status);
        $this->orientation($student, $target);
        $second = AcademicOffering::where('academic_year_id', $next->id)->sole();
        $this->pedagogicalChecks($student, $target, $second);
        $final = $this->teachAndDeliberate($student, $target, $second, '2027-11', 'none', 600);
        $this->graduate($student, $target, $final);
    }

    private function at(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse($date, 'Africa/Kinshasa'));
    }

    private function ok($response)
    {
        $response->assertSessionHasNoErrors();
        $this->assertContains($response->getStatusCode(), [200, 201, 302, 303], (string) ($response->exception?->getMessage() ?? 'Réponse inattendue.'));

        return $response;
    }

    /** Activation par le lien personnel, comme le ferait le titulaire. */
    private function activate(string $email): User
    {
        $user = User::findByEmail($email);
        Auth::logout();
        $this->flushSession();
        $this->ok($this->post(route('password.update'), ['token' => Password::createToken($user), 'email' => $email,
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]));
        $this->ok($this->post('/app/login', ['email' => $email, 'password' => self::PASSWORD]));
        $this->assertTrue($user->fresh()->is(Auth::user()));
        Auth::logout();
        $this->flushSession();

        return $user->fresh();
    }

    private function reference(string $kind, array $data, ?int $id = null)
    {
        return $this->ok($this->post(route('dashboard.admin.academic-structure.references', array_filter(['kind' => $kind, 'id' => $id])),
            $data + ['revision' => 0, 'reason' => self::REASON, 'is_active' => true]));
    }

    private function institution(): void
    {
        Notification::fake();
        Artisan::call('usk:install', ['--email' => 'admin@universite.cd', '--last-name' => 'Mbuyi', '--first-name' => 'Aline',
            '--platform-email' => 'plateforme@universite.cd', '--platform-last-name' => 'Nsimba', '--platform-first-name' => 'Paul']);
        $this->admin = $this->activate('admin@universite.cd');
        $platform = $this->activate('plateforme@universite.cd');
        $this->ok($this->actingAs($platform)->put(route('dashboard.platform.institution'), ['code' => 'USK', 'name' => 'Université Simon Kimbangu', 'revision' => 0, 'reason' => self::REASON]));
        $this->get(route('dashboard.admin.accounts.index'))->assertForbidden();

        $this->actingAs($this->admin);
        $this->ok($this->post(route('dashboard.admin.faculties.store'), ['name' => 'Sciences', 'code' => 'SC', 'duration_years' => 2, 'is_active' => true]));
        $this->faculty = Faculty::sole();
        $this->reference('faculty-context', [], $this->faculty->id);
        $this->reference('department', ['code' => 'INFO', 'name' => 'Informatique', 'faculty_id' => $this->faculty->id]);
        $this->department = AcademicDepartment::sole();
        foreach (['A1' => 'Première année', 'A2' => 'Deuxième année'] as $code => $title) {
            $this->ok($this->post(route('dashboard.admin.levels.store'), ['faculty_id' => $this->faculty->id, 'title' => $title, 'code' => $code, 'is_active' => true]));
        }
        $this->levels = Level::orderBy('id')->get()->all();
        foreach ($this->levels as $level) {
            $this->ok($this->post(route('dashboard.admin.levels.details.store'), ['level_id' => $level->id, 'credit_required' => 30, 'has_certificate' => false, 'duration_years' => 1]));
        }
        $this->reference('cycle', ['code' => 'CYC', 'name' => 'Cycle court', 'normal_duration' => 2, 'progression_mode' => 'annual',
            'weighting_mode' => 'credits', 'periods' => [['code' => 'S1', 'name' => 'Semestre 1']]]);
        $this->reference('program', ['code' => 'PROG', 'name' => 'Sciences appliquées', 'degree' => 'Diplômé en sciences appliquées', 'faculty_id' => $this->faculty->id,
            'academic_cycle_id' => AcademicCycle::sole()->id, 'department_choice_year' => 2, 'level_ids' => collect($this->levels)->pluck('id')->all()]);
        $this->program = AcademicProgram::sole();
        $this->ok($this->put(route('dashboard.admin.academic-structure.department-options.update', $this->levels[1]), ['follow_rule' => true, 'department_ids' => [$this->department->id]]));

        foreach (['admissions' => 'admissions-officer', 'finance' => 'finance-officer', 'dean' => 'dean', 'vicedean' => 'vice-dean', 'scolarite' => 'academic-secretary', 'registrar' => 'registrar'] as $key => $role) {
            $this->ok($this->post(route('dashboard.admin.accounts.store'), ['last_name' => Str::ucfirst($key), 'first_name' => 'Agent', 'email' => $key.'@universite.cd', 'roles' => [$role],
                'faculties' => $role === 'academic-secretary' ? [] : [$this->faculty->id],
                'permissions' => $role === 'dean' ? ['approve academic graduation', 'approve academic diplomas'] : [], 'reason' => self::REASON]));
        }
        // Aucun écran ne permet de s'attribuer le rôle d'administrateur.
        $this->post(route('dashboard.admin.accounts.store'), ['last_name' => 'X', 'first_name' => 'Y', 'email' => 'x@universite.cd', 'roles' => ['admin'], 'reason' => self::REASON])->assertSessionHasErrors('roles.0');
        foreach (['admissions', 'finance', 'dean', 'vicedean', 'scolarite', 'registrar'] as $key) {
            $this->staff[$key] = $this->activate($key.'@universite.cd');
        }
        $this->actingAs($this->staff['finance'])->get(route('dashboard.admin.accounts.index'))->assertForbidden();
        $this->teacher();
    }

    private function teacher(): void
    {
        $this->actingAs($this->admin);
        $this->ok($this->post(route('dashboard.admin.professors.store'), ['first_name' => 'Odile', 'last_name' => 'Kasa', 'email' => 'prof@universite.cd', 'is_active' => true, 'send_invitation' => true, 'faculty_ids' => [$this->faculty->id]]));
        $url = null;
        Notification::assertSentOnDemand(ProfessorInvitationNotice::class, function (ProfessorInvitationNotice $notice, array $channels, object $notifiable) use (&$url) {
            $url = $notice->toMail($notifiable)->viewData['actionUrl'];

            return $notifiable->routes['mail'] === 'prof@universite.cd';
        });
        $this->assertSame(1, preg_match('~^https?://\S+/app/invitation-enseignant/\d+/[A-Za-z0-9]{64}$~', (string) $url));
        Auth::logout();
        $this->ok($this->post($url, ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]));
        $this->teacher = User::findByEmail('prof@universite.cd');
        $this->ok($this->actingAs($this->teacher)->post(route('dashboard.teaching.profile.photo'), ['photo' => UploadedFile::fake()->image('portrait.png')]));
    }

    private function year(string $title, string $start, string $end, bool $open = true): AcademicYear
    {
        $this->actingAs($this->admin);
        $this->ok($this->post(route('dashboard.admin.academic-years.store'), ['title' => $title, 'start_date' => $start, 'end_date' => $end]));
        $year = AcademicYear::where('title', $title)->sole();
        if ($open) {
            $this->ok($this->patch(route('dashboard.admin.academic-years.open', $year)));
        }
        $this->reference('year-context', [], $year->id);

        return $year->fresh();
    }

    /** Catalogue, maquette publiée, promotion, groupe et enseignement publié pour chaque niveau de l'année. */
    private function pedagogy(AcademicYear $year, string $code): AcademicOffering
    {
        $position = $code === '2026-2027' ? 0 : 1;
        $level = $this->levels[$position];
        $units = [];
        $this->actingAs($this->admin);
        foreach ($this->levels as $index => $item) {
            $course = Courses::where('level_id', $item->id)->first();
            if (! $course) {
                $this->ok($this->post(route('dashboard.admin.course-catalog.store'), ['faculty_id' => $this->faculty->id, 'level_id' => $item->id, 'title' => 'Méthodes '.($index + 1),
                    'code' => 'EC'.($index + 1), 'credits' => 3, 'semester' => 1]));
                $course = Courses::where('level_id', $item->id)->sole();
            }
            $units[] = ['level_id' => $item->id, 'period_code' => 'S1', 'code' => 'UE'.($index + 1), 'name' => 'Unité '.($index + 1), 'credit_rule' => 'independent', 'expected_credits' => '3.00',
                'items' => [['source_course_id' => $course->id, 'name' => $course->title, 'credits' => '3.00', 'coefficient' => '1.000']]];
        }
        $base = 'dashboard.admin.academic-structure.versions.';
        $this->ok($this->post(route($base.'store'), ['academic_program_id' => $this->program->id, 'academic_year_id' => $year->id, 'code' => $code, 'name' => 'Maquette '.$code, 'reason' => self::REASON]));
        $version = CurriculumVersion::where('code', $code)->sole();
        $this->ok($this->put(route($base.'update', $version), ['revision' => (int) $version->revision, 'reason' => self::REASON, 'units' => $units]));
        foreach ($this->levels as $item) {
            $version = $version->fresh();
            $signature = collect(app(CurriculumService::class)->levelWorkspace($version, $this->program->fresh()))->firstWhere('id', $item->id)['signature'];
            $this->ok($this->post(route($base.'levels.approve', [$version, $item]), ['revision' => (int) $version->revision, 'signature' => $signature]));
        }
        foreach (['validate', 'publish'] as $action) {
            $this->ok($this->post(route($base.'transition', $version), ['action' => $action, 'revision' => (int) $version->fresh()->revision, 'reason' => self::REASON]));
        }
        // La publication de la maquette crée les promotions de l'année.
        $promotion = AcademicPromotion::where('academic_year_id', $year->id)->where('level_id', $level->id)->sole();
        $this->ok($this->post(route('dashboard.admin.academic-structure.groups.store', $promotion), ['name' => 'Groupe unique', 'capacity' => 2]));
        foreach (['assignments_submit', 'evaluations_participate'] as $feature) {
            $this->ok($this->post(route('dashboard.admin.student-academic.rules'), ['fee_kind' => 'tuition', 'feature' => $feature, 'academic_year_id' => $year->id, 'level_id' => $level->id, 'mode' => 'open',
                'regulation_reference' => 'Règlement de recette', 'regulation_confirmed' => true, 'reason' => self::REASON]));
        }

        $item = $version->units()->where('level_id', $level->id)->sole()->items()->sole();
        $this->actingAs($this->staff['vicedean']);
        $this->ok($this->post(route('dashboard.admin.teaching.store'), ['curriculum_item_id' => $item->id, 'academic_year_id' => $year->id, 'reason' => self::REASON]));
        $offering = AcademicOffering::where('academic_year_id', $year->id)->sole();
        $this->post(route('dashboard.admin.teaching.status', $offering), ['action' => 'publish', 'reason' => self::REASON])->assertSessionHasErrors();
        $this->ok($this->post(route('dashboard.admin.teaching.team', $offering), ['professor_id' => Professor::sole()->id, 'role' => 'lead', 'action' => 'assign', 'reason' => self::REASON]));
        $this->ok($this->post(route('dashboard.admin.teaching.status', $offering), ['action' => 'publish', 'reason' => self::REASON]));

        return $offering->fresh();
    }

    private function tariff(AcademicYear $year, int $position): void
    {
        $first = 2026 + $position;
        $data = ['academic_year_id' => $year->id, 'level_id' => $this->levels[$position]->id, 'category' => 'national', 'kind' => 'tuition', 'title' => 'Frais académiques',
            'currency' => 'USD', 'valid_from' => $first.'-10-01', 'valid_until' => ($first + 1).'-09-30', 'reason' => self::REASON,
            'schedule' => [['amount' => '100.00', 'due_at' => $first.'-12-01'], ['amount' => '80.00', 'due_at' => ($first + 1).'-02-15']]];
        $this->actingAs($this->staff['admissions'])->post(route('dashboard.admin.finance.tariffs'), $data)->assertForbidden();
        $this->actingAs($this->staff['finance']);
        $this->ok($this->post(route('dashboard.admin.finance.tariffs'), $data));
        $this->ok($this->post(route('dashboard.admin.finance.tariffs.activate', FinanceTariff::latest('id')->first()), ['reason' => self::REASON]));
    }

    private function apply(AcademicYear $year): array
    {
        $this->actingAs($this->admin);
        $this->ok($this->post(route('dashboard.admin.levels.admission-conditions.store'), ['faculty_id' => $this->faculty->id, 'level_id' => $this->levels[0]->id, 'title' => 'Diplôme',
            'section' => 'academic_info', 'is_required' => true, 'is_active' => true]));
        Auth::logout();
        $this->flushSession();
        $register = ['first_name' => 'Joël', 'last_name' => 'Mbemba', 'gender' => 'male', 'nationality_code' => 'CD', 'email' => 'joel@example.com',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->post('/app/register', ['password' => '1234', 'password_confirmation' => '1234'] + $register)->assertSessionHasErrors('password');
        $this->ok($this->post('/app/register', $register));
        $student = User::findByEmail('joel@example.com');
        if (! $student->hasVerifiedEmail()) {
            $this->ok($this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $student->id, 'hash' => sha1($student->email)])));
        }
        $this->actingAs($student = $student->fresh());
        $base = '/app/dashboard/enrollments';
        $snapshot = ['faculty_id' => $this->faculty->id, 'level_id' => $this->levels[0]->id, 'year_id' => $year->id, 'academic_program_id' => $this->program->id,
            'name' => 'Joël Mbemba', 'email' => $student->email, 'isConfirmed' => true, 'documents' => []];
        $uuid = $this->postJson($base.'/save-progress', ['last_step' => 4, 'form_snapshot' => $snapshot])->assertOk()->json('draft.uuid');
        // Négatif : une pièce obligatoire manque.
        $this->postJson($base.'/'.$uuid.'/submit')->assertUnprocessable();
        $piece = $this->postJson($base.'/documents/upload', ['key' => 'diplome', 'file' => UploadedFile::fake()->create('diplome.pdf', 10, 'application/pdf')])->assertOk()->json('temp');
        $snapshot['documents'] = ['diplome' => ['filename' => $piece['filename'], 'mime' => $piece['mime'], 'temp' => $piece]];
        $this->postJson($base.'/save-progress', ['uuid' => $uuid, 'last_step' => 4, 'form_snapshot' => $snapshot])->assertOk();
        $this->postJson($base.'/'.$uuid.'/submit')->assertOk();

        return [$student, Enrollment::where('uuid', $uuid)->sole()];
    }

    private function admit(User $student, Enrollment $application): AcademicEnrollment
    {
        $dossier = self::ADMIN.'/enrollments/'.$application->id;
        $this->actingAs($student)->post($dossier.'/validate', ['reason' => self::REASON])->assertForbidden();
        $this->actingAs($this->staff['finance'])->post($dossier.'/validate', ['reason' => self::REASON])->assertForbidden();
        $this->actingAs($this->staff['admissions']);
        $this->ok($this->post($dossier.'/start-analysis'));
        $document = $application->documents()->sole();
        $review = $dossier.'/documents/'.$document->uuid.'/review';
        $this->ok($this->post($review, ['verdict' => 'correction_requested', 'reason' => 'Pièce illisible.']));
        $this->ok($this->post($dossier.'/request-corrections'));
        $this->post($dossier.'/validate', ['reason' => self::REASON])->assertSessionHasErrors('decision');
        $this->ok($this->actingAs($student)->post('/app/dashboard/enrollments/documents/'.$document->uuid.'/replace', ['file' => UploadedFile::fake()->create('lisible.pdf', 10, 'application/pdf')]));
        $this->actingAs($this->staff['admissions']);
        $this->ok($this->post($review, ['verdict' => 'accepted']));
        $this->ok($this->post($dossier.'/validate', ['reason' => self::REASON]));
        $entry = AcademicEnrollment::sole();
        $this->assertSame('pending_confirmation', $entry->enrollment_status);
        $this->assertTrue($student->fresh()->hasRole('student'));
        $this->actingAs($student->fresh())->get('/app/dashboard/student/overview?academic='.$entry->id)->assertOk();

        return $entry;
    }

    private function pay(User $student, AcademicEnrollment $entry): void
    {
        $this->actingAs($student->fresh())->get(route('dashboard.student.index', ['section' => 'fees', 'academic' => $entry->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('balance.balance_cents', 18000));
        $deposit = fn (string $reference) => ['kind' => 'tuition', 'amount' => '100.00', 'method' => 'bank_transfer', 'reference' => $reference.'-'.$entry->id,
            'proof' => UploadedFile::fake()->createWithContent($reference.'.pdf', '%PDF-1.4 '.$reference.$entry->id)];
        $url = route('dashboard.student.payments.proofs.store', ['academic' => $entry->id]);
        $this->ok($this->post($url, $deposit('ILLISIBLE')));
        $review = fn (StudentPaymentProof $proof) => route('dashboard.admin.finance.proofs.review', $proof);
        $proof = StudentPaymentProof::latest('id')->first();
        // Négatifs : hors habilitation, puis justificatif refusé et motivé.
        $this->actingAs($this->staff['admissions'])->post($review($proof), ['decision' => 'approve', 'reason' => self::REASON])->assertForbidden();
        $this->ok($this->actingAs($this->staff['finance'])->post($review($proof), ['decision' => 'reject', 'reason' => 'La référence sur le justificatif est illisible.']));
        $this->assertSame('pending_confirmation', $entry->fresh()->enrollment_status);
        $this->ok($this->actingAs($student->fresh())->post($url, $deposit('VIREMENT')));
        $this->ok($this->actingAs($this->staff['finance'])->post($review(StudentPaymentProof::latest('id')->first()), ['decision' => 'approve', 'reason' => 'Versement rapproché avec le relevé bancaire.']));
    }

    /** Groupe unique et cours obligatoires affectés dès la confirmation, sans action de la scolarité. */
    private function pedagogicalChecks(User $student, AcademicEnrollment $entry, AcademicOffering $offering): void
    {
        $entry = $entry->fresh();
        $this->assertSame(Classes::where('level_id', $entry->level_id)->sole()->id, $entry->class_id);
        $this->assertSame([$offering->id], CourseRegistration::where('academic_enrollment_id', $entry->id)->pluck('academic_offering_id')->all());
        $this->actingAs($student->fresh())->get('/app/dashboard/student/courses?academic='.$entry->id)->assertInertia(fn (Assert $page) => $page->has('courses', 1));
        $this->get(route('dashboard.student.courses.show', ['course' => $offering->course_id, 'academic' => $entry->id]))->assertOk();
        $this->actingAs($this->staff['scolarite'])->get(route('dashboard.admin.student-academic.interventions.index', ['year' => $entry->academic_year_id]))->assertOk();
    }

    private function orientation(User $student, AcademicEnrollment $entry): void
    {
        $url = '/app/dashboard/student/department?academic='.$entry->id;
        $this->actingAs($student->fresh())->post($url, ['academic_department_id' => $this->department->id + 999])->assertSessionHasErrors('academic_department_id');
        $this->ok($this->post($url, ['academic_department_id' => $this->department->id]));
        $this->assertSame($this->department->id, $entry->fresh()->academic_department_id);
    }

    private function teachAndDeliberate(User $student, AcademicEnrollment $entry, AcademicOffering $offering, string $month, string $progression, ?int $completion): AcademicOfficialResult
    {
        $this->at($month.'-10 10:00');
        $teaching = '/app/dashboard/teacher/assessments';
        $this->actingAs($student->fresh())->post($teaching.'/offerings/'.$offering->id, ['title' => 'Intrus'])->assertForbidden();
        $this->actingAs($this->teacher->fresh())->get(route('dashboard.teaching.index'))->assertOk();
        $this->ok($this->post($teaching.'/offerings/'.$offering->id, ['title' => 'Rapport', 'category' => 'practical', 'session_code' => 'ordinaire', 'modality' => 'submission',
            'opens_at' => $month.'-10T09:00', 'closes_at' => $month.'-10T11:00', 'maximum_points' => '20', 'attempt_limit' => 1, 'late_minutes' => 0, 'group_work' => false,
            'feedback_policy' => 'validated', 'body' => 'Consignes.']));
        $work = $offering->resources()->sole();
        $life = fn (string $action) => $this->post($teaching.'/'.$work->id.'/lifecycle', ['action' => $action, 'revision' => $work->assessment()->sole()->revision, 'reason' => self::REASON]);
        $submit = fn () => $this->post('/app/dashboard/student/resources/'.$work->id.'/submit', ['body' => 'Ma remise.', 'operation_key' => (string) Str::uuid(), 'expected_version' => 0]);
        $this->actingAs($student->fresh());
        $this->assertContains($submit()->getStatusCode(), [403, 404]);
        $this->actingAs($this->teacher);
        $this->ok($life('publish'));
        $this->actingAs($student->fresh());
        $this->ok($submit());
        $this->actingAs($this->teacher);
        $life('close')->assertSessionHasErrors('closes_at');
        $this->at($month.'-10 12:00');
        $this->actingAs($student->fresh());
        $this->assertContains($submit()->getStatusCode(), [403, 404, 422]);
        $this->assertSame(1, AcademicSubmission::where('academic_resource_id', $work->id)->sole()->version);
        $this->actingAs($this->teacher);
        $this->ok($life('close'));
        $record = AssessmentRecord::where('academic_assessment_id', $work->assessment()->sole()->id)->sole();
        $correction = $teaching.'/'.$work->id.'/records/'.$record->id;
        $correct = fn (string $points) => $this->post($correction.'/correction', ['revision' => $record->fresh()->revision, 'participation' => $record->fresh()->participation, 'reason' => self::REASON, 'points' => $points]);
        $correct('25')->assertSessionHasErrors('points');
        $this->ok($correct('15.5'));
        $this->ok($this->post($correction.'/state', ['action' => 'finalize', 'revision' => $record->fresh()->revision, 'reason' => self::REASON]));
        $batch = fn (string $prefix, string $action) => $this->post($prefix.'/'.$work->id.'/batch', ['action' => $action, 'revision' => $work->assessment()->sole()->revision, 'reason' => self::REASON]);
        // Transmission : le professeur ne valide pas sa propre correction à la place de la faculté.
        $batch($teaching, 'validate')->assertForbidden();
        $this->actingAs($this->staff['vicedean']);
        $this->ok($batch(self::ADMIN.'/assessments', 'validate'));

        $results = self::ADMIN.'/academic-results';
        $item = $offering->curriculumItem;
        $version = $item->unit->version;
        $decision = ['label' => 'Validé', 'permits_incomplete' => false, 'permits_eliminatory' => false, 'progression' => $progression, 'minimum_credits' => 300]
            + ($completion ? ['completion_credits' => $completion, 'completion_alignment' => 'identical_units'] : []);
        $form = fn (int $weight) => ['level_id' => $entry->level_id, 'code' => 'R'.$offering->id, 'session_code' => 'ordinaire', 'effective_on' => substr($month, 0, 4).'-10-01', 'reference' => 'Règlement de recette',
            'configuration' => ['scale' => 2000, 'precision' => 2, 'rounding' => 'half_up', 'weighting' => 'credits', 'ec_pass' => 1000, 'ue_pass' => 1000, 'compensation' => 'none',
                'credit_label' => 'crédits', 'allow_equivalence' => false, 'appeal_days' => 7, 'quorum' => 2, 'decisions' => ['valide' => $decision],
                'items' => [$item->id => [$work->assessment()->sole()->id => $weight]]]];
        $this->post($results.'/versions/'.$version->id.'/rules', $form(5000))->assertSessionHasErrors('configuration');
        $this->ok($this->post($results.'/versions/'.$version->id.'/rules', $form(10000)));
        $rule = AcademicResultRule::latest('id')->first();
        $this->post($results.'/rules/'.$rule->id.'/approval', ['reason' => self::REASON])->assertForbidden();
        $this->ok($this->actingAs($this->staff['dean'])->post($results.'/rules/'.$rule->id.'/approval', ['reason' => self::REASON]));
        $this->actingAs($this->staff['vicedean']);
        $jury = fn (array $members) => ['meeting_at' => $month.'-20T11:00', 'chair' => $this->staff['vicedean']->id, 'secretary' => $this->teacher->id, 'members' => $members, 'reason' => self::REASON];
        $this->post($results.'/rules/'.$rule->id.'/deliberations', $jury([$this->staff['vicedean']->id, $student->id]))->assertSessionHasErrors();
        $this->ok($this->post($results.'/rules/'.$rule->id.'/deliberations', $jury([$this->staff['vicedean']->id, $this->teacher->id])));
        $run = AcademicDeliberation::latest('id')->first();
        $result = $run->results()->sole();
        $this->assertSame('15.50', $result->snapshot['annual']);
        $move = fn (string $action, array $extra = []) => $this->post($results.'/deliberations/'.$run->id.'/state', $extra + ['action' => $action, 'revision' => $run->fresh()->revision, 'reason' => self::REASON]);
        $this->at($month.'-20 11:30');
        $report = '/app/dashboard/student/results/official/'.$result->reference.'/report?academic='.$entry->id;
        $this->actingAs($student->fresh())->get($report)->assertNotFound();
        $this->actingAs($this->staff['vicedean']);
        $move('open', ['attendance' => [$this->staff['vicedean']->id]])->assertSessionHasErrors('attendance');
        $this->ok($move('open', ['attendance' => [$this->staff['vicedean']->id, $this->teacher->id]]));
        // Le professeur désigné siège sans droit institutionnel ; un agent non désigné ne décide pas.
        $decide = ['decision' => 'valide', 'reason' => self::REASON];
        $decisionUrl = $results.'/deliberations/'.$run->id.'/results/'.$result->id.'/decision';
        $this->actingAs($this->staff['dean'])->post($decisionUrl, $decide + ['revision' => $run->fresh()->revision])->assertForbidden();
        $this->ok($this->actingAs($this->teacher->fresh())->post($decisionUrl, $decide + ['revision' => $run->fresh()->revision]));
        $move('approve')->assertForbidden();
        $this->actingAs($this->staff['vicedean']);
        $this->ok($move('approve'));
        $move('publish')->assertForbidden();
        $this->actingAs($this->staff['dean']);
        $this->ok($move('publish', ['notify' => true]));
        $this->actingAs($student->fresh())->get('/app/dashboard/student/results?academic='.$entry->id)->assertInertia(fn (Assert $page) => $page->where('official_results.selected.annual', '15.50'));
        $this->assertStringStartsWith('%PDF-', $this->get($report)->assertOk()->getContent());
        Auth::logout();
        $this->flushSession();
        $this->get($report)->assertRedirect();

        return $result->fresh();
    }

    private function renew(User $student, AcademicEnrollment $entry, AcademicOfficialResult $result, AcademicYear $next): AcademicEnrollment
    {
        $this->at('2027-09-15 09:00');
        $this->actingAs($this->admin);
        $close = route('dashboard.admin.academic-years.close', $entry->academic_year_id);
        // Négatif : une inscription sans issue administrative retient la clôture.
        $this->patch($close, ['reason' => self::REASON])->assertSessionHasErrors();
        $this->ok($this->post(route('dashboard.admin.student-academic.status', $entry), ['enrollment_status' => 'completed', 'student_status' => 'active', 'reason' => self::REASON]));
        $this->ok($this->patch($close, ['reason' => self::REASON]));
        $this->ok($this->patch(route('dashboard.admin.academic-years.open', $next)));
        $offering = $this->pedagogy($next->fresh(), '2027-2028');
        $this->tariff($next->fresh(), 1);
        $url = route('dashboard.admin.student-academic.progression', $entry);
        $data = ['level_id' => $this->levels[1]->id, 'academic_year_id' => $next->id, 'academic_official_result_id' => $result->id,
            'target_curriculum_version_id' => $offering->curriculumItem->curriculum_version_id, 'reason' => self::REASON];
        $this->actingAs($this->staff['finance'])->post($url, $data)->assertForbidden();
        $this->actingAs($this->staff['dean']);
        $this->postJson($url, array_diff_key($data, ['academic_official_result_id' => 1]))->assertUnprocessable();
        $this->ok($this->post($url, $data));
        $plan = AcademicProgression::sole();
        $renewal = route('dashboard.student.renewals.start', ['progression' => $plan, 'academic' => $entry->id]);
        $this->ok($this->actingAs($student->fresh())->post($renewal));
        $this->post($renewal);
        $this->assertSame(2, AcademicEnrollment::count());

        return $plan->fresh()->target;
    }

    private function graduate(User $student, AcademicEnrollment $entry, AcademicOfficialResult $result): void
    {
        $propose = route('dashboard.admin.progression.propose', $entry);
        $payload = ['kind' => 'graduation', 'reason' => self::REASON, 'operation_key' => (string) Str::uuid()];
        $this->actingAs($this->staff['finance'])->post($propose, $payload)->assertForbidden();
        $this->actingAs($this->staff['scolarite']);
        // Négatif : le premier niveau n'est pas terminal.
        $this->postJson(route('dashboard.admin.progression.propose', AcademicEnrollment::oldest('id')->first()), $payload)->assertUnprocessable();
        $this->ok($this->post($propose, ['operation_key' => (string) Str::uuid()] + $payload));
        $case = AcademicLifecycleCase::where('kind', 'graduation')->sole();
        $decide = route('dashboard.admin.progression.decide', $case);
        $approval = ['action' => 'approve', 'revision' => 1, 'reason' => self::REASON];
        $this->post($decide, $approval)->assertForbidden();
        $this->ok($this->actingAs($this->staff['dean'])->post($decide, $approval));
        $this->assertSame(600, $case->fresh()->context['completion']['credits']);
        $this->assertSame('completed', $entry->fresh()->enrollment_status);
        $this->assertSame('graduated', $student->studentProfile()->sole()->student_status);
        $this->actingAs($student->fresh())->get(route('dashboard.student.index', ['section' => 'academics', 'academic' => $entry->id]))->assertOk();
    }
}
