<?php

namespace App\Modules\Student\Application\Services;

use App\Models\AcademicStructure\CurriculumItem;
use App\Models\AcademicYear;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Models\User;
use App\Modules\Teaching\Application\Services\CourseAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Confirmed students whose pedagogical file still needs an administrative action. */
final class PedagogicalInterventions
{
    public const CATEGORIES = [
        'curriculum' => 'Sans maquette',
        'group' => 'Sans groupe',
        'orientation' => 'Orientation à choisir',
        'registrations' => 'Inscriptions pédagogiques incomplètes',
        'courses' => 'Sans enseignement',
    ];

    public const BULK_LIMIT = 200;

    public function __construct(
        private PedagogicalAutomation $automation,
        private DepartmentOrientation $orientation,
        private AcademicAccessService $access,
    ) {}

    public function query(User $actor, AcademicYear $year, string $category): Builder
    {
        $query = $this->base($actor, $year);

        return match ($category) {
            'curriculum' => $query->whereNull('academic_enrollments.curriculum_version_id'),
            'group' => $query->whereNull('academic_enrollments.class_id')->whereExists(fn ($groups) => $groups->selectRaw('1')->from('classes')
                ->join('academic_promotions', 'academic_promotions.id', '=', 'classes.academic_promotion_id')
                ->leftJoin('curriculum_versions', 'curriculum_versions.id', '=', 'academic_enrollments.curriculum_version_id')
                ->where('classes.status', 'OPEN')->where('academic_promotions.is_active', true)
                ->whereColumn('classes.level_id', 'academic_enrollments.level_id')
                ->whereColumn('academic_promotions.academic_year_id', 'academic_enrollments.academic_year_id')
                ->where(fn ($match) => $match->whereColumn('academic_promotions.id', 'academic_enrollments.academic_promotion_id')
                    ->orWhere(fn ($program) => $program->whereNull('academic_enrollments.academic_promotion_id')
                        ->whereColumn('academic_promotions.academic_program_id', 'curriculum_versions.academic_program_id')))),
            'orientation' => $this->orientationQuery($query),
            'registrations' => $this->registrationQuery($query),
            'courses' => $query->whereNotNull('academic_enrollments.curriculum_version_id')
                ->whereDoesntHave('courseRegistrations', fn ($rows) => $rows->whereNull('withdrawn_at')),
        };
    }

    public function counts(User $actor, AcademicYear $year): array
    {
        return collect(self::CATEGORIES)->map(fn ($label, $key) => $this->query($actor, $year, $key)->count())->all();
    }

    public function row(AcademicEnrollment $entry): array
    {
        return [
            'id' => $entry->id, 'name' => $entry->profile->user->full_name, 'matricule' => $entry->profile->matricule ?? $entry->matricule,
            'level' => $entry->level->title, 'faculty' => $entry->level->faculty->name,
            'program' => $entry->curriculumVersion?->program_snapshot['name'] ?? $entry->promotion?->program?->name,
            'group' => CourseAudience::groupLabel($entry->group), 'department' => $entry->department?->name,
            'groups' => $entry->class_id === null ? $this->automation->groups($entry)
                ->map(fn ($group) => ['id' => $group->id, 'name' => CourseAudience::groupLabel($group)])->all() : [],
            'missing' => $this->access->pendingMandatoryRegistrations($entry)->pluck('title')->all(),
        ];
    }

    /** Compulsory courses of a curriculum in use that nobody has published yet. */
    public function missingOfferings(User $actor, AcademicYear $year): Collection
    {
        $contexts = $this->base($actor, $year)->whereNotNull('academic_enrollments.curriculum_version_id')
            ->selectRaw('academic_enrollments.curriculum_version_id, academic_enrollments.level_id, count(*) as students')
            ->groupBy('academic_enrollments.curriculum_version_id', 'academic_enrollments.level_id')->toBase()->get();

        return $contexts->map(function ($context) use ($year) {
            $items = CurriculumItem::where('is_optional', false)
                ->whereHas('unit', fn ($unit) => $unit->where('curriculum_version_id', $context->curriculum_version_id)->where('level_id', $context->level_id))
                ->whereNotIn('id', AcademicOffering::where('academic_year_id', $year->id)->where('is_published', true)->whereNull('archived_at')
                    ->whereNotNull('curriculum_item_id')->select('curriculum_item_id'))
                ->with('unit.version.program:id,name')->orderBy('name')->get();

            return $items->isEmpty() ? null : [
                'program' => $items->first()->unit->version->program->name, 'level' => $items->first()->unit->level_title,
                'students' => (int) $context->students, 'courses' => $items->pluck('name')->all(),
            ];
        })->filter()->values();
    }

    /** @return array{processed: int, groups: int, registered: int, remaining: int} */
    public function synchronise(User $actor, AcademicYear $year, array $ids, string $reason): array
    {
        $this->assertOpen($year);
        $entries = $this->selected($actor, $year, $ids);
        $summary = ['processed' => 0, 'groups' => 0, 'registered' => 0];
        foreach ($entries as $entry) {
            $result = $this->automation->forEnrollment($entry, $actor, $reason);
            $summary['processed']++;
            $summary['groups'] += (int) $result['group'];
            $summary['registered'] += $result['registered'];
        }
        $remaining = $this->query($actor, $year, 'registrations')->whereKey($entries->modelKeys())->count();

        return $summary + ['remaining' => $remaining];
    }

    public function assignGroup(User $actor, AcademicYear $year, array $ids, int $group, string $reason): int
    {
        $this->assertOpen($year);

        return DB::transaction(function () use ($actor, $year, $ids, $group, $reason) {
            $entries = $this->selected($actor, $year, $ids);
            foreach ($entries as $entry) {
                app(AcademicEnrollmentService::class)->transition($entry, $actor, [
                    'operation_key' => (string) Str::uuid(), 'enrollment_status' => $entry->enrollment_status,
                    'class_id' => $group, 'reason' => $reason,
                ]);
            }

            return $entries->count();
        }, 3);
    }

    /** Plain-language situation shown to the student. */
    public function studentNotices(AcademicEnrollment $entry): array
    {
        if ($entry->enrollment_status !== 'confirmed' || $entry->academicYear->status !== 'open' || $entry->profile->student_status !== 'active') {
            return [];
        }
        $notices = [];
        if ($entry->curriculum_version_id === null) {
            $notices[] = 'Votre programme d’études est en cours de rattachement par la scolarité. Vos cours s’afficheront automatiquement ensuite.';
        } elseif ($entry->class_id === null && $this->automation->groups($entry)->count() > 1) {
            $notices[] = 'Votre groupe sera indiqué par la scolarité. Les cours communs restent accessibles.';
        }
        if ($this->orientation->pending($entry)) {
            $notices[] = 'Choisissez votre département pour ouvrir les cours de spécialité.';
        }

        return $notices;
    }

    private function base(User $actor, AcademicYear $year): Builder
    {
        return AcademicStaffScope::apply(AcademicEnrollment::query(), $actor)
            ->where('academic_enrollments.academic_year_id', $year->id)->where('academic_enrollments.enrollment_status', 'confirmed')
            ->whereHas('profile', fn ($profile) => $profile->where('student_status', 'active'));
    }

    private function orientationQuery(Builder $query): Builder
    {
        $query->whereNull('academic_enrollments.academic_department_id')
            ->whereHas('level.departmentOptions', fn ($options) => $options->where('academic_departments.is_active', true));
        $contexts = (clone $query)->toBase()->distinct()->get(['academic_enrollments.level_id', 'academic_enrollments.curriculum_version_id']);
        $open = $contexts->filter(function ($context) {
            $sample = AcademicEnrollment::where('level_id', $context->level_id)
                ->where('curriculum_version_id', $context->curriculum_version_id)->first();

            return $sample && $this->orientation->open($sample->level, $this->orientation->program($sample));
        });
        if ($open->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn ($match) => $open->each(fn ($context) => $match->orWhere(fn ($one) => $one
            ->where('academic_enrollments.level_id', $context->level_id)
            ->where('academic_enrollments.curriculum_version_id', $context->curriculum_version_id))));
    }

    private function registrationQuery(Builder $query): Builder
    {
        return $query->whereNotNull('academic_enrollments.curriculum_version_id')->whereExists(fn ($offers) => $offers->selectRaw('1')->from('academic_offerings')
            ->join('curriculum_items', 'curriculum_items.id', '=', 'academic_offerings.curriculum_item_id')
            ->join('curriculum_units', 'curriculum_units.id', '=', 'curriculum_items.curriculum_unit_id')
            ->whereColumn('curriculum_units.curriculum_version_id', 'academic_enrollments.curriculum_version_id')
            ->whereColumn('academic_offerings.level_id', 'academic_enrollments.level_id')
            ->whereColumn('academic_offerings.academic_year_id', 'academic_enrollments.academic_year_id')
            ->where('academic_offerings.is_published', true)->where('academic_offerings.is_optional', false)->whereNull('academic_offerings.archived_at')
            ->where(fn ($q) => $q->whereNull('academic_offerings.academic_department_id')
                ->orWhereColumn('academic_offerings.academic_department_id', 'academic_enrollments.academic_department_id'))
            ->where(fn ($q) => $q->whereNull('academic_offerings.class_id')->orWhereColumn('academic_offerings.class_id', 'academic_enrollments.class_id'))
            ->whereNotExists(fn ($rows) => $rows->selectRaw('1')->from('academic_course_registrations')
                ->whereColumn('academic_course_registrations.academic_offering_id', 'academic_offerings.id')
                ->whereColumn('academic_course_registrations.academic_enrollment_id', 'academic_enrollments.id')
                ->where(fn ($q) => $q->whereNull('academic_course_registrations.withdrawn_at')->orWhere('academic_course_registrations.withdrawal_kind', 'manual'))));
    }

    private function selected(User $actor, AcademicYear $year, array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $entries = $this->base($actor, $year)->whereKey($ids)->orderBy('academic_enrollments.id')->get();
        if ($entries->count() !== count($ids)) {
            throw ValidationException::withMessages(['enrollments' => 'La sélection a changé ou sort de votre périmètre. Actualisez la liste.']);
        }
        $entries->each(fn ($entry) => Gate::forUser($actor)->authorize('manage', $entry));

        return $entries;
    }

    private function assertOpen(AcademicYear $year): void
    {
        if ($year->status !== 'open') {
            throw ValidationException::withMessages(['year' => 'L’année académique doit être ouverte.']);
        }
    }
}
