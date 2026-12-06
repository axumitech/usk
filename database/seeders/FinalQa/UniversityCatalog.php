<?php

namespace Database\Seeders\FinalQa;

use App\Models\AdmissionCondition;
use App\Models\Courses;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\Professor;
use App\Models\Student\AcademicRoom;
use App\Models\Student\AcademicSemester;
use App\Models\User;
use App\Modules\AcademicStructure\Application\Services\StructureService;
use Database\Seeders\RecetteV2\AcademicCatalogFixtures;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Demonstration catalogue: two faculties, each with a Licence (common core in L1 and L2, department chosen in L3)
 * followed by a Master. Every collection of the catalogue is keyed by program key (drl, drm, spl, spm).
 */
final class UniversityCatalog
{
    public const REASON = 'Décision du service, conforme au règlement académique.';

    /** Faculty code => [name, departments, programs]. A program: [cycle, name, levels, teaching department, choice year]. */
    public const FACULTIES = [
        'dr' => ['Droit', ['dpu' => 'Droit public', 'dpr' => 'Droit privé'], [
            'drl' => ['LIC', 'Licence en Droit', ['L1', 'L2', 'L3'], 'dpu', 3],
            'drm' => ['MAS', 'Master en Droit', ['M1', 'M2'], 'dpr', 1],
        ]],
        'sp' => ['Santé publique', ['epi' => 'Épidémiologie', 'sco' => 'Santé communautaire'], [
            'spl' => ['LIC', 'Licence en Santé publique', ['L1', 'L2', 'L3'], 'epi', 3],
            'spm' => ['MAS', 'Master en Santé publique', ['M1', 'M2'], 'sco', 1],
        ]],
    ];

    public const CYCLES = ['LIC' => ['Licence', 3], 'MAS' => ['Master', 2]];

    /** Two real course titles per program and level. */
    public const COURSES = [
        'drl' => ['L1' => ['Introduction au droit', 'Droit constitutionnel'], 'L2' => ['Droit des obligations', 'Droit administratif général'], 'L3' => ['Droit commercial et OHADA', 'Contentieux administratif']],
        'drm' => ['M1' => ['Droit international public approfondi', 'Méthodologie de la recherche juridique'], 'M2' => ['Droit des contrats publics', 'Séminaire de mémoire']],
        'spl' => ['L1' => ['Introduction à la santé publique', 'Biostatistique'], 'L2' => ['Épidémiologie descriptive', 'Démographie et santé'], 'L3' => ['Surveillance épidémiologique', 'Méthodes d’enquête en santé']],
        'spm' => ['M1' => ['Promotion de la santé', 'Soins de santé primaires'], 'M2' => ['Gestion des zones de santé', 'Nutrition communautaire']],
    ];

    public function create(User $admin, UniversityAccounts $accounts, array $faculties = self::FACULTIES): array
    {
        $service = app(StructureService::class);
        $base = ['is_active' => true, 'revision' => 0, 'reason' => self::REASON];
        $institution = $service->save('university', $base + ['code' => 'USK', 'name' => 'Université Simon Kimbangu', 'acronym' => 'USK', 'department_choice_year' => 3], $admin);
        $cycles = [];
        foreach (self::CYCLES as $code => [$name, $duration]) {
            $cycles[$code] = $service->save('cycle', $base + ['code' => $code, 'name' => $name, 'normal_duration' => $duration,
                'progression_mode' => 'annual', 'weighting_mode' => 'credits', 'periods' => [['code' => 'AN', 'name' => 'Année académique']]], $admin);
        }
        $catalog = ['university' => $institution, 'programs' => [], 'teaching_semester' => ['past' => 2, 'current' => 1]];
        foreach ($faculties as $facultyCode => [$facultyName, $departmentNames, $programs]) {
            $faculty = Faculty::create(['code' => strtoupper($facultyCode), 'name' => $facultyName, 'is_active' => true]);
            $service->save('faculty-context', $base, $admin, $faculty->id);
            $accounts->facultyStaff($facultyCode, $faculty);
            $departments = $teachers = [];
            foreach ($departmentNames as $key => $name) {
                $departments[$key] = $service->save('department', $base + ['faculty_id' => $faculty->id, 'code' => strtoupper($key), 'name' => $name], $admin);
                $teachers[$key] = $accounts->departmentStaff($key, $departments[$key]);
            }
            foreach ($programs as $key => [$cycleCode, $programName, $labels, $teachingDepartment, $choiceYear]) {
                foreach ($labels as $position => $label) {
                    $level = Level::create(['faculty_id' => $faculty->id, 'code' => strtoupper($facultyCode).'-'.$label, 'title' => $label.' '.$facultyName, 'is_active' => true]);
                    // Departments are offered only from the choice year: L1 and L2 are the faculty's common core.
                    if ($position + 1 >= $choiceYear) {
                        $level->departmentOptions()->attach(array_map(fn ($department) => $department->id, array_values($departments)));
                    }
                    AdmissionCondition::create(['faculty_id' => $faculty->id, 'level_id' => $level->id,
                        'title' => $cycleCode === 'MAS' && $position === 0 ? 'Diplôme de licence' : ($position === 0 ? 'Diplôme d’État ou titre équivalent' : 'Relevé de notes de l’année précédente'),
                        'section' => 'academic_info', 'is_required' => true, 'description' => 'Copie certifiée conforme à déposer avec la demande.']);
                    $catalog['levels'][$key][$label] = $level;
                    foreach (self::COURSES[$key][$label] as $index => $title) {
                        $catalog['courses'][$key][$label][] = Courses::forceCreate(['level_id' => $level->id, 'code' => strtoupper($facultyCode).'-'.$label.'-'.($index + 1),
                            'title' => $title, 'semester' => 1, 'credits' => 5, 'cmi_hours' => 30, 'td_hours' => 15, 'tp_hours' => 0, 'catalog_status' => 'active']);
                    }
                }
                [$cycleName] = self::CYCLES[$cycleCode];
                $catalog['programs'][$key] = $service->save('program', $base + ['faculty_id' => $faculty->id, 'academic_department_id' => null,
                    'academic_cycle_id' => $cycles[$cycleCode]->id, 'code' => strtoupper($key), 'name' => $programName, 'degree' => $programName,
                    'department_choice_year' => $choiceYear, 'normal_duration' => count($labels),
                    'level_ids' => array_map(fn ($level) => $level->id, array_values($catalog['levels'][$key]))], $admin);
                $teacher = $teachers[$teachingDepartment];
                $professor = Professor::where('user_id', $teacher->id)->first() ?? Professor::forceCreate(['user_id' => $teacher->id, 'email' => $teacher->email,
                    'first_name' => $teacher->first_name, 'last_name' => $teacher->last_name, 'is_active' => true, 'speciality' => $departmentNames[$teachingDepartment]]);
                if (! $professor->photo) {
                    $portrait = 'professor-portraits/'.$professor->id.'/portrait.jpg';
                    if (! Storage::disk('local')->put($portrait, File::get(base_path('public/assets/usk/card-specimen-portrait.jpg')), 'private')) {
                        throw new RuntimeException('Le portrait du professeur ne peut pas être enregistré.');
                    }
                    $professor->update(['photo' => $portrait]);
                }
                $catalog['professors'][$key] = $professor;
                $catalog['rooms'][$key] = AcademicRoom::create(['university_id' => $institution->id, 'code' => strtoupper($key),
                    'name' => 'Auditoire '.($cycleCode === 'MAS' ? 'B' : 'A').' — '.$facultyName, 'campus' => 'Campus de Kinshasa',
                    'building' => 'Bâtiment de la Faculté de '.$facultyName, 'capacity' => 120, 'type' => 'classroom', 'is_active' => true]);
                $catalog['faculties'][$key] = $faculty;
                // Department given to students once they are past the choice year, alternating between the two.
                $catalog['departments'][$key] = $departments[$teachingDepartment];
                $catalog['department_options'][$key] = array_values($departments);
                $catalog['choice_year'][$key] = $choiceYear;
                $catalog['faculty_codes'][$key] = $facultyCode;
            }
        }

        return $catalog;
    }

    public function startYear(array $catalog, User $admin, string $phase): array
    {
        $fixtures = app(AcademicCatalogFixtures::class);
        $start = $phase === 'past' ? 2025 : 2026;
        $end = $start + 1;
        $year = $fixtures->year($catalog['university'], "$start-$end", "$start-10-01", "$end-09-30", $admin);
        $catalog[$phase.'_year'] = $year;
        foreach ([1 => ["$start-10-01", "$end-03-31"], 2 => ["$end-04-01", "$end-09-30"]] as $number => [$from, $to]) {
            AcademicSemester::firstOrCreate(['academic_year_id' => $year->id, 'number' => $number], ['start_date' => $from, 'end_date' => $to]);
        }

        return $fixtures->annual($catalog, $phase, $admin);
    }
}
