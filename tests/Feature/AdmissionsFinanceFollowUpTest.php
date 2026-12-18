<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\EnrollmentDocument;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\FinanceTariff;
use App\Models\Student\StudentPaymentProof;
use App\Models\User;
use App\Modules\AcademicYear\Application\UseCases\CloseAcademicYear;
use App\Modules\Student\Application\Services\AnnualEnrollmentClosure;
use App\Modules\Student\Application\Services\StudentPaymentProofs;
use App\Notifications\AdmissionStatusNotice;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\StaffActionNotice;
use App\Support\PublicTariffs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStudentContext;
use Tests\TestCase;

final class AdmissionsFinanceFollowUpTest extends TestCase
{
    use CreatesStudentContext, RefreshDatabase;

    private function finance(?int $faculty = null): User
    {
        $agent = User::factory()->create();
        $agent->assignRole(Role::findOrCreate('admin', 'web'));
        $agent->givePermissionTo(Permission::findOrCreate('manage academic finance', 'web'));
        if ($faculty) {
            $agent->academicFaculties()->attach($faculty);
        }

        return $agent;
    }

    private function proof(User $student, AcademicEnrollment $entry): StudentPaymentProof
    {
        Storage::fake('local');
        $entry->obligations()->create(['kind' => 'tuition', 'title' => 'Première tranche', 'installment' => 1, 'amount_cents' => 10000, 'currency' => 'USD', 'due_at' => '2027-01-15']);

        return app(StudentPaymentProofs::class)->submit($entry, $student, [
            'kind' => 'tuition', 'amount' => '50', 'method' => 'bank_transfer', 'reference' => 'BORD-1',
        ], UploadedFile::fake()->create('bordereau.pdf', 2, 'application/pdf'));
    }

    public function test_the_student_is_told_why_a_proof_is_refused_and_only_the_right_agents_are_warned(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $agent = $this->finance($entry->level->faculty_id);
        $institution = $this->finance();
        $elsewhere = $this->finance(Faculty::create(['name' => 'Autre', 'code' => 'AUT', 'is_active' => true])->id);
        $inactive = $this->finance();
        $inactive->forceFill(['deactivated_at' => now()])->save();
        $proof = $this->proof($student, $entry);
        foreach ([[$agent, 1], [$institution, 1], [$elsewhere, 0], [$inactive, 0]] as [$user, $expected]) {
            $this->assertSame($expected, $user->notifications()->where('type', StaffActionNotice::class)->count());
        }
        $notice = $agent->notifications()->sole();
        $this->actingAs($agent)->get(route('dashboard.admin.finance.proofs.index'))->assertInertia(fn (Assert $page) => $page
            ->where('adminNotifications.unread_count', 1)->where('adminNotifications.items.0.kind', 'staff')
            ->where('adminNotifications.items.0.title', 'Un justificatif de paiement est à vérifier'));
        $this->post(route('dashboard.admin.notifications.open', $notice->id))->assertStatus(303)->assertRedirect(route('dashboard.admin.finance.proofs.index'));
        $this->assertNotNull($notice->fresh()->read_at);
        $this->actingAs($elsewhere)->post(route('dashboard.admin.notifications.open', $notice->id))->assertNotFound();

        \Illuminate\Support\Facades\Mail::fake();
        $this->actingAs($agent)->post(route('dashboard.admin.finance.proofs.review', $proof), ['decision' => 'reject', 'reason' => 'La référence sur le justificatif est illisible.'])->assertSessionHasNoErrors();
        $refusal = $student->notifications()->where('type', FinancialOperationNotice::class)->sole();
        $this->assertSame('proof_rejected', $refusal->data['status']);
        $this->assertSame('La référence sur le justificatif est illisible.', $refusal->data['comment']);
        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\StudentUpdate::class, fn ($mail) => $mail->kind === 'proof_rejected'
            && $mail->hasTo($student->email) && $mail->context['Motif'] === 'La référence sur le justificatif est illisible.');
        $this->actingAs($student)->post(route('dashboard.notifications.open', $refusal->id))
            ->assertRedirect(route('dashboard.student.index', ['section' => 'transactions', 'academic' => $entry->id]));
    }

    public function test_dual_control_warns_the_second_agent_only(): void
    {
        config(['finance.dual_control' => true]);
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $proof = $this->proof($student, $entry);
        $first = $this->finance();
        $second = $this->finance();
        app(StudentPaymentProofs::class)->review($proof, $first, 'approve', 'Versement rapproché avec le relevé bancaire.');
        $this->assertSame('pending', $proof->fresh()->payment->status);
        $this->assertSame(0, $first->notifications()->count());
        $this->assertSame('Un versement attend un second contrôle', $second->notifications()->sole()->data['title']);
        $this->assertSame(0, $student->notifications()->count());
    }

    public function test_a_forged_staff_notice_never_leaves_the_dashboard(): void
    {
        $agent = $this->finance();
        $agent->notify(new StaffActionNotice('Intervention', 'X', 'https://exemple.test/'));
        $this->actingAs($agent)->post(route('dashboard.admin.notifications.open', $agent->notifications()->sole()->id))->assertNotFound();
    }

    public function test_the_candidate_receives_the_refusal_and_its_reason_in_the_space(): void
    {
        Mail::fake();
        [$admin, $candidate, $entry] = $this->application('pending');
        $this->actingAs($admin)->post('/app/dashboard/admin/enrollments/'.$entry->id.'/reject', ['reason' => 'Le diplôme présenté n’est pas reconnu.'])->assertSessionHasNoErrors();
        $notice = $candidate->notifications()->where('type', AdmissionStatusNotice::class)->sole();
        $this->assertSame('Le diplôme présenté n’est pas reconnu.', $notice->data['comment']);
        $this->actingAs($candidate)->get('/app/dashboard/enrollments')->assertInertia(fn (Assert $page) => $page
            ->where('studentNotifications.items.0.kind', 'application')->where('studentNotifications.items.0.status', 'rejected'));
        $this->post(route('dashboard.notifications.open', $notice->id))->assertRedirect('/app/dashboard/enrollments/'.$entry->uuid);
    }

    public function test_a_draft_names_the_missing_documents(): void
    {
        [, $candidate, $entry] = $this->application('draft');
        foreach (['Diplôme d’État', 'Attestation de naissance'] as $title) {
            DB::table('admission_conditions')->insert(['faculty_id' => $entry->level->faculty_id, 'level_id' => $entry->level_id,
                'title' => $title, 'section' => 'academic_info', 'is_required' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        EnrollmentDocument::create(['enrollment_id' => $entry->id, 'type' => 'document', 'key' => 'diplome_detat', 'disk' => 'local', 'path' => 'd.pdf', 'filename' => 'd.pdf', 'mime' => 'application/pdf', 'size_bytes' => 2, 'sha256' => hash('sha256', 'd')]);
        $this->actingAs($candidate)->get('/app/dashboard/enrollments/'.$entry->uuid)->assertInertia(fn (Assert $page) => $page
            ->where('enrollment.missing_documents', ['Attestation de naissance']));
        $entry->update(['status' => 'submitted']);
        $this->get('/app/dashboard/enrollments/'.$entry->uuid)->assertInertia(fn (Assert $page) => $page->where('enrollment.missing_documents', []));
    }

    public function test_a_draft_that_cannot_be_saved_is_reported_without_exposing_the_cause(): void
    {
        [, $candidate] = $this->application('draft');
        $reported = Exceptions::fake();
        Enrollment::saving(fn () => throw new RuntimeException('SQLSTATE[HY000] secret'));
        $this->actingAs($candidate)->postJson(route('dashboard.enrollments.save-progress'), ['last_step' => 1, 'form_snapshot' => ['name' => 'Aline']])
            ->assertUnprocessable()->assertJsonMissing(['secret'])->assertJsonPath('message', 'Impossible de sauvegarder le dossier. Réessayez.');
        $reported->assertReported(RuntimeException::class);
    }

    public function test_the_closure_names_every_open_situation_and_passes_once_they_are_settled(): void
    {
        Storage::fake('local');
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        $year = $entry->academicYear;
        $admin = $this->finance();
        $admin->givePermissionTo(Permission::findOrCreate('manage academic access', 'web'));
        $proof = $this->proof($student, $entry);
        $open = Enrollment::create(['student_id' => User::factory()->create()->id, 'level_id' => $entry->level_id, 'academic_year_id' => $year->id, 'status' => 'submitted']);
        Enrollment::create(['student_id' => User::factory()->create()->id, 'level_id' => $entry->level_id, 'academic_year_id' => $year->id, 'status' => 'validated']);
        Enrollment::create(['student_id' => User::factory()->create()->id, 'level_id' => $entry->level_id, 'academic_year_id' => $year->id, 'status' => 'draft']);

        $report = app(AnnualEnrollmentClosure::class)->report($year->id);
        $this->assertSame(['applications_submitted', 'enrollments', 'payment_proofs'], array_column($report['blockers'], 'key'));
        $this->assertSame([$open->reference], $report['blockers'][0]['samples']);
        $this->assertSame(1, $report['drafts']);
        $this->assertSame(1, $report['not_enrolled']);
        $this->assertFalse($report['can_close']);
        try {
            app(CloseAcademicYear::class)->execute($year->id, $admin->id, 'Clôture administrative vérifiée.');
            $this->fail('La clôture aurait dû être refusée.');
        } catch (\DomainException $error) {
            $this->assertStringContainsString('candidature(s) transmise(s)', $error->getMessage());
            $this->assertStringContainsString('justificatif(s) de paiement', $error->getMessage());
        }
        $this->assertSame('open', $year->fresh()->status);
        $this->actingAs($admin)->get(route('dashboard.admin.student-academic.closure', ['year' => $year->id]))
            ->assertInertia(fn (Assert $page) => $page->has('report.blockers', 3));

        $open->update(['status' => 'rejected']);
        $proof->update(['status' => 'rejected']);
        $entry->update(['enrollment_status' => 'completed']);
        app(CloseAcademicYear::class)->execute($year->id, $admin->id, 'Clôture administrative vérifiée.');
        $this->assertSame('closed', $year->fresh()->status);
    }

    public function test_public_tariffs_come_from_the_active_tariff_and_show_nothing_otherwise(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        Faculty::whereKey($entry->level->faculty_id)->update(['is_active' => true]);
        Level::whereKey($entry->level_id)->update(['is_active' => true]);
        $tuition = fn () => app(PublicTariffs::class)->admission()['faculties'][0]['levels'][0]['tuition']['national'];
        $this->assertNull($tuition());
        $tariff = fn (int $version, string $status, int $amount) => FinanceTariff::create([
            'scope_key' => str_repeat('a', 64), 'version' => $version, 'academic_year_id' => $entry->academic_year_id, 'level_id' => $entry->level_id,
            'category' => 'national', 'kind' => 'tuition', 'title' => 'Frais académiques', 'currency' => 'USD', 'valid_from' => '2026-01-01', 'status' => $status,
            'schedule' => [['title' => 'T1', 'amount_cents' => $amount], ['title' => 'T2', 'amount_cents' => $amount]], 'reason' => 'Barème de test.', 'created_by' => $student->id,
        ]);
        $tariff(1, 'draft', 99900);
        $tariff(2, 'archived', 88800);
        $this->assertNull($tuition());
        $tariff(3, 'active', 41200);
        $this->assertSame(['tranches_cents' => [41200, 41200], 'total_cents' => 82400, 'currency' => 'USD'], $tuition());
        AcademicYear::query()->update(['status' => 'closed']);
        $this->assertNull($tuition());
    }

    public function test_an_archived_course_disappears_from_the_public_program(): void
    {
        $student = $this->studentContext();
        $entry = $student->studentProfile->enrollments()->sole();
        Faculty::whereKey($entry->level->faculty_id)->update(['is_active' => true]);
        Level::whereKey($entry->level_id)->update(['is_active' => true]);
        foreach (['active' => 'Anatomie', 'archived' => 'Ancien cours'] as $status => $title) {
            DB::table('courses')->insert(['level_id' => $entry->level_id, 'title' => $title, 'code' => strtoupper($status), 'catalog_status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->get('/course/'.$entry->level_id)->assertOk()->assertSee('Anatomie')->assertDontSee('Ancien cours');
    }

    private function application(string $status): array
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $admin->givePermissionTo(Permission::findOrCreate('manage academic access', 'web'));
        $candidate = User::factory()->create();
        $faculty = Faculty::create(['name' => 'Droit', 'code' => 'DR', 'is_active' => true]);
        $level = Level::create(['faculty_id' => $faculty->id, 'title' => 'Licence 1', 'code' => 'L1', 'is_active' => true]);
        $year = AcademicYear::create(['title' => '2026-2027', 'start_date' => '2026-10-01', 'end_date' => '2027-09-30', 'status' => 'open']);

        return [$admin, $candidate, Enrollment::create(['student_id' => $candidate->id, 'level_id' => $level->id, 'academic_year_id' => $year->id, 'status' => $status])];
    }
}
