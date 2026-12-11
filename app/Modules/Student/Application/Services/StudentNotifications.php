<?php

namespace App\Modules\Student\Application\Services;

use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\AcademicAssessmentNotice;
use App\Notifications\AcademicEnrollmentChanged;
use App\Notifications\AcademicScheduleNotice;
use App\Notifications\EnrollmentDocumentReviewed;
use App\Notifications\EnrollmentDocumentReplacement;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\LearningContentNotice;
use App\Notifications\OfficialDocumentNotice;
use App\Notifications\OfficialResultNotice;
use App\Notifications\AdmissionStatusNotice;
use App\Notifications\StaffActionNotice;
use App\Notifications\StudentAdmissionActivated;
use App\Notifications\StudentAppointmentNotice;
use App\Notifications\StudentRequestAnswered;
use App\Notifications\TeacherAnnouncementNotice;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

final class StudentNotifications
{
    /** Permissions whose holders receive internal notices. */
    public const STAFF_PERMISSIONS = ['manage academic access', 'manage academic finance', 'manage academic results', 'publish official results', 'deliberate academic results'];

    private const KINDS = [
        EnrollmentDocumentReviewed::class => 'document',
        StudentAdmissionActivated::class => 'admission',
        AcademicEnrollmentChanged::class => 'enrollment',
        FinancialOperationNotice::class => 'finance',
        AcademicScheduleNotice::class => 'schedule',
        LearningContentNotice::class => 'learning',
        AcademicAssessmentNotice::class => 'assessment',
        OfficialResultNotice::class => 'results',
        OfficialDocumentNotice::class => 'official_document',
        StudentAppointmentNotice::class => 'student_request',
        StudentRequestAnswered::class => 'student_request',
        TeacherAnnouncementNotice::class => 'announcement',
        \App\Notifications\PromotionMessage::class => 'announcement',
        StaffActionNotice::class => 'staff',
        AdmissionStatusNotice::class => 'application',
    ];

    public function forAdmissionsStaff(User $user): MorphMany
    {
        abort_unless($user->canAny(self::STAFF_PERMISSIONS), 403);
        if (! $user->can('manage academic access')) {
            return $user->notifications()->where('type', StaffActionNotice::class);
        }
        $query = $user->notifications()->whereIn('type', [EnrollmentDocumentReplacement::class, AcademicScheduleNotice::class, StaffActionNotice::class]);
        if ($user->academicFaculties()->exists()) {
            $enrollmentId = $this->dataField($query, 'enrollment_id');
            $driver = $query->getRelated()->getConnection()->getDriverName();
            $textType = in_array($driver, ['mysql', 'mariadb'], true) ? 'CHAR' : 'VARCHAR';
            $visible = AcademicStaffScope::apply(Enrollment::query(), $user)->selectRaw("CAST(enrollments.id AS $textType)");
            $query->where(fn ($notice) => $notice->whereIn('type', [AcademicScheduleNotice::class, StaffActionNotice::class])
                ->orWhereIn(DB::raw("CAST($enrollmentId AS $textType)"), $visible));
        }

        return $query;
    }

    /**
     * Pastille de l'icône de l'app : notifications non lues que l'utilisateur retrouve dans une cloche
     * (étudiant, enseignant ou personnel). Même valeur dans l'app ouverte et dans chaque push.
     */
    public function badgeCount(User $user): int
    {
        return $user->unreadNotifications()
            ->whereIn('type', [...array_keys(self::KINDS), EnrollmentDocumentReplacement::class, StaffActionNotice::class])
            ->count();
    }

    public function summary(User $user, bool $teacherOnly = false): array
    {
        $notifications = $this->query($user, $teacherOnly);

        return [
            'unread_count' => (clone $notifications)->whereNull('read_at')->count(),
            'items' => $notifications->orderByRaw('read_at IS NOT NULL')->orderByDesc('id')
                ->limit(15)->get()->map($this->present(...)),
        ];
    }

    public function inbox(User $user, ?int $academicId, string $filter): array
    {
        $notifications = $this->query($user);
        $parameters = $academicId === null ? [] : ['academic' => $academicId];
        $unreadParameters = $parameters + ['filter' => 'unread'];
        $viewParameters = $filter === 'unread' ? $unreadParameters : $parameters;
        $unreadCount = (clone $notifications)->whereNull('read_at')->count();

        return [
            'filter' => $filter,
            'unread_count' => $unreadCount,
            'items' => $notifications->when($filter === 'unread', fn ($query) => $query->whereNull('read_at'))
                ->orderByDesc('id')->paginate(15, ['*'], 'notifications_page')
                ->appends($viewParameters)->through($this->present(...)),
            'index_url' => route('dashboard.student.notifications.index', $parameters, false),
            'unread_url' => route('dashboard.student.notifications.index', $unreadParameters, false),
            'read_all_url' => route('dashboard.notifications.read-all', ['inbox' => 1] + $viewParameters, false),
        ];
    }

    public function find(User $user, string $notification): DatabaseNotification
    {
        return $this->query($user)->findOrFail($notification);
    }

    public function readAll(User $user, bool $teacherOnly = false): void
    {
        $this->query($user, $teacherOnly)->whereNull('read_at')->update(['read_at' => now()]);
    }

    private function query(User $user, bool $teacherOnly = false): MorphMany
    {
        $query = $user->notifications()->whereIn('type', array_keys(self::KINDS));
        if ($teacherOnly) {
            $query->where(fn ($notices) => $notices->where('type', StaffActionNotice::class)
                ->orWhere(fn ($schedule) => $schedule->where('type', AcademicScheduleNotice::class)
                    ->whereNull(DB::raw($this->dataField($query, 'academic_enrollment_id')))
                    ->whereNotNull(DB::raw($this->dataField($query, 'offering_id')))));
        }

        return $query;
    }

    private function dataField(MorphMany $query, string $field): string
    {
        // Notification payloads are JSON encoded in a text column.
        return $query->getRelated()->getConnection()->getDriverName() === 'pgsql'
            ? "CAST(\"data\" AS JSONB)->>'".$field."'"
            : $query->getBaseQuery()->getGrammar()->wrap('data->'.$field);
    }

    /** Jamais d'identifiant technique (UUID) sous les yeux de l'étudiant. */
    private function readableReference(array $data): string
    {
        $reference = $data['reference'] ?? null;
        if (! is_string($reference) || $reference === '' || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-/i', $reference)) {
            return ! empty($data['progression']) ? 'Passage en année supérieure' : 'Inscription académique';
        }

        return $reference;
    }

    private function present(DatabaseNotification $notice): array
    {
        return [
            'id' => $notice->id,
            'reference' => $this->readableReference($notice->data),
            'filename' => $notice->data['filename'] ?? '',
            'kind' => self::KINDS[$notice->type],
            'title' => in_array(self::KINDS[$notice->type], ['announcement', 'staff'], true) ? ($notice->data['title'] ?? null) : null,
            'status' => $notice->data['status'] ?? null,
            'version' => $notice->data['version'] ?? null,
            'verdict' => $notice->data['verdict'] ?? null,
            'comment' => $notice->data['comment'] ?? null,
            'created_at' => $notice->created_at->toISOString(),
            'read_at' => $notice->read_at?->toISOString(),
            'open_url' => route('dashboard.notifications.open', $notice->id),
        ];
    }
}
