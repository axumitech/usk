<?php

namespace App\Modules\Student\Application\Services;

use App\Models\AcademicYear;
use App\Models\Classes;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Models\User;
use App\Modules\Teaching\Application\Services\CourseRegistrationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Keeps the group and the compulsory courses of a confirmed student aligned. Every call is idempotent. */
final class PedagogicalAutomation
{
    public static function enabled(): bool
    {
        return (bool) config('student.automatic_pedagogical_sync', true);
    }

    /** @return array{group: bool, registered: int} */
    public function forEnrollment(AcademicEnrollment $entry, ?User $actor, string $reason): array
    {
        $summary = ['group' => false, 'registered' => 0];
        if (! self::enabled()) {
            return $summary;
        }

        return DB::transaction(function () use ($entry, $actor, $reason, $summary) {
            AcademicYear::orderBy('id')->lockForUpdate()->firstOrFail();
            $entry = AcademicEnrollment::with(['profile.user', 'academicYear', 'level.faculty', 'promotion', 'admissionCohort', 'curriculumVersion'])
                ->lockForUpdate()->findOrFail($entry->id);
            if ($entry->enrollment_status !== 'confirmed' || $entry->academicYear->status !== 'open' || $entry->profile->student_status !== 'active') {
                return $summary;
            }
            // Payment callbacks have no operator: the student whose file is confirmed is then the traced actor.
            $actor ??= $entry->profile->user;
            // A program owned by one department leaves nothing to choose: its department is the student's.
            $department = $entry->academic_department_id === null ? app(DepartmentOrientation::class)->imposed($entry) : null;
            if ($department !== null) {
                app(AcademicEnrollmentService::class)->recordContext($entry, $actor, ['academic_department_id' => $department],
                    'Département propre au programme : rattachement automatique.', notify: false);
            }
            $groups = $entry->class_id === null ? $this->groups($entry) : collect();
            if ($groups->count() === 1) {
                app(AcademicEnrollmentService::class)->recordContext($entry, $actor,
                    ['class_id' => $groups->first()->id, 'academic_promotion_id' => $groups->first()->academic_promotion_id],
                    'Groupe unique de la promotion : affectation automatique.', notify: false);
                $summary['group'] = true;
            }
            $registrations = app(CourseRegistrationService::class);
            foreach (app(AcademicAccessService::class)->pendingMandatoryOfferings($entry)->get() as $offering) {
                $summary['registered'] += (int) $registrations->registerAutomatically($offering, $entry, $actor, $reason);
            }

            return $summary;
        }, 3);
    }

    /** Called inside the audited publication of an offering. */
    public function forOffering(AcademicOffering $offering, User $actor): void
    {
        if (self::enabled() && $offering->curriculum_item_id && $offering->is_published && ! $offering->is_optional
            && ! $offering->archived_at && $offering->academicYear->status === 'open') {
            app(CourseRegistrationService::class)->syncAudience($offering, $actor, 'Publication de l’enseignement : inscription pédagogique automatique.');
        }
    }

    /** Open groups of the promotion that can still receive the student. */
    public function groups(AcademicEnrollment $entry): Collection
    {
        $program = $entry->curriculumVersion?->academic_program_id
            ?? $entry->promotion?->academic_program_id ?? $entry->admissionCohort?->academic_program_id;
        if ($program === null) {
            return collect();
        }

        return Classes::with('intake:id,name')->where('status', 'OPEN')->where('level_id', $entry->level_id)->where('faculty_id', $entry->level->faculty_id)
            ->whereHas('promotion', fn ($promotion) => $promotion->where('is_active', true)
                ->where('academic_program_id', $program)->where('level_id', $entry->level_id)
                ->where('academic_year_id', $entry->academic_year_id)
                ->when($entry->academic_promotion_id, fn ($q, $id) => $q->whereKey($id)))
            ->orderBy('id')->get()
            ->filter(fn (Classes $group) => $group->capacity === null || AcademicEnrollment::where('class_id', $group->id)
                ->where('academic_year_id', $entry->academic_year_id)
                ->whereNotIn('enrollment_status', ['cancelled', 'withdrawn', 'transferred'])->count() < $group->capacity)
            ->values();
    }
}
