<?php

namespace Tests\Feature;

use App\Mail\EnrollmentSubmitted;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ProfessorInvitationNotice;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\StaffInvitation;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** Les emails transactionnels passent par la file d'attente : aucune page n'attend le serveur SMTP. */
class QueuedEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_transactional_emails_are_queued_and_links_with_tokens_are_encrypted(): void
    {
        foreach ([QueuedVerifyEmail::class, QueuedResetPassword::class, StaffInvitation::class, ProfessorInvitationNotice::class, EnrollmentSubmitted::class] as $class) {
            $this->assertTrue(is_subclass_of($class, ShouldQueue::class), $class);
        }
        foreach ([QueuedResetPassword::class, StaffInvitation::class, ProfessorInvitationNotice::class] as $class) {
            $this->assertTrue(is_subclass_of($class, ShouldBeEncrypted::class), $class);
        }
    }

    public function test_registration_and_password_reset_only_queue_jobs_without_contacting_smtp(): void
    {
        $this->seed(RolePermissionSeeder::class);
        config([
            'queue.default' => 'database',
            'mail.default' => 'unreachable',
            'mail.mailers.unreachable' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2],
        ]);

        $this->post('/app/register', [
            'first_name' => 'Test', 'last_name' => 'User', 'gender' => 'other', 'nationality_code' => 'CD',
            'email' => 'file@example.com', 'password' => 'Recette2026', 'password_confirmation' => 'Recette2026',
        ])->assertRedirect(route('dashboard.index', absolute: false));
        $this->assertAuthenticated();
        $this->assertSame(1, DB::table('jobs')->count());
        $this->assertStringContainsString('QueuedVerifyEmail', DB::table('jobs')->value('payload'));

        auth()->logout();
        $this->post('/app/forgot-password', ['email' => 'file@example.com'])->assertSessionHasNoErrors();
        $reset = DB::table('jobs')->latest('id')->value('payload');
        $this->assertStringContainsString('QueuedResetPassword', $reset);
        // Le jeton de réinitialisation n'apparaît jamais en clair dans la table des jobs.
        $this->assertStringNotContainsString('s:5:"token"', $reset);
        $this->assertStringNotContainsString('O:', json_decode($reset, true)['data']['command']);
    }

    public function test_the_worker_records_the_real_delivery_outcome_in_the_enrollment_history(): void
    {
        config(['mail.default' => 'array']);
        $user = new User;
        $user->forceFill(['first_name' => 'Alice', 'last_name' => 'Mukendi', 'email' => 'alice@example.test', 'password' => 'password'])->save();
        $faculty = DB::table('faculties')->insertGetId(['name' => 'Droit', 'code' => 'DR']);
        $level = DB::table('levels')->insertGetId(['faculty_id' => $faculty, 'title' => 'Licence en droit', 'code' => 'L1']);
        $year = DB::table('academic_years')->insertGetId(['title' => '2026-2027', 'start_date' => '2026-10-01', 'end_date' => '2027-09-30']);
        $enrollment = Enrollment::create(['student_id' => $user->id, 'level_id' => $level, 'academic_year_id' => $year, 'status' => 'submitted']);

        Mail::to($user->email)->send(new EnrollmentSubmitted($enrollment));
        $this->assertTrue($enrollment->events()->where('event', 'email_sent')->where('payload->notification', 'submitted')->exists());

        (new EnrollmentSubmitted($enrollment))->failed(new RuntimeException('SMTP indisponible'));
        $this->assertTrue($enrollment->events()->where('event', 'email_failed')->where('payload->notification', 'submitted')->exists());
    }
}
