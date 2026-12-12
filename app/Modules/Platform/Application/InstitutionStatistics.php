<?php

namespace App\Modules\Platform\Application;

use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicYear;
use App\Models\Faculty;
use App\Models\Student\AcademicEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Chiffres agrégés de l'établissement pour la console : des comptages, jamais de donnée nominative.
 * Chaque chiffre est un comptage direct en base au moment de l'affichage.
 */
final class InstitutionStatistics
{
    private const NOT_STAFF = ['user', 'candidate', 'student', 'professor', 'super-admin', 'promotion-representative'];

    public function __construct(private readonly FeatureManager $features) {}

    /** @return array{at: string, year: ?string, structure: list<array{label: string, value: int}>, people: list<array{label: string, value: int}>, modules: array{open: int, maintenance: int, disabled: int}} */
    public function summary(): array
    {
        $year = AcademicYear::where('status', 'open')->orderByDesc('start_date')->orderByDesc('id')->first(['id', 'title']);
        $holders = fn () => DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass());
        $roles = $holders()->selectRaw('roles.name, count(distinct model_has_roles.model_id) as total')->groupBy('roles.name')->pluck('total', 'name');
        // Un compte qui cumule plusieurs rôles administratifs n'est compté qu'une fois.
        $staff = $holders()->whereNotIn('roles.name', self::NOT_STAFF)->distinct()->count('model_has_roles.model_id');

        $states = ['open' => 0, 'maintenance' => 0, 'disabled' => 0];
        foreach (ModuleCatalog::MODULES as $key => $module) {
            if (! $module['essential']) {
                $state = $this->features->state($key);
                $states[$state === FeatureManager::ENABLED ? 'open' : $state]++;
            }
        }

        return [
            'at' => now()->toIso8601String(),
            'year' => $year?->title,
            'structure' => [
                ['label' => 'Facultés', 'value' => Faculty::count()],
                ['label' => 'Départements', 'value' => AcademicDepartment::count()],
                ['label' => 'Programmes', 'value' => AcademicProgram::count()],
                ['label' => 'Années académiques', 'value' => AcademicYear::count()],
            ],
            'people' => [
                ['label' => 'Comptes', 'value' => User::count()],
                ['label' => 'Étudiants', 'value' => (int) ($roles['student'] ?? 0)],
                ['label' => 'Enseignants', 'value' => (int) ($roles['professor'] ?? 0)],
                ['label' => 'Personnel administratif', 'value' => (int) $staff],
                ['label' => 'Candidats', 'value' => (int) ($roles['candidate'] ?? 0)],
                ['label' => 'Inscriptions de l’année ouverte', 'value' => $year ? AcademicEnrollment::where('academic_year_id', $year->id)->count() : 0],
            ],
            'modules' => $states,
        ];
    }
}
