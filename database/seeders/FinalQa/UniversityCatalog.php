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

final class UniversityCatalog
{
    public const REASON = 'Données de démonstration de l’Université Simon Kimbangu (personnes et montants inventés).';

    public const FACULTIES = [
        'dr' => ['Droit', ['dpu' => ['Droit public', 'LIC'], 'dpr' => ['Droit privé', 'LIC']]],
        'med' => ['Médecine humaine', ['scl' => ['Sciences cliniques', 'MED'], 'sbm' => ['Sciences biomédicales', 'MED']]],
        'sp' => ['Santé publique', ['epi' => ['Épidémiologie', 'LIC'], 'sco' => ['Santé communautaire', 'MAS']]],
        'sspa' => ['Sciences sociales, politiques et administratives', ['soc' => ['Sociologie', 'LIC'], 'adm' => ['Administration publique', 'MAS']]],
        'theo' => ['Théologie', ['the' => ['Études théologiques', 'LIC'], 'rel' => ['Sciences des religions', 'DOC']]],
    ];

    /** Two real course titles per department and level, in programme order. */
    public const COURSES = [
        'dpu' => ['L1' => ['Introduction au droit', 'Droit constitutionnel'], 'L2' => ['Droit administratif général', 'Finances publiques'], 'L3' => ['Contentieux administratif', 'Droit international public']],
        'dpr' => ['L1' => ['Droit civil : les personnes', 'Histoire du droit congolais'], 'L2' => ['Droit des obligations', 'Droit commercial et OHADA'], 'L3' => ['Droit du travail', 'Procédure civile']],
        'scl' => ['MED1' => ['Sémiologie médicale', 'Pathologie générale'], 'MED2' => ['Médecine interne', 'Pédiatrie'], 'MED3' => ['Chirurgie générale', 'Gynécologie et obstétrique']],
        'sbm' => ['MED1' => ['Anatomie humaine', 'Biochimie médicale'], 'MED2' => ['Physiologie humaine', 'Microbiologie'], 'MED3' => ['Pharmacologie', 'Immunologie']],
        'epi' => ['L1' => ['Introduction à la santé publique', 'Biostatistique'], 'L2' => ['Épidémiologie descriptive', 'Démographie et santé'], 'L3' => ['Surveillance épidémiologique', 'Méthodes d’enquête en santé']],
        'sco' => ['M1' => ['Promotion de la santé', 'Soins de santé primaires'], 'M2' => ['Gestion des zones de santé', 'Nutrition communautaire']],
        'soc' => ['L1' => ['Introduction à la sociologie', 'Histoire des idées sociales'], 'L2' => ['Sociologie urbaine', 'Méthodes de recherche en sciences sociales'], 'L3' => ['Sociologie du développement', 'Sociologie de la famille africaine']],
        'adm' => ['M1' => ['Management public', 'Politiques publiques en RDC'], 'M2' => ['Gestion des ressources humaines publiques', 'Décentralisation et gouvernance locale']],
        'the' => ['L1' => ['Introduction à l’Ancien Testament', 'Grec biblique'], 'L2' => ['Exégèse du Nouveau Testament', 'Histoire de l’Église en Afrique'], 'L3' => ['Théologie systématique', 'Éthique chrétienne']],
        'rel' => ['D1' => ['Séminaire de méthodologie doctorale', 'Religions traditionnelles africaines'], 'D2' => ['Histoire du kimbanguisme', 'Anthropologie religieuse'], 'D3' => ['Séminaire de thèse', 'Dialogue interreligieux']],
    ];

    public const CYCLES = [
        'LIC' => ['Licence', ['L1', 'L2', 'L3']],
        'MAS' => ['Master', ['M1', 'M2']],
        'DOC' => ['Doctorat', ['D1', 'D2', 'D3']],
        'MED' => ['Doctorat en médecine', ['MED1', 'MED2', 'MED3']],
    ];

    public function create(User $admin, UniversityAccounts $accounts, array $faculties = self::FACULTIES): array
    {
        $service = app(StructureService::class);
        $base = ['is_active' => true, 'revision' => 0, 'reason' => self::REASON];
        $institution = $service->save('university', $base + ['code' => 'USK', 'name' => 'Université Simon Kimbangu', 'acronym' => 'USK'], $admin);
        $cycles = [];
        foreach (self::CYCLES as $code => [$name, $levels]) {
            $cycles[$code] = $service->save('cycle', $base + ['code' => $code, 'name' => $name,
                'normal_duration' => count($levels), 'progression_mode' => 'annual', 'weighting_mode' => 'credits',
                'periods' => [['code' => 'AN', 'name' => 'Année académique']]], $admin);
        }
        $catalog = ['university' => $institution, 'programs' => [], 'teaching_semester' => ['past' => 2, 'current' => 1]];
        foreach ($faculties as $facultyCode => [$facultyName, $departments]) {
            $faculty = Faculty::create(['code' => strtoupper($facultyCode), 'name' => $facultyName, 'is_active' => true]);
            $service->save('faculty-context', $base, $admin, $faculty->id);
            $accounts->facultyStaff($facultyCode, $faculty);
            foreach ($departments as $key => [$name, $cycleCode]) {
                $department = $service->save('department', $base + ['faculty_id' => $faculty->id, 'code' => strtoupper($key), 'name' => $name], $admin);
                $teacher = $accounts->departmentStaff($key, $department);
                [$cycleName, $labels] = self::CYCLES[$cycleCode];
                foreach ($labels as $position => $label) {
                    $level = Level::create(['faculty_id' => $faculty->id, 'code' => strtoupper($key).'-'.$label, 'title' => $label.' — '.$name, 'is_active' => true]);
                    $level->departmentOptions()->attach($department->id);
                    AdmissionCondition::create(['faculty_id' => $faculty->id, 'level_id' => $level->id, 'title' => $position === 0 ? 'Diplôme d’État ou titre équivalent' : 'Relevé de notes de l’année précédente',
                        'section' => 'academic_info', 'is_required' => true, 'description' => 'Copie certifiée conforme à déposer avec la demande.']);
                    $catalog['levels'][$key][$label] = $level;
                    foreach (self::COURSES[$key][$label] ?? ['Fondements de '.$name, 'Pratique de '.$name] as $index => $title) {
                        $catalog['courses'][$key][$label][] = Courses::forceCreate(['level_id' => $level->id, 'code' => strtoupper($key).'-'.$label.'-'.($index + 1),
                            'title' => $title, 'semester' => 1, 'credits' => 5, 'cmi_hours' => 20, 'td_hours' => 10,
                            'tp_hours' => 0, 'catalog_status' => 'active']);
                    }
                }
                $program = $service->save('program', $base + ['faculty_id' => $faculty->id, 'academic_department_id' => $department->id, 'academic_cycle_id' => $cycles[$cycleCode]->id,
                    'code' => strtoupper($facultyCode.'-'.$key), 'name' => $cycleName.' — '.$name, 'degree' => $cycleName.' en '.$name,
                    'normal_duration' => count($labels), 'level_ids' => array_map(fn ($level) => $level->id, array_values($catalog['levels'][$key]))], $admin);
                $professor = Professor::forceCreate(['user_id' => $teacher->id, 'email' => $teacher->email, 'first_name' => $teacher->first_name,
                    'last_name' => $teacher->last_name, 'is_active' => true, 'speciality' => $name]);
                $portrait = 'professor-portraits/'.$professor->id.'/specimen.jpg';
                if (! Storage::disk('local')->put($portrait, File::get(base_path('public/assets/usk/card-specimen-portrait.jpg')), 'private')) {
                    throw new RuntimeException('Le portrait du professeur ne peut pas être enregistré.');
                }
                $professor->update(['photo' => $portrait]);
                $catalog['professors'][$key] = $professor;
                $catalog['rooms'][$key] = AcademicRoom::create(['university_id' => $institution->id, 'code' => strtoupper($key),
                    'name' => 'Auditoire '.$name, 'campus' => 'Campus de Kinshasa', 'building' => 'Bâtiment '.$facultyName,
                    'capacity' => 30, 'type' => 'classroom', 'is_active' => true]);
                $catalog['faculties'][$key] = $faculty;
                $catalog['departments'][$key] = $department;
                $catalog['programs'][$key] = $program;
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
