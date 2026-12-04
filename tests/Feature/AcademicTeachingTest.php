<?php

namespace Tests\Feature;

use App\Models\AcademicStructure\AcademicPromotion;
use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\AcademicYear;
use App\Models\Classes;
use App\Models\Courses;
use App\Models\Intake;
use App\Models\LevelDetail;
use App\Models\Professor;
use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Models\Student\AcademicResultRule;
use App\Models\Student\AcademicSemester;
use App\Models\Student\AcademicUnitResult;
use App\Models\Student\AccessRule;
use App\Models\Student\CourseRegistration;
use App\Models\User;
use App\Modules\AcademicStructure\Application\Services\CurriculumService;
use App\Modules\AcademicStructure\Application\Services\StructureService;
use App\Modules\Assessment\Application\AssessmentCorrections;
use App\Modules\Results\Application\OfficialAcquisitions;
use App\Modules\Results\Application\ResultInputs;
use App\Modules\Results\Application\StudentResultPeriods;
use App\Modules\Student\Application\Services\AcademicAccessService;
use App\Modules\Student\Application\Services\AcademicEnrollmentService;
use App\Modules\Teaching\Application\Services\CourseAudience;
use App\Modules\Teaching\Application\Services\CourseRegistrationService;
use App\Modules\Teaching\Application\Services\ScheduleService;
use App\Modules\Teaching\Application\Services\TeachingOfferingService;
use App\Modules\Teaching\Application\Services\TeachingTeam;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStudentContext;
use Tests\TestCase;

class AcademicTeachingTest extends TestCase
{
    use CreatesStudentContext, RefreshDatabase;

    private const REASON = 'Décision pédagogique validée par le responsable.';

    private function context(bool $optional = false, bool $prerequisite = false, bool $twoSemesters = false, bool $composite = false): array
    {
        $this->travelTo(Carbon::parse('2026-11-10 12:00', 'Africa/Kinshasa'));
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->firstOrFail();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $structure = app(StructureService::class);
        $common = ['revision' => 0, 'reason' => self::REASON, 'is_active' => true];
        $university = $structure->save('university', $common + ['code' => 'UNI-TEACH', 'name' => 'Université de test'], $admin);
        $entry->level->faculty->forceFill(['university_id' => $university->id])->save();
        $entry->academicYear->forceFill(['university_id' => $university->id])->save();
        $periods = $twoSemesters
            ? [['code' => 'S1', 'name' => 'Semestre 1'], ['code' => 'S2', 'name' => 'Semestre 2']]
            : [['code' => 'P1', 'name' => 'Période personnalisée']];
        $cycle = $structure->save('cycle', $common + ['code' => 'CUSTOM', 'name' => 'Cycle configurable', 'normal_duration' => 4, 'progression_mode' => 'custom', 'weighting_mode' => 'both', 'periods' => $periods], $admin);
        $program = $structure->save('program', $common + ['code' => 'P-TEACH', 'name' => 'Programme pédagogique', 'faculty_id' => $entry->level->faculty_id, 'academic_cycle_id' => $cycle->id, 'level_ids' => [$entry->level_id]], $admin);
        $course = $this->subject($entry, 'TEST-EC', 'Matière du catalogue');
        $units = [[
            'level_id' => $entry->level_id, 'period_code' => $periods[0]['code'], 'code' => 'UE1', 'name' => 'UE principale',
            'credit_rule' => 'independent', 'expected_credits' => '5.00',
            'items' => [['source_course_id' => $course->id, 'name' => 'EC historique', 'credits' => '3.00', 'coefficient' => '2.250', 'is_optional' => $optional]],
        ]];
        if ($composite) {
            $second = $this->subject($entry, 'EC2', 'Applications');
            $elective = $this->subject($entry, 'EC3', 'Option');
            $units[0]['items'][] = ['source_course_id' => $second->id, 'credits' => '3.00', 'coefficient' => '1.000'];
            $units[0]['items'][] = ['source_course_id' => $elective->id, 'credits' => '3.00', 'coefficient' => '1.000', 'is_optional' => true];
        }
        if ($prerequisite) {
            $before = $this->subject($entry, 'PREREQ', 'Initiation');
            $units[] = ['level_id' => $entry->level_id, 'period_code' => 'P1', 'code' => 'UE0', 'name' => 'UE préalable', 'items' => [['source_course_id' => $before->id, 'credits' => '2.00', 'coefficient' => '1.000']]];
        }
        if ($twoSemesters) {
            $next = $this->subject($entry, 'S2-EC', 'Matière du second semestre');
            $units[] = ['level_id' => $entry->level_id, 'period_code' => 'S2', 'code' => 'UE2', 'name' => 'UE du second semestre',
                'items' => [['source_course_id' => $next->id, 'name' => 'EC du second semestre', 'credits' => '4.00', 'coefficient' => '1.000']]];
        }
        $version = $this->publishVersion($admin, $entry, $program, $units);
        app(CurriculumService::class)->bind($version->id, $entry->id, $admin, self::REASON);

        return [$admin, $student, $entry->fresh(), $program, $course, $version, $version->units()->where('code', 'UE1')->sole()->items()->where('source_course_id', $course->id)->sole(), $units];
    }

    private function subject(AcademicEnrollment $entry, string $code, string $title): Courses
    {
        $course = (new Courses)->forceFill(['level_id' => $entry->level_id, 'code' => $code, 'title' => $title, 'credits' => 3, 'semester' => 1]);
        $course->save();

        return $course;
    }

    private function publishVersion(User $admin, AcademicEnrollment $entry, $program, array $units, string $code = 'V1', ?int $replace = null): CurriculumVersion
    {
        $service = app(CurriculumService::class);
        $v = $service->draft(['academic_program_id' => $program->id, 'academic_year_id' => $entry->academic_year_id, 'code' => $code, 'name' => 'Maquette '.$code, 'reason' => self::REASON], $admin);
        $v = $service->saveDraft($v->id, ['revision' => (int) $v->revision, 'reason' => self::REASON, 'units' => $units], $admin);
        $level = collect($service->levelWorkspace($v, $program))->firstWhere('id', $entry->level_id);
        $v = $service->approveLevel($v->id, $entry->level_id, $v->revision, $level['signature'], $admin);
        $v = $service->transition($v->id, 'validate', $v->revision, self::REASON, $admin);

        return $service->transition($v->id, 'publish', $v->revision, self::REASON, $admin, $replace);
    }

    private function offer(array $context, array $extra = [], bool $publish = true): AcademicOffering
    {
        [$admin, , $entry, , , , $item] = $context;
        $service = app(TeachingOfferingService::class);
        $offer = $service->create($admin, $extra + ['academic_year_id' => $entry->academic_year_id, 'curriculum_item_id' => $item->id, 'reason' => self::REASON]);
        if ($publish) {
            $this->assign($offer, $admin, $this->teacher(), 'lead');
            $service->transition($offer, $admin, 'publish', self::REASON);
        }

        return $offer->fresh();
    }

    private function teacher(): Professor
    {
        return Professor::create(['first_name' => 'Anne', 'last_name' => 'Enseignante '.Str::random(8), 'email' => Str::uuid().'@example.test', 'is_active' => true]);
    }

    private function assign(AcademicOffering $offer, User $admin, Professor $teacher, string $role, string $action = 'assign'): void
    {
        app(TeachingTeam::class)->change($offer, $admin, ['professor_id' => $teacher->id, 'role' => $role, 'action' => $action, 'reason' => self::REASON]);
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Expected validation for '.$field);
        } catch (ValidationException $error) {
            $this->assertArrayHasKey($field, $error->errors());
        }
    }

    private function group(AcademicEnrollment $entry, $program, string $name): Classes
    {
        $promotion = AcademicPromotion::firstOrCreate(['academic_program_id' => $program->id, 'academic_year_id' => $entry->academic_year_id, 'level_id' => $entry->level_id], ['code' => 'PROMO', 'name' => 'Promotion']);
        $intake = Intake::create(['name' => $name, 'start_date' => '2026-10-01', 'end_date' => '2027-09-30']);
        $group = Classes::create(['level_id' => $entry->level_id, 'faculty_id' => $entry->level->faculty_id, 'intake_id' => $intake->id, 'status' => 'OPEN']);
        $group->forceFill(['academic_promotion_id' => $promotion->id])->save();

        return $group;
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_official_results_require_a_regulation_a_quorum_and_an_atomic_publication(): void
    {
        [$manager, $student, $entry, , , $version, $item] = $context = $this->context();
        $publisher = User::factory()->create();
        $secretary = User::factory()->create();
        foreach ([$publisher, $secretary] as $actor) {
            $actor->assignRole('admin');
        }
        foreach (['manage academic results', 'deliberate academic results', 'publish official results'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $manager->givePermissionTo(['manage academic results', 'deliberate academic results']);
        $publisher->givePermissionTo('publish official results');
        $secretary->givePermissionTo('deliberate academic results');
        $offer = $this->offer($context);
        app(CourseRegistrationService::class)->sync($offer, $manager, self::REASON);
        $registration = $offer->registrations()->sole();
        $assessments = [];
        foreach ([1400, 1200] as $score) {
            $resource = $offer->resources()->create(['kind' => 'evaluation', 'title' => 'Épreuve '.$score, 'is_published' => true]);
            $assessment = $resource->assessment()->create(['category' => 'exam', 'session_code' => 'ordinaire', 'modality' => 'in_person',
                'state' => 'closed', 'maximum_points' => 2000, 'attempt_limit' => 1, 'closed_at' => now()]);
            $assessment->records()->create(['academic_enrollment_id' => $entry->id, 'academic_course_registration_id' => $registration->id,
                'participation' => 'present', 'correction_state' => 'finalized', 'points' => $score]);
            app(\App\Modules\Assessment\Application\AssessmentCorrections::class)->batch($resource, $manager, ['revision' => 1, 'action' => 'validate', 'reason' => self::REASON]);
            $assessments[] = $assessment;
        }

        Storage::fake('local');
        $admin = '/app/dashboard/admin/academic-results';
        $rulesUrl = $admin.'/versions/'.$version->id.'/rules';
        $configuration = [
            'scale' => 2000, 'precision' => 2, 'rounding' => 'half_up', 'weighting' => 'coefficients',
            'ec_pass' => 1000, 'ue_pass' => 1000, 'compensation' => 'none', 'credit_label' => 'crédits', 'allow_equivalence' => false,
            'appeal_days' => 7, 'quorum' => 2, 'decisions' => [
                'verified' => ['label' => 'Validé sur règlement test', 'permits_incomplete' => false, 'permits_eliminatory' => false, 'progression' => 'same', 'minimum_credits' => 500],
            ],
            'items' => [$item->id => [$assessments[0]->id => 4000, $assessments[1]->id => 6000]],
        ];
        $ruleForm = ['level_id' => $entry->level_id, 'code' => 'R1', 'session_code' => 'ordinaire',
            'effective_on' => '2026-10-01', 'reference' => 'Règlement de test 2026', 'configuration' => $configuration];
        $this->actingAs($manager)->post($rulesUrl, array_replace($ruleForm, ['configuration' => array_replace($configuration, [
            'items' => [$item->id => [$assessments[0]->id => 5000]],
        ])]))->assertSessionHasErrors('configuration');
        $this->post($rulesUrl, $ruleForm)->assertStatus(303)->assertSessionHasNoErrors();
        $rule = \App\Models\Student\AcademicResultRule::sole();
        $juryForm = ['meeting_at' => '2026-11-10T11:00', 'chair' => $manager->id, 'secretary' => $secretary->id,
            'members' => [$manager->id, $secretary->id], 'reason' => self::REASON];
        $this->post($admin.'/rules/'.$rule->id.'/deliberations', $juryForm)->assertSessionHasErrors('rule');
        $this->post($admin.'/rules/'.$rule->id.'/approval', ['reason' => self::REASON])->assertForbidden();
        $approval = $admin.'/rules/'.$rule->id.'/approval';
        $ruleWorkspace = $admin.'?rule='.$rule->id;
        $dean = User::factory()->create();
        $dean->assignRole('dean');
        $dean->academicFaculties()->attach($entry->level->faculty_id);
        $this->actingAs($dean)->get($ruleWorkspace)->assertInertia(fn (Assert $page) => $page
            ->where('rule.can_approve', true)->where('permissions.assessments', false));
        $this->get('/app/dashboard/admin/assessments')->assertForbidden();
        $this->actingAs($publisher)->from('/app/dashboard')->post($approval, [])->assertRedirect($ruleWorkspace)->assertSessionHasErrors('reason');
        $this->get($ruleWorkspace)->assertInertia(fn (Assert $page) => $page
            ->where('rule.can_approve', true)->where('permissions.assessments', true)
            ->where('years.0.id', $version->academic_year_id)->where('years.0.title', $version->academicYear->title));
        $this->from('/app/dashboard')->post($approval, ['reason' => self::REASON])->assertStatus(303)->assertRedirect($ruleWorkspace)
            ->assertInertiaFlash('dashboardAction', 'Règlement de résultats approuvé.');
        $this->actingAs($manager)->post($admin.'/rules/'.$rule->id.'/deliberations', $juryForm)->assertStatus(303)->assertSessionHasNoErrors();
        $run = \App\Models\Student\AcademicDeliberation::sole();
        $result = $run->results()->sole();
        $this->assertSame('12.80', $result->snapshot['annual']);
        $this->assertSame(500, $result->snapshot['credits']['earned']);
        $state = $admin.'/deliberations/'.$run->id.'/state';
        $move = fn ($action, $extra = []) => $this->post($state, $extra + ['action' => $action, 'revision' => $run->fresh()->revision, 'reason' => self::REASON]);
        $studentUrl = '/app/dashboard/student/results?academic='.$entry->id;
        $pdf = '/app/dashboard/student/results/official/'.$result->reference.'/report?academic='.$entry->id;
        $this->actingAs($student)->get($studentUrl)->assertInertia(fn (Assert $page) => $page->where('official_results.selected', null));
        $coursesUrl = '/app/dashboard/student/courses?academic='.$entry->id;
        $this->get($coursesUrl)->assertInertia(fn (Assert $page) => $page
            ->where('course_credits.planned', 500)->where('course_credits.earned', null)->where('course_credits.remaining', null));
        $this->get($pdf)->assertNotFound();
        $this->actingAs($manager);
        $runWorkspace = $admin.'?run='.$run->id;
        $this->from('/app/dashboard');
        $move('open', ['attendance' => [$manager->id]])->assertRedirect($runWorkspace)->assertSessionHasErrors('attendance');
        $move('open', ['attendance' => [$manager->id, $secretary->id]])->assertStatus(303)->assertSessionHasNoErrors();
        $move('approve')->assertSessionHasErrors('state');
        $this->post($admin.'/deliberations/'.$run->id.'/results/'.$result->id.'/decision', [
            'revision' => $run->fresh()->revision, 'decision' => 'verified', 'reason' => self::REASON,
        ])->assertStatus(303)->assertRedirect($runWorkspace.'&result='.$result->id)->assertSessionHasNoErrors()
            ->assertInertiaFlash('dashboardAction', 'Décision du jury enregistrée.');
        $move('approve')->assertStatus(303)->assertSessionHasNoErrors();
        $move('publish')->assertForbidden();
        $this->actingAs($publisher);
        $move('publish', ['notify' => true])->assertStatus(303)->assertRedirect($runWorkspace)->assertSessionHasNoErrors()
            ->assertInertiaFlash('dashboardAction', 'Résultats publiés.');
        $move('publish', ['revision' => 1, 'notify' => true])->assertStatus(303);
        $this->assertSame(1, DB::table('notifications')->where('type', \App\Notifications\OfficialResultNotice::class)->count());
        $this->get($admin.'?run='.$run->id.'&result='.$result->id)->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/results/Administration')->where('run.state', 'published')->where('run.publisher', $publisher->full_name)
            ->where('rule.can_approve', false)->where('result.annual', '12.80'));
        $this->get($admin.'?year='.$entry->academic_year_id.'&state=published')->assertInertia(fn (Assert $page) => $page
            ->has('versions.data', 1)->has('rules.data', 1)->has('runs.data', 1)->where('runs.data.0.id', $run->id));
        $this->get($admin.'?year=999999')->assertInertia(fn (Assert $page) => $page
            ->has('versions.data', 0)->has('rules.data', 0)->has('runs.data', 0));
        $foreign = User::factory()->create();
        $foreign->assignRole('admin')->givePermissionTo('publish official results');
        $foreign->academicFaculties()->attach(DB::table('faculties')->insertGetId(['name' => 'Faculté externe', 'code' => 'EXT']));
        $this->actingAs($foreign)->get($admin.'/certified/'.$result->id)->assertForbidden();
        $this->get($admin)->assertInertia(fn (Assert $page) => $page->has('years', 0)->has('runs.data', 0));
        $this->get($admin.'?run='.$run->id)->assertNotFound();
        $this->actingAs($publisher);
        $this->get($admin.'/certified/'.$result->id)->assertOk()->assertJsonPath('snapshot.annual', '12.80')
            ->assertJsonMissingPath('snapshot.units.0.items.0.sources');
        $csv = $this->get($admin.'/deliberations/'.$run->id.'/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('12.80', $csv);
        $this->get($admin.'/deliberations/'.$run->id.'/minutes')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($student)->get($studentUrl)->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected.annual', '12.80')->where('official_results.selected.units.0.items.0.grade', '12.80')
            ->missing('official_results.selected.units.0.items.0.sources'));
        $this->get($coursesUrl)->assertInertia(fn (Assert $page) => $page
            ->where('course_credits.planned', 500)->where('course_credits.earned', 500)
            ->where('course_credits.remaining', 0)->where('course_credits.compensated', 0));
        $first = $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $first);
        $this->assertSame($first, $this->get($pdf)->assertOk()->getContent());
        $this->assertDatabaseCount('academic_result_documents', 2);
        $this->assertTrue(app(\App\Modules\Results\Application\OfficialAcquisitions::class)->profiles($item->curriculum_unit_id, collect([$entry->student_profile_id]))->contains($entry->student_profile_id));

        $nextYear = AcademicYear::create(['title' => '2027-2028', 'start_date' => '2027-10-01', 'end_date' => '2028-09-30', 'status' => 'draft']);
        $progressions = app(\App\Modules\Student\Application\Services\AcademicProgressionService::class);
        $destination = ['level_id' => $entry->level_id, 'academic_year_id' => $nextYear->id, 'reason' => self::REASON];
        $this->invalid(fn () => $progressions->decide($entry, $manager, $destination), 'level_id');
        $progressions->decide($entry, $manager, $destination + ['academic_official_result_id' => $result->id]);
        $progression = \App\Models\Student\AcademicProgression::sole();
        $this->assertSame($result->id, $progression->academic_official_result_id);
        $this->assertNull($progression->target_enrollment_id);

        $appealUrl = '/app/dashboard/student/results/official/'.$result->reference.'/appeal?academic='.$entry->id.'&semester=1';
        $resultsReturn = route('dashboard.student.index', [
            'section' => 'results', 'academic' => $entry->id, 'official' => $result->reference, 'semester' => 1,
        ]);
        $this->from(url('/'))->post($appealUrl, ['target' => 'ec:'.$item->id, 'body' => 'Court'])
            ->assertRedirect($resultsReturn)->assertSessionHasErrors(['body' => 'Saisissez au moins 10 caractères pour expliquer le recours.']);
        $this->assertSame(0, $entry->serviceRequests()->count());
        $this->from(url('/'))->post($appealUrl, ['target' => 'ec:'.$item->id, 'body' => 'Demande de vérification du report.'])
            ->assertStatus(303)->assertRedirect($resultsReturn)->assertSessionHasNoErrors();
        $this->assertStringStartsWith('Recours enregistré', session('success'));
        $this->post($appealUrl, ['target' => 'ec:'.$item->id, 'body' => 'Demande de vérification du report.'])->assertStatus(303);
        $appeal = \App\Models\Student\ServiceRequest::sole();
        $this->travel(8)->days();
        $this->post($appealUrl, ['target' => 'decision', 'body' => 'Demande après la date autorisée.'])->assertSessionHasErrors('target');
        $this->actingAs($manager);
        foreach (['review', 'admit', 'investigate'] as $action) {
            $this->post($admin.'/appeals/'.$appeal->id, ['action' => $action, 'revision' => $appeal->fresh()->result_revision, 'assigned_to' => $manager->id,
                'reason' => self::REASON])->assertStatus(303)->assertSessionHasNoErrors();
        }
        $this->actingAs($publisher)->post($admin.'/appeals/'.$appeal->id, ['action' => 'accept', 'revision' => $appeal->fresh()->result_revision,
            'reason' => self::REASON])->assertStatus(303)->assertRedirect($admin.'#recours')->assertSessionHasNoErrors()
            ->assertInertiaFlash('dashboardAction', 'Décision sur le recours enregistrée.');
        $this->assertSame('accepted', $appeal->fresh()->status);
        $source = $assessments[0]->records()->sole();
        $assessmentCorrections = app(\App\Modules\Assessment\Application\AssessmentCorrections::class);
        $assessmentCorrections->record($assessments[0]->resource, $manager, $source, [
            'action' => 'reopen', 'revision' => $source->revision, 'reason' => self::REASON,
        ]);
        $assessmentCorrections->save($assessments[0]->resource, $manager, $source, [
            'participation' => 'present', 'points' => '15', 'revision' => $source->fresh()->revision, 'reason' => self::REASON,
        ], null);
        $assessmentCorrections->record($assessments[0]->resource, $manager, $source, [
            'action' => 'finalize', 'revision' => $source->fresh()->revision, 'reason' => self::REASON,
        ]);
        $assessmentCorrections->batch($assessments[0]->resource, $manager, [
            'action' => 'validate', 'revision' => $assessments[0]->fresh()->revision, 'reason' => self::REASON,
        ]);
        $this->actingAs($manager)->post($admin.'/rules/'.$rule->id.'/deliberations', $juryForm + ['previous_id' => $run->id, 'appeal_id' => $appeal->id])
            ->assertStatus(303)->assertSessionHasNoErrors();
        $this->assertSame('published', $run->fresh()->state);
        $this->assertDatabaseCount('academic_deliberations', 2);
        $replacement = \App\Models\Student\AcademicDeliberation::latest('id')->firstOrFail();
        $revised = $replacement->results()->sole();
        $this->assertSame('13.20', $revised->snapshot['annual']);
        $this->assertSame('12.80', $result->fresh()->snapshot['annual']);
        $revisedUrl = $admin.'/deliberations/'.$replacement->id;
        $this->post($revisedUrl.'/state', ['action' => 'open', 'revision' => $replacement->revision,
            'attendance' => [$manager->id, $secretary->id], 'reason' => self::REASON])->assertStatus(303)->assertSessionHasNoErrors();
        $this->post($revisedUrl.'/results/'.$revised->id.'/decision', ['decision' => 'verified', 'revision' => $replacement->fresh()->revision,
            'reason' => self::REASON])->assertStatus(303)->assertSessionHasNoErrors();
        $this->post($revisedUrl.'/state', ['action' => 'approve', 'revision' => $replacement->fresh()->revision,
            'reason' => self::REASON])->assertStatus(303)->assertSessionHasNoErrors();
        $this->actingAs($publisher)->post($revisedUrl.'/state', ['action' => 'publish', 'revision' => $replacement->fresh()->revision,
            'reason' => self::REASON])->assertStatus(303)->assertSessionHasNoErrors();
        $this->actingAs($student)->get($studentUrl)->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected.annual', '13.20')->has('official_results.items.data', 2));
        $this->get($resultsReturn)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected.reference', $result->reference)
            ->where('official_results.selected.annual', '12.80')
            ->where('official_results.selected.unmapped_period_keys.0', 'P1')
            ->where('official_results.semesters.0.reference', null));
        $this->invalid(fn () => $progressions->start($progression, $student->studentProfile), 'progression');
        $progressions->decide($entry, $manager, $destination + ['academic_official_result_id' => $revised->id]);
        $this->assertSame($revised->id, $progression->fresh()->academic_official_result_id);
        $this->assertNull($progression->fresh()->target_enrollment_id);
        $this->assertSame($first, $this->actingAs($student)->get($pdf)->assertOk()->getContent());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_first_semester_can_be_published_before_second_semester_assessments_exist(): void
    {
        Storage::fake('local');
        [$manager, $student, $entry, , , $version, $item] = $context = $this->context(twoSemesters: true, composite: true);
        $publisher = User::factory()->create();
        $secretary = User::factory()->create();
        foreach ([$publisher, $secretary] as $actor) {
            $actor->assignRole('admin');
        }
        foreach (['manage academic results', 'deliberate academic results', 'publish official results'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $manager->givePermissionTo(['manage academic results', 'deliberate academic results']);
        $publisher->givePermissionTo('publish official results');
        $secretary->givePermissionTo('deliberate academic results');
        $this->actingAs($manager)->put('/app/dashboard/admin/student-academic/'.$entry->id.'/unit-results/'.$item->curriculum_unit_id, [
            'score' => 16, 'validated' => true,
        ])->assertSessionHasErrors('score');
        $studentUrl = '/app/dashboard/student/results?academic='.$entry->id;
        $coursesUrl = '/app/dashboard/student/courses?academic='.$entry->id;
        $elective = $item->unit->items()->where('is_optional', true)->sole();
        $electiveOffer = $this->offer($context, ['curriculum_item_id' => $elective->id]);
        $electiveAssessment = $electiveOffer->resources()->create(['kind' => 'evaluation', 'title' => 'Épreuve réservée à l’option', 'is_published' => true])
            ->assessment()->create(['category' => 'exam', 'session_code' => 'ordinaire', 'modality' => 'in_person',
                'state' => 'published', 'maximum_points' => 2000, 'attempt_limit' => 1]);
        $weights = [$elective->id => [$electiveAssessment->id => 10000]];
        foreach ($item->unit->items()->where('is_optional', false)->get() as $component) {
            $offer = $this->offer($context, ['curriculum_item_id' => $component->id]);
            app(CourseRegistrationService::class)->sync($offer, $manager, self::REASON);
            $resource = $offer->resources()->create(['kind' => 'evaluation', 'title' => 'Épreuve du premier semestre', 'is_published' => true]);
            $assessment = $resource->assessment()->create(['category' => 'exam', 'session_code' => 'ordinaire', 'modality' => 'in_person',
                'state' => 'closed', 'maximum_points' => 2000, 'attempt_limit' => 1, 'closed_at' => now()]);
            $assessment->records()->create(['academic_enrollment_id' => $entry->id, 'academic_course_registration_id' => $offer->registrations()->sole()->id,
                'participation' => 'present', 'correction_state' => 'finalized', 'points' => 1600]);
            app(AssessmentCorrections::class)->batch($resource, $manager,
                ['revision' => 1, 'action' => 'validate', 'reason' => self::REASON]);
            $weights[$component->id] = [$assessment->id => 10000];
        }
        $admin = '/app/dashboard/admin/academic-results';
        $this->actingAs($student)->get($coursesUrl)->assertInertia(fn (Assert $page) => $page
            ->where('course_credits.planned', 900)
            ->where('courses', function ($rows) use ($item, $elective) {
                $courses = collect($rows)->where('unit_id', $item->curriculum_unit_id);
                $option = $courses->firstWhere('course_id', $elective->source_course_id);

                return $courses->count() === 3 && $courses->every(fn ($course) => $course['unit_is_composite']
                    && $course['unit_component_count'] === 3 && $course['unit_registered_credits'] === 5 && $course['unit_credits'] === 5)
                    && $courses->where('registered', true)->count() === 2 && $option['is_optional'] && $option['catalog_only'];
            }));
        $this->get('/app/dashboard/student/courses/'.$elective->source_course_id.'?academic='.$entry->id)->assertInertia(fn (Assert $page) => $page
            ->where('registered', false)->where('course.unit_is_composite', true));
        $this->actingAs($student)->get($studentUrl)->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected', null)
            ->where('official_results.semesters.0.status', 'awaiting_publication')
            ->has('official_results.semesters.0.courses', 2)
            ->where('official_results.semesters.0.courses.0.unit_is_composite', true)
            ->where('official_results.semesters.0.courses.0.state', 'evaluated')
            ->where('official_results.semesters.1.courses.0.state', 'pending'));
        $ruleForm = [
            'level_id' => $entry->level_id, 'session_code' => 'ordinaire',
            'effective_on' => '2026-10-01', 'reference' => 'Règlement semestriel',
        ];
        $configuration = ['scale' => 2000, 'precision' => 2, 'rounding' => 'half_up',
            'weighting' => 'coefficients', 'ec_pass' => 1000, 'ue_pass' => 1000, 'compensation' => 'none', 'credit_label' => 'crédits',
            'allow_equivalence' => false, 'appeal_days' => 7, 'quorum' => 2,
            'decisions' => ['validated' => ['label' => 'Semestre validé', 'permits_incomplete' => false,
                'permits_eliminatory' => false, 'progression' => 'none', 'minimum_credits' => 400]]];
        $rulesUrl = $admin.'/versions/'.$version->id.'/rules';
        $this->actingAs($manager)->post($rulesUrl, $ruleForm + ['code' => 'S1',
            'configuration' => $configuration + ['period_code' => 'S1', 'items' => $weights],
        ])->assertStatus(303)->assertSessionHasNoErrors();
        $rule = AcademicResultRule::sole();
        $this->actingAs($publisher)->post($admin.'/rules/'.$rule->id.'/approval', ['reason' => self::REASON])->assertStatus(303);
        $juryForm = ['meeting_at' => '2026-11-10T11:00', 'chair' => $manager->id, 'secretary' => $secretary->id,
            'members' => [$manager->id, $secretary->id], 'reason' => self::REASON];
        $prepare = $admin.'/rules/'.$rule->id.'/deliberations';
        $this->actingAs($manager)->post($prepare, $juryForm + ['period_code' => 'S2'])->assertSessionHasErrors('period_code');
        $this->post($prepare, $juryForm + ['period_code' => 'S1'])->assertStatus(303)->assertSessionHasNoErrors();
        $run = AcademicDeliberation::sole();
        $result = $run->results()->sole();
        $this->assertSame(['S1'], array_keys($result->snapshot['periods']));
        $this->assertSame([], $result->snapshot['anomalies']);
        $state = $admin.'/deliberations/'.$run->id.'/state';
        $move = fn ($action, $extra = []) => $this->post($state, $extra + ['action' => $action, 'revision' => $run->fresh()->revision, 'reason' => self::REASON]);
        $move('open', ['attendance' => [$manager->id, $secretary->id]])->assertStatus(303)->assertSessionHasNoErrors();
        $this->post($admin.'/deliberations/'.$run->id.'/results/'.$result->id.'/decision', [
            'revision' => $run->fresh()->revision, 'decision' => 'validated', 'reason' => self::REASON,
        ])->assertStatus(303)->assertSessionHasNoErrors();
        $move('approve')->assertStatus(303)->assertSessionHasNoErrors();
        $this->actingAs($publisher);
        $move('publish')->assertStatus(303)->assertSessionHasNoErrors();
        $this->assertNull(app(ResultInputs::class)->latest($entry));
        $this->actingAs($student)->get($studentUrl)->assertInertia(fn (Assert $page) => $page
            ->where('official_results.semesters.0.status', 'published')->where('official_results.semesters.0.passed', true)
            ->where('official_results.semesters.1.status', 'in_progress')->where('official_results.semesters.1.passed', false)
            ->where('official_results.selected.units.0.requires_all_items', true)
            ->where('official_results.selected.units.0.earned_credits', 500)
            ->has('official_results.selected.units.0.items', 2)
            ->where('official_results.selected.units.0.items.0.grade', '16.00'));
        $this->get($coursesUrl)->assertInertia(fn (Assert $page) => $page
            ->where('course_credits.planned', 900)->where('course_credits.earned', 500)->where('course_credits.remaining', 0));
        $this->get($studentUrl.'&semester=2')->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected_semester', 2)->where('official_results.selected', null)
            ->where('official_results.annual_download', null));
        $this->get($studentUrl.'&official='.$result->reference)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected.reference', $result->reference)
            ->where('official_results.semesters.0.reference', $result->reference)
            ->where('official_results.selected_semester', 1));
        $this->get('/app/dashboard/student/results/official/'.$result->reference.'/transcript?academic='.$entry->id)->assertNotFound();

        $firstUrl = route('dashboard.student.results.document', ['reference' => $result->reference, 'kind' => 'report', 'academic' => $entry->id], false);
        $firstPdf = $this->get($firstUrl)->assertOk()->getContent();
        $this->get($firstUrl.'&semester=2')->assertNotFound();

        $secondItem = $version->units()->where('period_code', 'S2')->sole()->items()->sole();
        $secondOffer = $this->offer($context, ['curriculum_item_id' => $secondItem->id]);
        app(CourseRegistrationService::class)->sync($secondOffer, $manager, self::REASON);
        $resource = $secondOffer->resources()->create(['kind' => 'evaluation', 'title' => 'Épreuve du second semestre', 'is_published' => true]);
        $assessment = $resource->assessment()->create(['category' => 'exam', 'session_code' => 'ordinaire', 'modality' => 'in_person',
            'state' => 'closed', 'maximum_points' => 2000, 'attempt_limit' => 1, 'closed_at' => now()]);
        $assessment->records()->create(['academic_enrollment_id' => $entry->id, 'academic_course_registration_id' => $secondOffer->registrations()->sole()->id,
            'participation' => 'present', 'correction_state' => 'finalized', 'points' => 1700]);
        app(AssessmentCorrections::class)->batch($resource, $manager, ['revision' => 1, 'action' => 'validate', 'reason' => self::REASON]);

        $this->actingAs($manager)->post($rulesUrl, $ruleForm + ['code' => 'S2', 'configuration' => $configuration + [
            'period_code' => 'S2', 'items' => [$secondItem->id => [$assessment->id => 10000]],
        ]])->assertStatus(303)->assertSessionHasNoErrors();
        $secondRule = AcademicResultRule::where('code', 'S2')->sole();
        $this->actingAs($publisher)->post($admin.'/rules/'.$secondRule->id.'/approval', ['reason' => self::REASON])->assertStatus(303);
        $this->actingAs($manager)->post($admin.'/rules/'.$secondRule->id.'/deliberations', $juryForm + ['period_code' => 'S2'])
            ->assertStatus(303)->assertSessionHasNoErrors();
        $secondRun = AcademicDeliberation::where('academic_result_rule_id', $secondRule->id)->sole();
        $secondResult = $secondRun->results()->sole();
        $secondState = $admin.'/deliberations/'.$secondRun->id.'/state';
        $moveSecond = fn ($action, $extra = []) => $this->post($secondState, $extra + ['action' => $action, 'revision' => $secondRun->fresh()->revision, 'reason' => self::REASON]);
        $moveSecond('open', ['attendance' => [$manager->id, $secretary->id]])->assertStatus(303)->assertSessionHasNoErrors();
        $this->post($admin.'/deliberations/'.$secondRun->id.'/results/'.$secondResult->id.'/decision', [
            'revision' => $secondRun->fresh()->revision, 'decision' => 'validated', 'reason' => self::REASON,
        ])->assertStatus(303)->assertSessionHasNoErrors();
        $moveSecond('approve')->assertStatus(303)->assertSessionHasNoErrors();
        $this->actingAs($publisher);
        $moveSecond('publish')->assertStatus(303)->assertSessionHasNoErrors();

        $this->actingAs($student)->get($studentUrl.'&semester=2')->assertInertia(fn (Assert $page) => $page
            ->where('official_results.selected.reference', $secondResult->reference)
            ->where('official_results.selected.periods.S2.grade', '17.00')
            ->where('official_results.first_semester_result.reference', $result->reference)
            ->where('official_results.first_semester_result.periods.S1.grade', '16.00')
            ->where('official_results.annual_download', ['reference' => $secondResult->reference, 'kind' => 'report', 'first_reference' => $result->reference]));
        $annualUrl = route('dashboard.student.results.document', ['reference' => $secondResult->reference, 'kind' => 'report', 'academic' => $entry->id, 'semester' => 2], false);
        $response = $this->get($annualUrl.'&first_official='.$result->reference)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="resultats-deux-semestres-'.$secondResult->reference.'.pdf"');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        // Archived once, audited, and verifiable by its own reference.
        $annualDocument = \App\Models\Student\AcademicResultDocument::where('document_key', 'annual-report:'.$secondResult->id.':'.$result->id)->sole();
        $this->assertSame($annualDocument->sha256, hash('sha256', $response->getContent()));
        $this->assertSame($response->getContent(), $this->get($annualUrl.'&first_official='.$result->reference)->getContent());
        $this->assertSame(1, \App\Models\Student\AcademicAudit::where('action', 'official_result_document_issued')->where('entity_id', $annualDocument->id)->count());
        $archives = app(\App\Modules\Documents\Application\DocumentArchives::class);
        $this->assertSame(['Résultats des deux semestres', 'valid'], array_values(array_intersect_key($archives->verify($annualDocument->reference), ['type' => 1, 'status' => 1])));
        $semesters = app(StudentResultPeriods::class)->semesterEditions($entry, $secondResult->fresh());
        $html = view('results.semester-report', ['semesters' => StudentResultPeriods::annualEditions($semesters, $secondResult)])->render();
        $this->assertStringContainsString('EC historique', $html);
        $this->assertStringContainsString('EC du second semestre', $html);
        $this->assertLessThan(strpos($html, 'EC du second semestre'), strpos($html, 'EC historique'));
        $this->assertSame($firstPdf, $this->get($firstUrl)->assertOk()->getContent());
        $this->assertDatabaseCount('academic_result_documents', 2);
        $this->get($annualUrl.'&first_official='.$secondResult->reference)->assertNotFound();
        $otherStudent = User::factory()->create();
        $otherStudent->assignRole('student');
        $otherStudent->studentProfile()->create(['student_status' => 'active']);
        $this->actingAs($otherStudent)->get($annualUrl.'&first_official='.$result->reference)->assertNotFound();
    }

    public function test_catalog_codes_are_unique_and_archive_preserves_published_references(): void
    {
        [$admin, $student, $entry, , $course, , $item] = $ctx = $this->context();
        $offer = $this->offer($ctx);
        LevelDetail::create(['level_id' => $entry->level_id, 'credit_required' => 60]);
        $data = ['faculty_id' => $entry->level->faculty_id, 'level_id' => $entry->level_id, 'title' => 'Autre cours', 'code' => ' test-ec ', 'credits' => 2, 'semester' => 1];
        $this->actingAs($admin)->post('/app/dashboard/admin/course-catalog', $data)->assertSessionHasErrors('code');
        $this->put('/app/dashboard/admin/course-catalog/'.$course->id, ['title' => 'Nom courant', 'code' => 'NOUVEAU', 'credits' => 4, 'semester' => 1, 'reason' => self::REASON])->assertSessionHasNoErrors();
        $this->post('/app/dashboard/admin/course-catalog/'.$course->id.'/status', ['status' => 'archived', 'reason' => self::REASON])->assertStatus(303);
        $this->get('/app/dashboard/admin/course-catalog/'.$course->id)->assertInertia(fn (Assert $page) => $page->component('dashboard/courseCatalog/Show')->where('course.catalog_status', 'archived')->where('uses.data.0.title', 'EC historique'));
        $this->invalid(fn () => $course->fresh()->delete(), 'course');
        app(CourseRegistrationService::class)->sync($offer, $admin, self::REASON);
        $this->actingAs($student)->get('/app/dashboard/student/courses/'.$course->id.'?academic='.$entry->id)->assertInertia(fn (Assert $page) => $page
            ->where('course.title', 'EC historique')->where('course.curriculum_item_id', $item->id)->where('course.credits', 3)->where('registered', true));
    }

    public function test_optional_item_and_independent_ue_credits_are_frozen_and_duplicate_codes_are_refused(): void
    {
        [$admin, , $entry, $program, $course, $version, $item, $units] = $this->context(true);
        $this->assertTrue($item->is_optional);
        $this->assertSame('5.00', $item->unit->expected_credits);
        $this->assertSame('3.00', $item->credits);
        $this->invalid(fn () => $item->update(['is_optional' => false]), 'items');
        $this->invalid(fn () => $item->unit->update(['credit_rule' => 'sum']), 'units');
        $draft = app(CurriculumService::class)->draft(['academic_program_id' => $program->id, 'academic_year_id' => $entry->academic_year_id, 'code' => 'DUP', 'name' => 'Contrôle des codes', 'reason' => self::REASON], $admin);
        $other = $this->subject($entry, 'test-ec', 'Doublon historique de référence');
        $units[0]['items'][] = ['source_course_id' => $other->id, 'credits' => 3, 'coefficient' => 1];
        $this->invalid(fn () => app(CurriculumService::class)->saveDraft($draft->id, ['revision' => 0, 'units' => $units, 'reason' => self::REASON], $admin), 'units');
        $this->assertSame('published', $version->fresh()->status);
    }

    public function test_offering_creation_is_idempotent_and_refuses_the_wrong_period_and_group(): void
    {
        [$admin, , $entry, $program, , $version, $item] = $ctx = $this->context();
        $semester = AcademicSemester::create(['academic_year_id' => $entry->academic_year_id, 'number' => 2, 'start_date' => '2027-03-01', 'end_date' => '2027-09-30']);
        $group = $this->group($entry, $program, 'A');
        $base = ['academic_year_id' => $entry->academic_year_id, 'curriculum_item_id' => $item->id, 'class_id' => $group->id, 'academic_semester_id' => $semester->id, 'reason' => self::REASON];
        $this->actingAs($admin)->post('/app/dashboard/admin/teaching', $base)->assertStatus(303);
        $offer = AcademicOffering::sole();
        $this->post('/app/dashboard/admin/teaching', $base)->assertStatus(303);
        $this->assertDatabaseCount('academic_offerings', 1);
        $this->assertSame($semester->id, $offer->academic_semester_id);
        $this->assertSame($group->id, $offer->class_id);
        $this->get('/app/dashboard/admin/teaching?offering='.$offer->id)->assertInertia(fn (Assert $p) => $p->component('dashboard/teaching/Index')->where('selected.unit', 'UE principale')->where('selected.status', 'draft'));
        $this->get('/app/dashboard/admin/teaching?year='.$entry->academic_year_id.'&program='.$program->id.'&version='.$version->id)
            ->assertInertia(fn (Assert $p) => $p->where('items.0.id', $item->id)->where('groups.0.id', $group->id)->where('semesters.0.id', $semester->id));
        $this->post('/app/dashboard/admin/teaching/'.$offer->id.'/status', ['action' => 'publish', 'reason' => self::REASON])->assertSessionHasErrors('offering');
        $wrong = AcademicYear::create(['title' => '2027-2028', 'start_date' => '2027-10-01', 'end_date' => '2028-09-30', 'status' => 'draft']);
        $this->post('/app/dashboard/admin/teaching', array_replace($base, ['academic_year_id' => $wrong->id]))->assertSessionHasErrors('academic_semester_id');
        $this->invalid(fn () => $offer->update(['class_id' => null]), 'offering');
        $workspace = route('dashboard.admin.teaching.index', [
            'offering' => $offer->id, 'year' => $entry->academic_year_id, 'program' => $program->id, 'version' => $version->id,
        ]);
        $this->from(route('dashboard.admin.teaching.index'))->post(route('dashboard.admin.teaching.team', $offer->id), [
            'professor_id' => $this->teacher()->id, 'role' => 'lead', 'action' => 'assign', 'reason' => self::REASON,
        ])->assertStatus(303)->assertRedirect($workspace)->assertSessionHasNoErrors();
        $this->post('/app/dashboard/admin/teaching/'.$offer->id.'/status', ['action' => 'publish', 'reason' => self::REASON])
            ->assertStatus(303)->assertRedirect($workspace);
        $this->assertTrue($offer->fresh()->is_published);
    }

    public function test_shared_catalogue_curriculum_publishes_only_the_legacy_group_of_its_program(): void
    {
        [$admin, , $entry, $firstProgram, $course, , , $units] = $this->context();
        $secondProgram = app(StructureService::class)->save('program', [
            'revision' => 0, 'reason' => self::REASON, 'is_active' => true,
            'code' => 'P-SHARED', 'name' => 'Second programme', 'faculty_id' => $firstProgram->faculty_id,
            'academic_cycle_id' => $firstProgram->academic_cycle_id, 'level_ids' => [$entry->level_id],
        ], $admin);
        $firstGroup = $this->group($entry, $firstProgram, 'Groupe premier programme');
        $secondGroup = $this->group($entry, $secondProgram, 'Groupe second programme');
        AcademicSemester::create([
            'academic_year_id' => $entry->academic_year_id, 'number' => 1, 'start_date' => '2026-11-16', 'end_date' => '2026-11-20',
        ]);
        $teacher = $this->teacher();
        $offers = [];
        $sessions = [];
        foreach ([$firstGroup->id, $secondGroup->id, null] as $index => $groupId) {
            $offers[] = $offer = AcademicOffering::create([
                'course_id' => $course->id, 'level_id' => $entry->level_id, 'class_id' => $groupId,
                'academic_year_id' => $entry->academic_year_id, 'professor_id' => $teacher->id, 'is_published' => false,
            ]);
            if ($index === 1) {
                continue;
            }
            $start = Carbon::parse('2026-11-17 08:00:00', 'UTC')->addDays($index);
            $sessions[$index] = $offer->sessions()->create([
                'starts_at' => $start->copy(), 'ends_at' => $start->addHour(), 'room' => 'Salle test', 'is_published' => false,
            ]);
        }

        $service = app(CurriculumService::class);
        $draft = $service->draft([
            'academic_program_id' => $secondProgram->id, 'academic_year_id' => $entry->academic_year_id,
            'code' => 'SHARED', 'name' => 'Maquette du second programme', 'reason' => self::REASON,
        ], $admin);
        $units[0]['items'][0]['cmi_hours'] = 2;
        $service->saveDraft($draft->id, ['revision' => (int) $draft->revision, 'units' => $units, 'reason' => self::REASON], $admin);
        $maquette = route('dashboard.admin.academic-structure.index', ['program' => $secondProgram->id, 'version' => $draft->id]);
        $this->actingAs($admin)->post(route('dashboard.admin.academic-structure.versions.schedule', $draft->id), ['rooms' => ['Salle test']])
            ->assertSessionHasNoErrors()->assertSessionHas('scheduleGeneration.sessions', 1);
        $sessions[1] = $offers[1]->sessions()->sole();
        ksort($sessions);
        $this->assertDatabaseCount('academic_sessions', 3);
        $workspace = $this->get($maquette)->assertInertia(fn (Assert $page) => $page
            ->has('levelWorkspace.0.schedule', 1)
            ->where('levelWorkspace.0.schedule.0.id', $offers[1]->id)
            ->where('levelWorkspace.0.schedule.0.sessions.0.id', $sessions[1]->id));
        $this->from($maquette)->post(route('dashboard.admin.academic-structure.versions.levels.approve', [$draft->id, $entry->level_id]), [
            'revision' => $draft->fresh()->revision, 'signature' => $workspace->viewData('page')['props']['levelWorkspace'][0]['signature'],
        ])->assertSessionHasNoErrors();
        foreach (['validate', 'publish'] as $action) {
            $this->post(route('dashboard.admin.academic-structure.versions.transition', $draft->id), [
                'revision' => $draft->fresh()->revision, 'action' => $action, 'reason' => self::REASON,
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame('published', $draft->fresh()->status);
        $this->assertSame([false, true, false], array_map(fn ($offer) => $offer->fresh()->is_published, $offers));
        $this->assertSame([false, true, false], array_map(fn ($session) => $session->fresh()->is_published, $sessions));
    }

    public function test_versioned_offer_can_coexist_with_a_legacy_group_of_another_program(): void
    {
        [$admin, , $entry, $program, $course, , $item] = $this->context();
        $otherProgram = app(StructureService::class)->save('program', [
            'revision' => 0, 'reason' => self::REASON, 'is_active' => true,
            'code' => 'P-LEGACY', 'name' => 'Programme du groupe historique', 'faculty_id' => $program->faculty_id,
            'academic_cycle_id' => $program->academic_cycle_id, 'level_ids' => [$entry->level_id],
        ], $admin);
        $otherGroup = $this->group($entry, $otherProgram, 'Groupe historique');
        $legacy = AcademicOffering::create([
            'course_id' => $course->id, 'level_id' => $entry->level_id, 'class_id' => $otherGroup->id,
            'academic_year_id' => $entry->academic_year_id, 'professor_id' => $this->teacher()->id, 'is_published' => true,
        ]);

        $payload = ['academic_year_id' => $entry->academic_year_id, 'curriculum_item_id' => $item->id, 'reason' => self::REASON];
        $url = route('dashboard.admin.teaching.store');
        $this->actingAs($admin)->post($url, $payload)->assertStatus(303)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertStatus(303)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('academic_offerings', 2);
        $versioned = AcademicOffering::where('curriculum_item_id', $item->id)->sole();
        $sameProgramGroup = $this->group($entry, $program, 'Groupe du public commun');
        $this->post($url, $payload + ['class_id' => $sameProgramGroup->id])->assertSessionHasErrors('curriculum_item_id');

        $this->assign($versioned, $admin, $this->teacher(), 'lead');
        $this->post(route('dashboard.admin.teaching.status', $versioned->id), ['action' => 'publish', 'reason' => self::REASON])->assertStatus(303)->assertSessionHasNoErrors();
        $this->assertTrue($versioned->fresh()->is_published);
        $this->assertTrue($legacy->fresh()->is_published);
        $this->assertSame($otherGroup->id, $legacy->fresh()->class_id);
    }

    public function test_managed_resources_require_explicit_registration_and_stay_private_after_withdrawal(): void
    {
        config(['student.automatic_pedagogical_sync' => false]); // Manual mode stays available.
        [$admin, $student, $entry, , $course] = $ctx = $this->context();
        $offer = $this->offer($ctx);
        Storage::fake('local');
        Storage::disk('local')->put('academic-resources/teaching-test.pdf', 'private course bytes');
        $resource = $offer->resources()->create(['kind' => 'material', 'title' => 'Support privé', 'path' => 'academic-resources/teaching-test.pdf', 'filename' => 'teaching-test.pdf', 'is_published' => true]);
        $courseUrl = '/app/dashboard/student/courses/'.$course->id.'?academic='.$entry->id;
        $courseListUrl = '/app/dashboard/student/courses?academic='.$entry->id;
        $download = '/app/dashboard/student/resources/'.$resource->id.'/download?academic='.$entry->id;
        $this->actingAs($student)->get($courseUrl)->assertNotFound();
        $this->get($courseListUrl)->assertInertia(fn (Assert $page) => $page->has('pedagogical_registration_pending', 1)
            ->where('pedagogical_registration_pending.0.id', $offer->curriculum_item_id));
        $this->get($download)->assertNotFound();
        $this->post('/app/dashboard/admin/teaching/'.$offer->id.'/sync', ['reason' => self::REASON])->assertForbidden();
        $offerUrl = route('dashboard.admin.teaching.index', ['offering' => $offer->id]);
        $this->actingAs($admin)->get($offerUrl)->assertInertia(fn (Assert $page) => $page->where('missingRegistrations', 1));
        $this->post('/app/dashboard/admin/teaching/'.$offer->id.'/sync', ['reason' => self::REASON])->assertStatus(303);
        $this->post('/app/dashboard/admin/teaching/'.$offer->id.'/sync', ['reason' => self::REASON])->assertStatus(303);
        $this->assertDatabaseCount('academic_course_registrations', 1);
        $this->get($offerUrl)->assertInertia(fn (Assert $page) => $page->where('missingRegistrations', 0));
        $this->actingAs($student)->get($courseUrl)->assertOk();
        $this->get($courseListUrl)->assertInertia(fn (Assert $page) => $page->has('pedagogical_registration_pending', 0));
        $this->get($download)->assertForbidden();
        AccessRule::create(['academic_year_id' => $entry->academic_year_id, 'feature' => 'materials_download', 'mode' => 'open', 'is_active' => true]);
        $this->get($download)->assertDownload('teaching-test.pdf');
        AccessRule::create(['academic_year_id' => $entry->academic_year_id, 'feature' => 'assignments_submit', 'mode' => 'open', 'is_active' => true]);
        $assignment = $offer->resources()->create(['kind' => 'assignment', 'title' => 'Travail privé', 'is_published' => true]);
        $submit = '/app/dashboard/student/resources/'.$assignment->id.'/submit?academic='.$entry->id;
        $this->post($submit, ['body' => 'Première version privée.'])->assertSessionHasNoErrors();
        $this->post($submit, ['body' => 'Version suivante privée.'])->assertSessionHasNoErrors();
        $registration = CourseRegistration::sole();
        $this->actingAs($admin)->post('/app/dashboard/admin/teaching/registrations/'.$registration->id.'/withdraw', ['reason' => self::REASON])->assertStatus(303);
        $this->post('/app/dashboard/admin/teaching/'.$offer->id.'/sync', ['reason' => self::REASON])->assertStatus(303);
        $this->assertDatabaseCount('academic_course_registrations', 1);
        $this->assertNotNull($registration->fresh()->withdrawn_at);
        $this->get($offerUrl)->assertInertia(fn (Assert $page) => $page->where('missingRegistrations', 0));
        $this->actingAs($student)->get($download)->assertNotFound();
        $this->get($courseListUrl)->assertInertia(fn (Assert $page) => $page->has('pedagogical_registration_pending', 0));
        $this->post($submit, ['body' => 'Tentative après retrait.'])->assertNotFound();
        $this->assertDatabaseHas('academic_submissions', ['academic_enrollment_id' => $entry->id, 'academic_resource_id' => $assignment->id, 'version' => 2]);
        $this->assertDatabaseHas('academic_resources', ['id' => $resource->id]);
    }

    public function test_learning_library_filters_versioned_programs_within_the_staff_faculty(): void
    {
        config(['student.automatic_pedagogical_sync' => false]); // Manual mode stays available.
        [$admin, $student, $entry, $program, $course] = $context = $this->context();
        $offer = $this->offer($context);
        $library = '/app/dashboard/admin/teaching/resources';
        $this->actingAs($admin)->post($library.'/offerings/'.$offer->id, [
            'operation_key' => (string) Str::uuid(), 'title' => 'Lien de la maquette', 'kind' => 'online', 'url' => 'https://example.test/lecture',
        ])->assertStatus(303);
        $resource = $offer->resources()->sole();
        $this->post($library.'/'.$resource->id.'/publication', ['action' => 'publish', 'reason' => self::REASON, 'revision' => 1])->assertStatus(303);
        $this->get($library.'?program='.$program->id)->assertInertia(fn (Assert $page) => $page
            ->has('offers.data', 1)->where('offers.data.0.id', $offer->id)->has('resources.data', 1));
        $this->get($library.'?program='.($program->id + 1))->assertInertia(fn (Assert $page) => $page->has('offers.data', 0)->has('resources.data', 0));

        $outside = User::factory()->create();
        $outside->assignRole('admin');
        $outside->academicFaculties()->attach(DB::table('faculties')->insertGetId(['name' => 'Faculté externe', 'code' => 'EXT']));
        $this->actingAs($outside)->get($library.'?program='.$program->id)->assertInertia(fn (Assert $page) => $page->has('resources.data', 0));
        $this->get($library.'?resource='.$resource->id)->assertForbidden();

        $courseUrl = '/app/dashboard/student/courses/'.$course->id.'/online';
        $this->actingAs($student)->get($courseUrl)->assertNotFound();
        app(CourseRegistrationService::class)->sync($offer, $admin, self::REASON);
        $this->get($courseUrl)->assertInertia(fn (Assert $page) => $page
            ->where('course.title', 'EC historique')->has('resources', 1)->where('resources.0.id', $resource->id));
        $this->assertSame($entry->curriculum_version_id, $student->studentProfile->enrollments()->sole()->curriculum_version_id);
    }

    public function test_optional_course_prerequisite_uses_official_unit_results_or_explicit_derogation(): void
    {
        [$admin, $student, $entry, , $course, $version] = $ctx = $this->context(true, true);
        $unit = $version->units()->where('code', 'UE0')->sole();
        $offer = $this->offer($ctx, ['required_unit_id' => $unit->id]);
        $service = app(CourseRegistrationService::class);
        $this->invalid(fn () => $service->sync($offer, $admin, self::REASON), 'offering');
        $this->invalid(fn () => $service->register($offer, $entry, $admin, 'elective', self::REASON), 'academic_enrollment_id');
        $override = $service->register($offer, $entry, $admin, 'derogation', self::REASON);
        $service->withdraw($override, $admin, self::REASON);
        AcademicUnitResult::create(['academic_enrollment_id' => $entry->id, 'curriculum_unit_id' => $unit->id, 'score' => 14, 'validated' => true]);
        $repeat = $service->register($offer, $entry, $admin, 'repeat', self::REASON);
        $this->assertSame('repeat', $repeat->mode);
        $this->assertSame($repeat->id, $service->register($offer, $entry, $admin, 'repeat', self::REASON)->id);
        $this->assertDatabaseCount('academic_unit_results', 1);
        $this->assertDatabaseCount('academic_course_registrations', 2);
        $this->actingAs($student)->get('/app/dashboard/student/courses/'.$course->id)->assertOk();
    }

    public function test_other_version_of_same_course_does_not_grant_access_or_inherit_registration(): void
    {
        [$admin, $student, $entry, $program, $course, $version, , $units] = $ctx = $this->context();
        $old = $this->offer($ctx);
        $service = app(CourseRegistrationService::class);
        $service->sync($old, $admin, self::REASON);
        $units[0]['items'][0]['name'] = 'EC nouvelle cohorte';
        $new = $this->publishVersion($admin, $entry, $program, $units, 'V2', $version->id);
        $newItem = $new->units()->sole()->items()->sole();
        $newOffer = $this->offer($ctx, ['curriculum_item_id' => $newItem->id]);
        $this->invalid(fn () => $service->register($newOffer, $entry, $admin, 'mandatory', self::REASON), 'academic_enrollment_id');
        $this->assertSame([$old->id], app(AcademicAccessService::class)->offerings($entry->fresh())->pluck('id')->all());
        $this->actingAs($student)->get('/app/dashboard/student/courses/'.$course->id)->assertInertia(fn (Assert $page) => $page->where('course.title', 'EC historique')->where('organization.0.id', $old->id));
    }

    public function test_group_change_closes_old_registration_and_keeps_past_session_history(): void
    {
        config(['student.automatic_pedagogical_sync' => false]); // Manual mode stays available.
        [$admin, , $entry, $program] = $ctx = $this->context();
        $a = $this->group($entry, $program, 'A');
        $b = $this->group($entry, $program, 'B');
        $entry->update(['class_id' => $a->id]);
        $old = $this->offer($ctx, ['class_id' => $a->id]);
        $new = $this->offer($ctx, ['class_id' => $b->id]);
        $service = app(CourseRegistrationService::class);
        $service->sync($old, $admin, self::REASON);
        $this->invalid(fn () => $service->register($new, $entry, $admin, 'mandatory', self::REASON), 'academic_enrollment_id');
        $this->travel(2)->hours();
        $past = $old->sessions()->create(['starts_at' => now()->subHour()->utc(), 'ends_at' => now()->utc(), 'is_published' => true, 'room' => 'A']);
        $future = $old->sessions()->create(['starts_at' => now()->addDays(2)->utc(), 'ends_at' => now()->addDays(2)->addHour()->utc(), 'is_published' => true, 'room' => 'A']);
        app(AcademicEnrollmentService::class)->transition($entry, $admin, ['operation_key' => (string) Str::uuid(), 'enrollment_status' => 'confirmed', 'class_id' => $b->id, 'reason' => self::REASON]);
        $this->assertNotNull(CourseRegistration::where('academic_offering_id', $old->id)->sole()->withdrawn_at);
        $this->assertSame(1, $service->sync($new, $admin, self::REASON)['registered']);
        $access = app(AcademicAccessService::class);
        $this->assertSame([$new->id], $access->offerings($entry->fresh())->pluck('id')->all());
        $this->assertTrue($access->sessions($entry->fresh())->whereKey($past->id)->exists());
        $this->assertFalse($access->sessions($entry->fresh())->whereKey($future->id)->exists());
        $this->assertTrue(app(CourseAudience::class)->roster($old, $past->starts_at)->whereKey($entry->id)->exists());
        $this->assertFalse(app(CourseAudience::class)->roster($old, $future->starts_at)->whereKey($entry->id)->exists());
    }

    public function test_team_history_keeps_original_teacher_and_assistants_block_overlapping_sessions(): void
    {
        [$admin, , $entry, $program] = $ctx = $this->context();
        $a = $this->offer($ctx, ['class_id' => $this->group($entry, $program, 'A')->id]);
        $b = $this->offer($ctx, ['class_id' => $this->group($entry, $program, 'B')->id]);
        $assistant = $this->teacher();
        $this->assign($a, $admin, $assistant, 'assistant');
        $this->assign($b, $admin, $assistant, 'assistant');
        $s = app(ScheduleService::class);
        $s->save(['academic_offering_id' => $a->id, 'starts_at' => '2026-11-14T08:00', 'ends_at' => '2026-11-14T10:00', 'room' => 'A'], $admin->id);
        $this->invalid(fn () => $s->save(['academic_offering_id' => $b->id, 'starts_at' => '2026-11-14T08:00', 'ends_at' => '2026-11-14T10:00', 'room' => 'B'], $admin->id), 'starts_at');
        $original = $a->professor;
        $replacement = $this->teacher();
        $this->travel(2)->days();
        $this->assign($a, $admin, $replacement, 'lead');
        $this->assertSame($original->full_name, TeachingTeam::leadNameAt($a->fresh(), now()->subDay()));
        $this->assertSame($replacement->full_name, TeachingTeam::leadNameAt($a->fresh(), now()->addDay()));
        $this->assertDatabaseCount('academic_sessions', 1);
        $this->assertSame(2, $a->assignments()->where('role', 'lead')->count());
        $this->assertNotNull($a->assignments()->where('professor_id', $original->id)->sole()->ends_at);
    }

    public function test_teacher_workspace_is_scoped_and_assistant_cannot_publish_or_see_roster(): void
    {
        [$admin, , $entry, $program] = $ctx = $this->context();
        $a = $this->offer($ctx, ['class_id' => $this->group($entry, $program, 'A')->id]);
        $b = $this->offer($ctx, ['class_id' => $this->group($entry, $program, 'B')->id]);
        $lead = User::factory()->create();
        $lead->assignRole(Role::findOrCreate('professor', 'web'));
        foreach (['manage courses', 'manage students'] as $permission) {
            $lead->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $helper = User::factory()->create();
        $helper->assignRole('professor');
        $helper->givePermissionTo(['manage courses', 'manage students']);
        $assistant = $this->teacher();
        $this->assign($a, $admin, $assistant, 'assistant');
        $viceDean = User::factory()->create();
        $viceDean->assignRole('vice-dean');
        $viceDean->academicFaculties()->attach($entry->level->faculty_id);
        $profileUrl = '/app/dashboard/admin/professors/'.$a->professor_id;
        $linkRequest = ['email' => $lead->email, 'reason' => self::REASON];
        $this->actingAs($viceDean)->get($profileUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->where('canLinkAccount', false));
        $this->post($profileUrl.'/account', $linkRequest)->assertForbidden();
        $this->assertNull($a->professor->fresh()->user_id);
        $this->actingAs($admin)->post($profileUrl.'/account', $linkRequest)->assertStatus(303);
        $this->assertEquals($lead->id, $a->professor->fresh()->user_id);
        $this->post('/app/dashboard/admin/professors/'.$assistant->id.'/account', ['email' => $helper->email, 'reason' => self::REASON])->assertStatus(303);
        Professor::whereKey([$a->professor_id, $assistant->id])->update(['photo' => 'professors/test-portrait.png']);
        $this->actingAs($lead)->get('/app/dashboard/teacher?offering='.$a->id)->assertInertia(fn (Assert $p) => $p->component('dashboard/teaching/Teacher')
            ->has('offerings.data', 1)->where('courseTab', 'overview')->where('selected.id', $a->id)->where('canPublish', true)
            ->where('offerings.data.0.credits', '3.00')->where('students', null));
        $this->get('/app/dashboard/teacher?offering='.$b->id)->assertNotFound();
        $this->post('/app/dashboard/teacher/'.$a->id.'/links', ['title' => 'Support validé', 'url' => 'https://example.test/support'])->assertStatus(303);
        $this->actingAs($helper)->get('/app/dashboard/teacher?offering='.$a->id)->assertInertia(fn (Assert $p) => $p->where('students', null)->where('canPublish', false));
        $this->post('/app/dashboard/teacher/'.$a->id.'/links', ['title' => 'Interdit', 'url' => 'https://example.test/interdit'])->assertForbidden();
        $this->assertDatabaseCount('academic_resources', 1);
    }

    public function test_archive_preserves_activities_and_scoped_staff_cannot_mutate_other_faculty(): void
    {
        [$admin, , $entry] = $ctx = $this->context();
        $offer = $this->offer($ctx);
        $offer->resources()->create(['kind' => 'material', 'title' => 'Historique', 'is_published' => true]);
        app(CourseRegistrationService::class)->sync($offer, $admin, self::REASON);
        $outsider = User::factory()->create();
        $outsider->assignRole('admin');
        $faculty = DB::table('faculties')->insertGetId(['name' => 'Autre faculté', 'code' => 'AUTRE']);
        $outsider->academicFaculties()->attach($faculty);
        $this->actingAs($outsider)->post('/app/dashboard/admin/teaching/'.$offer->id.'/status', ['action' => 'archive', 'reason' => self::REASON])->assertForbidden();
        $this->get('/app/dashboard/admin/teaching?offering='.$offer->id)->assertNotFound();
        $this->actingAs($admin)->post('/app/dashboard/admin/teaching/'.$offer->id.'/status', ['action' => 'archive', 'reason' => self::REASON])->assertStatus(303);
        $this->assertNotNull($offer->fresh()->archived_at);
        $this->assertDatabaseCount('academic_resources', 1);
        $this->assertDatabaseCount('academic_course_registrations', 1);
        $this->invalid(fn () => app(CourseRegistrationService::class)->sync($offer, $admin, self::REASON), 'offering');
        $this->invalid(fn () => $offer->delete(), 'offering');
        $this->assertSame([$offer->id], app(AcademicAccessService::class)->offerings($entry)->pluck('id')->all());
    }

    public function test_legacy_audit_reports_ambiguity_without_rewriting_any_offering(): void
    {
        [$admin, , $entry, $program, $course, $version, , $units] = $ctx = $this->context();
        $legacy = AcademicOffering::create(['course_id' => $course->id, 'level_id' => $entry->level_id, 'academic_year_id' => $entry->academic_year_id, 'is_published' => true]);
        $this->publishVersion($admin, $entry, $program, $units, 'V2', $version->id);
        $before = $legacy->fresh()->getAttributes();
        $this->artisan('academic:teaching-audit', ['--year' => (string) $entry->academic_year_id, '--details' => true])->expectsOutputToContain('ambigu: 1')->assertSuccessful();
        $this->assertSame($before, $legacy->fresh()->getAttributes());
        $this->invalid(fn () => $this->offer($ctx, ['curriculum_item_id' => CurriculumVersion::where('code', 'V2')->sole()->units()->sole()->items()->sole()->id], false), 'curriculum_item_id');
    }

    public function test_each_group_of_a_course_is_calculated_from_its_own_assessments(): void
    {
        config(['student.automatic_pedagogical_sync' => false]);
        [$manager, , $entry, $program, , $version, $item] = $context = $this->context();
        Permission::findOrCreate('manage academic results', 'web');
        $manager->givePermissionTo('manage academic results');
        $user = User::factory()->create();
        $user->assignRole('student');
        $application = \App\Models\Enrollment::create(['student_id' => $user->id, 'level_id' => $entry->level_id, 'academic_year_id' => $entry->academic_year_id, 'status' => 'validated']);
        $profile = \App\Models\Student\StudentProfile::create(['user_id' => $user->id, 'student_status' => 'active']);
        $peer = AcademicEnrollment::forceCreate(['student_profile_id' => $profile->id, 'application_id' => $application->id, 'level_id' => $entry->level_id,
            'academic_year_id' => $entry->academic_year_id, 'enrollment_status' => 'confirmed', 'currency' => 'USD', 'curriculum_version_id' => $version->id]);
        $weights = [];
        $registrations = [];
        foreach ([['A', $entry, 1600], ['B', $peer, 1000]] as [$name, $member, $score]) {
            $group = $this->group($entry, $program, $name);
            $member->update(['class_id' => $group->id]);
            $offer = $this->offer($context, ['class_id' => $group->id]);
            app(CourseRegistrationService::class)->sync($offer, $manager, self::REASON);
            $registrations[$name] = $offer->registrations()->sole();
            foreach ([4000 => $score, 6000 => $score] as $weight => $points) {
                $resource = $offer->resources()->create(['kind' => 'evaluation', 'title' => 'Épreuve '.$name.' '.$weight, 'is_published' => true]);
                $assessment = $resource->assessment()->create(['category' => 'exam', 'session_code' => 'ordinaire', 'modality' => 'in_person',
                    'state' => 'closed', 'maximum_points' => 2000, 'attempt_limit' => 1, 'closed_at' => now()]);
                $assessment->records()->create(['academic_enrollment_id' => $member->id, 'academic_course_registration_id' => $registrations[$name]->id,
                    'participation' => 'present', 'correction_state' => 'finalized', 'points' => $points]);
                app(AssessmentCorrections::class)->batch($resource, $manager, ['revision' => 1, 'action' => 'validate', 'reason' => self::REASON]);
                $weights[$assessment->id] = $weight;
            }
        }
        $configuration = [
            'scale' => 2000, 'precision' => 2, 'rounding' => 'half_up', 'weighting' => 'coefficients',
            'ec_pass' => 1000, 'ue_pass' => 1000, 'compensation' => 'none', 'credit_label' => 'crédits', 'allow_equivalence' => false, 'appeal_days' => 7, 'quorum' => 2,
            'decisions' => ['verified' => ['label' => 'Validé', 'permits_incomplete' => false, 'permits_eliminatory' => false, 'progression' => 'same']],
            'items' => [$item->id => $weights],
        ];
        $rule = fn (array $items) => app(\App\Modules\Results\Application\ResultRules::class)->create($version, $manager, ['level_id' => $entry->level_id,
            'code' => 'R'.Str::random(4), 'session_code' => 'ordinaire', 'effective_on' => '2026-10-01', 'reference' => 'Règlement de test', 'configuration' => array_replace($configuration, ['items' => [$item->id => $items]])]);
        try {
            $rule(array_map(fn ($weight) => intdiv($weight, 2), $weights));
            $this->fail('Des poids partagés entre les groupes auraient dû être refusés.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('(A) : les poids totalisent 50 %', $error->errors()['configuration'][0]);
        }
        $approved = $rule($weights);
        $inputs = app(\App\Modules\Results\Application\ResultInputs::class);
        $calculate = fn () => $inputs->calculate($approved, $inputs->units($approved), AcademicEnrollment::with('profile.user')->whereKey([$entry->id, $peer->id])->get(), []);
        $results = $calculate();
        $this->assertSame(['16.00', []], [$results[$entry->id]['annual'], $results[$entry->id]['anomalies']]);
        $this->assertSame(['10.00', []], [$results[$peer->id]['annual'], $results[$peer->id]['anomalies']]);
        $this->assertCount(2, $results[$entry->id]['units'][0]['items'][0]['sources']);

        // A missing grade in one's own group stays an incomplete file, whatever the other group did.
        \App\Models\Student\AssessmentRecord::where('academic_enrollment_id', $peer->id)->orderBy('id')->first()->update(['revision' => 99]);
        $results = $calculate();
        $this->assertSame('16.00', $results[$entry->id]['annual']);
        $this->assertNull($results[$peer->id]['annual']);
        $this->assertNotSame([], $results[$peer->id]['anomalies']);
    }
}
