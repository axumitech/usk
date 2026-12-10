<?php

namespace Database\Seeders\FinalQa;

use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\AdmissionCampaign;
use App\Models\AcademicStructure\University;
use App\Models\AcademicYear;
use App\Models\Faculty;
use App\Models\Student\AbsenceJustification;
use App\Models\Student\AcademicAudit;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOfficialResult;
use App\Models\Student\AcademicProgression;
use App\Models\Student\OfficialDocument;
use App\Models\Student\ServiceRequest;
use App\Models\User;
use App\Modules\AcademicYear\Application\UseCases\CloseAcademicYear;
use App\Modules\Student\Application\Services\Audit;
use Database\Seeders\RecetteV2\AcademicCatalogFixtures;
use Database\Seeders\RecetteV2\RecipeDatabase;
use Database\Seeders\RecetteV2\StudentFinanceFixtures;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class UniversitySimulation
{
    private const INSTALLED = 'final_qa_university_installed';

    private const DEMO_INSTALLED = 'university_demo_installed';

    private function profile(): array
    {
        $file = RecipeDatabase::directory(base_path()).'/final-qa.json';
        if (! is_file($file) || is_link($file)) {
            throw new RuntimeException('Marqueur de simulation finale absent.');
        }

        return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    public function guard(): void
    {
        $root = getenv('USK_QA_FINAL_ROOT');
        if (! $root || ! is_dir($root) || realpath($root) !== realpath(RecipeDatabase::directory(base_path()))) {
            throw new RuntimeException('La connexion doit être initialisée par le lanceur QA final.');
        }
        $token = RecipeDatabase::assertConnection();
        $profile = $this->profile();
        if ($token !== ($profile['token'] ?? null) || ! is_string($profile['password'] ?? null)
            || ! app()->environment('local', 'testing') || config('mail.mailers.smtp.host') !== '127.0.0.1'
            || (int) config('mail.mailers.smtp.port') !== 1025
            || realpath(storage_path()) !== realpath(dirname(RecipeDatabase::profile(RecipeDatabase::directory(base_path()))['database']).'/storage')) {
            throw new RuntimeException('Identité du profil, stockage privé ou configuration SMTP de recette invalide.');
        }
    }

    public function bootstrap(): void
    {
        $this->guard();
        $this->createAdministrator($this->profile()['password']);
    }

    private function createAdministrator(string $password): void
    {
        if (User::where('email', 'not like', '%@usk.test')->exists()) {
            throw new RuntimeException('Comptes étrangers au profil de simulation.');
        }
        DB::transaction(function () use ($password) {
            if (User::where('email', 'admin@usk.test')->exists()) {
                return;
            }
            app(RolePermissionSeeder::class)->run();
            $accounts = new UniversityAccounts($password);
            $admin = Carbon::withTestNow('2025-09-30 09:00:00 Africa/Kinshasa',
                fn () => $accounts->create('admin', 'Alain', 'Ilunga', 'admin'));
            $admin->givePermissionTo(['manage academic progression', 'manage academic results', 'deliberate academic results',
                'approve academic progression', 'manage official documents', 'approve official documents', 'issue official documents', 'publish official results']);
        });
    }

    public function populate(bool $progressionWitnesses = false): void
    {
        $this->guard();
        $this->populateUniversity($this->profile()['password'], $progressionWitnesses, false);
    }

    public function installDemo(): void
    {
        $this->populateUniversity((string) (config('academic_demo.password') ?: 'password'), false, true);
    }

    /** Aucune donnée fictive ni mot de passe public sur une installation réelle. */
    private function assertDemoAllowed(): void
    {
        if (! app()->environment('production')) {
            return;
        }
        $password = (string) config('academic_demo.password');
        if (! config('academic_demo.allowed') || mb_strlen($password) < 12) {
            throw new RuntimeException('Données de démonstration refusées en production. Utilisez php artisan usk:install. '
                .'Pour un site public de démonstration seulement, définissez USK_DEMO_DATA=true et DEMO_ACCOUNTS_PASSWORD (12 caractères minimum).');
        }
    }

    private function assertNewDemoDatabase(): void
    {
        // Ces tables peuvent déjà être remplies par les migrations, le cache Laravel ou une visite du site avant le chargement.
        // academic_audit_chain : tête du journal d'audit, créée vide (séquence 0) par sa migration ; le journal lui-même reste contrôlé.
        $system = ['migrations', 'roles', 'permissions', 'role_has_permissions', 'institutional_acl_migration_journal', 'cache', 'cache_locks', 'sessions', 'academic_audit_chain'];
        $schema = DB::connection()->getSchemaBuilder();
        foreach ($schema->getTableListing($schema->getCurrentSchemaName(), false) as $table) {
            if (! in_array($table, $system, true) && DB::table($table)->exists()) {
                throw new RuntimeException('La base de démonstration contient déjà des données dans '.$table.'.');
            }
        }
    }

    private function populateUniversity(string $password, bool $progressionWitnesses, bool $installDemo): void
    {
        $marker = $installDemo ? self::DEMO_INSTALLED : self::INSTALLED;
        $catalogue = app(UniversityCatalog::class);
        $population = app(UniversityPopulation::class);
        $fees = app(StudentFinanceFixtures::class);
        $mailer = Mail::getFacadeRoot();
        $queue = config('queue.default');
        Mail::fake();
        config(['queue.default' => 'sync']);
        try {
            UniversityFixtureStorage::transaction(function () use ($password, $installDemo, $marker, $catalogue, $population, $fees, $progressionWitnesses) {
                if (AcademicAudit::where('action', $marker)->exists()) {
                    return;
                }
                if ($installDemo) {
                    $this->assertDemoAllowed();
                    $this->assertNewDemoDatabase();
                    $this->createAdministrator($password);
                }
                if (User::count() !== 1 || University::exists() || Faculty::exists() || AcademicYear::exists()) {
                    throw new RuntimeException('Conservez le profil utilisé dans le navigateur. Choisissez un nouveau profil pour simuler la cohorte.');
                }
                $admin = User::where('email', 'admin@usk.test')->sole();
                $accounts = new UniversityAccounts($password);
                $accounts->create('plateforme', 'Élise', 'Tshiani', 'super-admin', 'female');
                $accounts->create('rectorat', 'Albert', 'Nzuzi', 'rector');
                $accounts->create('academique', 'Nadine', 'Mayele', 'academic-secretary', 'female');
                $candidate = $accounts->create('candidat', 'Joël', 'Mbemba', 'user');
                $candidate->assignRole('candidate');
                [$catalog, $students] = Carbon::withTestNow('2025-10-05 10:00:00 Africa/Kinshasa', function () use ($admin, $accounts, $catalogue, $population, $fees, $progressionWitnesses) {
                    $faculties = UniversityCatalog::FACULTIES;
                    if ($progressionWitnesses) {
                        [$name, $departments, $programs] = $faculties['dr'];
                        $faculties = ['dr' => [$name, $departments, ['drl' => $programs['drl']]]];
                    }
                    $catalog = $catalogue->startYear($catalogue->create($admin, $accounts, $faculties), $admin, 'past');
                    $fees->tariffs($admin, $catalog, 'past');

                    return [$catalog, $population->historical($catalog, $admin, $accounts, $progressionWitnesses ? [0, 1] : null)];
                });
                if (! $progressionWitnesses) {
                    Carbon::withTestNow('2025-11-15 10:00:00 Africa/Kinshasa', fn () => app(UniversityRecords::class)->documents($catalog, $students, $admin));
                }
                $population->results($catalog, $students, $admin, $progressionWitnesses ? ['etudiant.partiel' => 'repeat_demo'] : []);
                Carbon::withTestNow('2026-09-30 16:00:00 Africa/Kinshasa', function () use ($admin, $catalog) {
                    app(CloseAcademicYear::class)->execute($catalog['past_year']->id, $admin->id, UniversityCatalog::REASON);
                    AdmissionCampaign::where('academic_year_id', $catalog['past_year']->id)->update(['is_open' => false]);
                });
                Carbon::withTestNow('2026-11-18 09:00:00 Africa/Kinshasa', function () use ($catalogue, $admin, $catalog, $students, $fees, $population, $accounts, $progressionWitnesses, $marker) {
                    $catalog = $catalogue->startYear($catalog, $admin, 'current');
                    $fees->tariffs($admin, $catalog, 'current');
                    if ($progressionWitnesses) {
                        if (AcademicEnrollment::count() !== 2 || AcademicOfficialResult::published()->count() !== 2 || AcademicProgression::exists() || DB::select('PRAGMA foreign_key_check') !== []) {
                            throw new RuntimeException('Les deux témoins de progression doivent avoir un résultat publié et aucune réinscription.');
                        }

                        return;
                    }
                    $population->renew($catalog, $students, $admin, $accounts);
                    $teachers = [];
                    foreach ($catalog['professors'] as $key => $teacher) {
                        $teachers['professeur.'.$key] = User::findOrFail($teacher->user_id);
                    }
                    app(AcademicCatalogFixtures::class)->content($catalog, $teachers);
                    Audit::record($admin->id, $marker, $catalog['university'], UniversityCatalog::REASON);
                    $this->summary();
                });
            });
        } finally {
            Mail::swap($mailer);
            config(['queue.default' => $queue]);
        }
    }

    public function verify(): array
    {
        $this->guard();

        return $this->summary();
    }

    /** Invariants of the reduced demonstration: 2 faculties, Licence then Master, one class of each scenario. */
    private function summary(): array
    {
        $past = AcademicYear::where('title', '2025-2026')->sole();
        $current = AcademicYear::where('title', '2026-2027')->sole();
        $departments = AcademicDepartment::orderBy('code')->get();
        $history = AcademicEnrollment::where('academic_year_id', $past->id);
        $total = (clone $history)->count();
        if ($total !== 26 || (clone $history)->whereNull('class_id')->exists() || (clone $history)->whereNull('curriculum_version_id')->exists()
            || (clone $history)->where('enrollment_status', '!=', 'completed')->exists()) {
            throw new RuntimeException('Effectifs ou dossiers historiques incohérents.');
        }
        // A department appears only from the choice level: never in L1 or L2.
        $early = AcademicEnrollment::whereNotNull('academic_department_id')
            ->whereHas('level', fn ($query) => $query->where('code', 'like', '%-L1')->orWhere('code', 'like', '%-L2'))->count();
        $published = AcademicOfficialResult::published()->whereHas('enrollment', fn ($q) => $q->where('academic_year_id', $past->id))->count();
        $progressions = AcademicProgression::where('academic_year_id', $current->id)->whereNotNull('target_enrollment_id')
            ->groupBy('kind')->selectRaw('kind, COUNT(*) AS total')->pluck('total', 'kind');
        $master = AcademicEnrollment::where('academic_year_id', $current->id)->whereHas('level', fn ($query) => $query->where('code', 'like', '%-M1'))
            ->whereIn('id', AcademicProgression::whereNotNull('target_enrollment_id')->select('target_enrollment_id'))->count();
        $mandates = DB::table('promotion_representatives as mandates')
            ->join('student_profiles as profiles', 'profiles.user_id', '=', 'mandates.user_id')
            ->join('academic_enrollments as entries', 'entries.student_profile_id', '=', 'profiles.id')
            ->whereColumn('entries.academic_promotion_id', 'mandates.academic_promotion_id')
            ->where('entries.academic_year_id', $current->id)->where('entries.enrollment_status', 'confirmed')->count();
        $historicalRecords = [
            'cartes_delivrees' => OfficialDocument::whereNotNull('delivered_at')->whereHas('type', fn ($query) => $query->where('kind', 'card'))->count(),
            'attestations_emises' => OfficialDocument::whereHas('type', fn ($query) => $query->where('kind', 'enrollment'))->count(),
            'demandes_documentaires_en_attente' => ServiceRequest::whereNotNull('official_document_type_id')->where('status', 'open')->count(),
            'absences_justifiees' => AbsenceJustification::where('status', 'accepted')->count(),
            'recours_instruits' => ServiceRequest::whereNotNull('academic_official_result_id')->where('status', 'rejected')->count(),
        ];
        $foreignKeyViolations = DB::connection()->getDriverName() === 'sqlite' ? count(DB::select('PRAGMA foreign_key_check')) : null;
        if (Faculty::count() !== 2 || $departments->count() !== 4 || $past->status !== 'closed' || $early !== 0
            || $current->status !== 'open' || $published !== $total || ! $progressions->get('repeat') || ! $progressions->get('advance')
            || $master < 2 || $departments->groupBy('faculty_id')->contains(fn ($group) => $group->count() !== 2)
            || min($historicalRecords) < 4 || $mandates !== 4
            || $foreignKeyViolations > 0 || User::where('email', 'not like', '%@usk.test')->exists()) {
            throw new RuntimeException('Contrôles finaux de la simulation universitaire incomplets : '.json_encode(['total' => $total,
                'department_too_early' => $early, 'published' => $published, 'renewals' => $progressions, 'licence_to_master' => $master,
                'archives' => $historicalRecords, 'mandates' => $mandates, 'foreign_keys' => $foreignKeyViolations], JSON_UNESCAPED_UNICODE));
        }

        return ['faculties' => Faculty::count(), 'historical_students' => $total, 'published_results' => $published, 'archives' => $historicalRecords,
            'enrollments_current' => AcademicEnrollment::where('academic_year_id', $current->id)->count(), 'renewals' => $progressions,
            'licence_to_master' => $master, 'active_promotion_mandates' => $mandates, 'foreign_key_violations' => $foreignKeyViolations];
    }
}
