<?php

namespace App\Modules\Student\Application\Services;

use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicStructure\University;
use App\Models\Level;
use App\Models\Student\AcademicEnrollment;
use App\Modules\AcademicStructure\Application\Services\CurriculumService;
use App\Modules\Platform\Application\InstitutionContext;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Decides from which year of study a student chooses a department.
 * Priority: decision on the level, then the program, then the institution (third year by default).
 */
final class DepartmentOrientation
{
    public const DEFAULT_YEAR = 3;

    private ?University $institution = null;

    private bool $loaded = false;

    public function __construct(private CurriculumService $curricula) {}

    public function program(AcademicEnrollment $entry): ?AcademicProgram
    {
        $id = $entry->curriculumVersion?->academic_program_id ?? $this->curricula->enrollmentProgram($entry);

        return $id ? AcademicProgram::find($id) : null;
    }

    /** Year of study of the level: its position in the program, otherwise the number carried by its code. */
    public function studyYear(Level $level, ?AcademicProgram $program): ?int
    {
        $position = $program
            ? $program->levels()->where('levels.id', $level->id)->value('academic_program_levels.position')
            : $level->programs()->min('academic_program_levels.position');
        if ($position !== null) {
            return (int) $position;
        }

        return preg_match('/(\d{1,2})\D*$/', (string) $level->code, $match) ? (int) $match[1] : null;
    }

    /** First year in which the choice is open; null when the program has no orientation. */
    public function choiceYear(?AcademicProgram $program): ?int
    {
        if ($program?->department_choice_year !== null) {
            return $program->department_choice_year > 0 ? $program->department_choice_year : null;
        }
        // A program owned by one department has nothing to choose unless the administration decides otherwise.
        if ($program?->academic_department_id !== null) {
            return null;
        }
        $institution = $this->institution();

        return $institution ? $institution->department_choice_year : self::DEFAULT_YEAR;
    }

    /** Rule of the level itself, whatever the situation of the student. */
    public function open(Level $level, ?AcademicProgram $program): bool
    {
        if ($level->student_department_choice_overridden) {
            return (bool) $level->student_department_choice_enabled;
        }
        $required = $this->choiceYear($program);
        $year = $this->studyYear($level, $program);

        return $required !== null && $year !== null && $year >= $required;
    }

    public function canChoose(AcademicEnrollment $entry, ?Level $level = null): bool
    {
        return $entry->enrollment_status === 'confirmed'
            && $entry->profile->student_status === 'active'
            && $entry->academicYear->status === 'open'
            && $this->open($level ?? $entry->level, $this->program($entry));
    }

    public function options(Level $level): BelongsToMany
    {
        return $level->departmentOptions()->where('faculty_id', $level->faculty_id)->where('is_active', true);
    }

    /** Department of a program that belongs to a single department and has no orientation of its own. */
    public function imposed(AcademicEnrollment $entry): ?int
    {
        $program = $this->program($entry);
        if (! $program?->academic_department_id || $program->department_choice_year !== null || $this->open($entry->level, $program)) {
            return null;
        }

        return $this->options($entry->level)->whereKey($program->academic_department_id)->exists() ? (int) $program->academic_department_id : null;
    }

    /** The student must choose and at least one department is available. */
    public function pending(AcademicEnrollment $entry): bool
    {
        return $entry->academic_department_id === null && $this->canChoose($entry) && $this->options($entry->level)->exists();
    }

    /** Explains the rule to the student and to the administration. */
    public function explanation(AcademicEnrollment $entry): ?string
    {
        if ($entry->academic_department_id !== null) {
            return null;
        }
        $program = $this->program($entry);
        if ($this->open($entry->level, $program)) {
            return $this->options($entry->level)->exists() ? null : 'Les départements proposés pour votre niveau seront publiés par votre faculté.';
        }
        $required = $entry->level->student_department_choice_overridden ? null : $this->choiceYear($program);
        $year = $this->studyYear($entry->level, $program);

        return $required !== null && $year !== null && $year < $required
            ? 'Le choix du département se fait à partir de la '.($required === 1 ? 'première' : $required.'ᵉ').' année de votre parcours.'
            : null;
    }

    private function institution(): ?University
    {
        if (! $this->loaded) {
            $this->institution = InstitutionContext::query()->first();
            $this->loaded = true;
        }

        return $this->institution;
    }
}
