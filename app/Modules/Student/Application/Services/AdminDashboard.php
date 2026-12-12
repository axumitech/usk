<?php

namespace App\Modules\Student\Application\Services;

use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\AcademicStructure\University;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\EnrollmentEvent;
use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicResultRule;
use App\Models\Student\AcademicSession;
use App\Models\Student\OfficialDocumentType;
use App\Models\Student\ServiceRequest;
use App\Models\Student\StudentPayment;
use App\Models\Student\StudentProfile;
use App\Models\User;
use App\Modules\Enrollment\Domain\Enums\EnrollmentStatus;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\InstitutionContext;
use App\Modules\Platform\Application\ModuleCatalog;
use App\Modules\Results\Application\ResultsAccess;
use App\Modules\Teaching\Application\Services\TeachingScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

final class AdminDashboard
{
    public function __construct(
        private readonly FinanceReportingService $finance,
        private readonly PedagogicalInterventions $interventions,
        private readonly StudentPaymentProofs $proofs,
    ) {}

    public function for(User $actor): array
    {
        $now = CarbonImmutable::now('Africa/Kinshasa');
        $openYears = AcademicYear::where('status', 'open')->orderByDesc('start_date')->orderByDesc('id');
        $year = (clone $openYears)->where('start_date', '<=', $now->toDateString())
            ->where('end_date', '>=', $now->toDateString())->first(['id', 'title'])
            ?? $openYears->first(['id', 'title']);
        $faculties = $actor->academicFaculties()->orderBy('name')->get(['faculties.id', 'faculties.name']);
        $canManageAccess = $actor->can('manage academic access');
        $canManageFinance = $actor->can('manage academic finance');
        $canPublish = $actor->can('publish academic content');
        $yearFilter = $year ? ['year' => $year->id] : [];
        $academic = AcademicStaffScope::apply(AcademicEnrollment::query(), $actor)
            ->when($year, fn ($query) => $query->where('academic_year_id', $year->id));

        $metrics = [];
        $actions = [];
        $shortcuts = [];
        $admissions = null;
        $finance = null;
        $activity = [];
        $schedule = null;

        if ($actor->can('viewAny', StudentProfile::class)) {
            $href = route('dashboard.admin.student-academic.index', $yearFilter, false);
            $metrics[] = $this->metric(
                'students', 'Étudiants confirmés',
                (clone $academic)->where('enrollment_status', 'confirmed')->distinct()->count('student_profile_id'),
                'Étudiants ayant une inscription académique confirmée',
                route('dashboard.admin.student-academic.index', $yearFilter + ['enrollment_status' => 'confirmed'], false),
            );
            $shortcuts[] = $this->shortcut('students', 'Dossiers étudiants', 'Annuaire et suivi des inscriptions', $href);
        }

        if ($canManageAccess) {
            $filters = array_filter([
                'year_id' => $year?->id,
                'faculty_id' => $faculties->count() === 1 ? $faculties->first()->id : null,
            ]);
            $href = route('dashboard.admin.enrollments.index', $filters, false);
            $applications = AcademicStaffScope::apply(Enrollment::query(), $actor)
                ->when($year, fn ($query) => $query->where('academic_year_id', $year->id));
            $statuses = [
                EnrollmentStatus::SUBMITTED->value => 'À analyser',
                EnrollmentStatus::PENDING->value => 'En cours d’examen',
                EnrollmentStatus::VALIDATED->value => 'Validés',
                EnrollmentStatus::REJECTED->value => 'Rejetés',
                EnrollmentStatus::CANCELLED->value => 'Annulés',
            ];
            $counts = (clone $applications)->toBase()
                ->whereIn('status', array_keys($statuses))->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')->pluck('total', 'status');
            $admissions = [];
            foreach ($statuses as $status => $label) {
                $admissions[] = ['label' => $label, 'value' => (int) $counts->get($status, 0)];
            }
            $new = (int) $counts->get(EnrollmentStatus::SUBMITTED->value, 0);
            $review = (int) $counts->get(EnrollmentStatus::PENDING->value, 0);
            $metrics[] = $this->metric('admissions', 'Dossiers d’admission', (int) $counts->sum(), 'Dossiers hors brouillon', $href);
            $actions[] = $this->action(
                'new-applications', 'Nouveaux dossiers', $new, 'Dossiers soumis à prendre en charge',
                route('dashboard.admin.enrollments.index', $filters + ['queue' => 'new'], false),
            );
            $actions[] = $this->action(
                'applications-in-review', 'Dossiers en cours d’examen', $review, 'Analyses, corrections et décisions à suivre',
                route('dashboard.admin.enrollments.index', $filters + ['queue' => 'review'], false),
            );
            $actions[] = $this->action(
                'confirm-enrollments', 'Inscriptions à confirmer',
                (clone $academic)->where('enrollment_status', 'pending_confirmation')->count(),
                'Inscriptions académiques en attente de confirmation',
                route('dashboard.admin.student-academic.administration', $yearFilter + ['status' => 'pending_confirmation'], false),
            );
            $activity = $this->admissionActivity($applications);
            $shortcuts[] = $this->shortcut('admissions', 'Admissions', 'Files de dossiers et décisions', $href);
        }

        $proofAction = null;
        if ($canManageFinance) {
            $href = route('dashboard.admin.finance.index', $yearFilter, false);
            $payments = StudentPayment::whereIn('academic_enrollment_id', (clone $academic)->select('id'));
            $confirmed = (clone $payments)->where('status', 'confirmed');
            $metrics[] = $this->metric('payments', 'Paiements confirmés', (clone $confirmed)->count(), 'Opérations confirmées en comptabilité', $href);
            $actions[] = $this->action('confirm-payments', 'Paiements en attente', (clone $payments)->where('status', 'pending')->count(), 'Opérations à suivre dans le module financier', $href);
            if ($actor->hasRole('admin')) {
                $proofAction = $this->action('payment-proofs', 'Justificatifs de paiement à vérifier', $this->proofs->pendingFor($actor)->count(), 'Preuves déposées par les étudiants, à accepter ou refuser', route('dashboard.admin.finance.proofs.index', [], false));
            }
            $finance = array_map(fn (array $total) => Arr::only($total, ['currency', 'billed_cents', 'net_cents', 'balance_cents']), $this->finance->totals($actor, $yearFilter));
            $activity = [...$activity, ...$this->paymentActivity($confirmed, $yearFilter)];
            $shortcuts[] = $this->shortcut('finance', 'Finances', 'Facturation, encaissements et rapprochements', $href);
        }

        if ($canPublish) {
            $scheduleFilters = $year ? ['academic_year_id' => $year->id] : [];
            $href = route('dashboard.admin.schedule.index', $scheduleFilters, false);
            $offerings = TeachingScope::offerings($actor)->whereNull('archived_at')
                ->when($year, fn ($query) => $query->where('academic_year_id', $year->id));
            $sessions = AcademicSession::whereIn('academic_offering_id', $offerings->select('id'))
                ->whereNull('cancelled_at')->where('starts_at', '>=', $now->utc());
            $published = (clone $sessions)->where('is_published', true)
                ->whereHas('offering', fn ($query) => $query->where('is_published', true));
            $metrics[] = $this->metric(
                'sessions', 'Séances à venir',
                (clone $published)->where('starts_at', '<', $now->addDays(7)->utc())->count(),
                'Séances publiées des 7 prochains jours', $href,
            );
            $actions[] = $this->action(
                'draft-sessions', 'Séances à publier', (clone $sessions)->where('is_published', false)->count(),
                'Séances à venir encore en brouillon ou validées sans publication', $href,
            );
            $schedule = $published->with(['offering.course', 'offering.curriculumItem', 'offering.level', 'registeredRoom'])
                ->orderBy('starts_at')->orderBy('id')->limit(5)->get()
                ->map(fn (AcademicSession $session) => [
                    'label' => $session->offering->curriculumItem?->name ?? $session->offering->course->title,
                    'detail' => implode(' · ', array_filter([$session->offering->level->title, $session->registeredRoom?->name ?? $session->room])),
                    'date' => $session->starts_at->toISOString(),
                    'href' => route('dashboard.admin.schedule.index', [
                        'academic_year_id' => $session->offering->academic_year_id,
                        'week' => $session->starts_at->copy()->timezone('Africa/Kinshasa')->startOfWeek()->toDateString(),
                    ], false),
                ])->all();
            $shortcuts[] = $this->shortcut('schedule', 'Horaires', 'Planification et publication des séances', $href);
        }

        // Proofs come after the existing queues; the page orders queues with pending items first.
        if ($proofAction) {
            $actions[] = $proofAction;
        }

        // Cases the registry and the faculty have to settle: same counts and links as the « Suivi pédagogique » screen.
        if ($canManageAccess && $year && $actor->can('viewAny', StudentProfile::class) && ! $actor->hasRole('admissions-officer')) {
            $counts = $this->interventions->counts($actor, AcademicYear::findOrFail($year->id));
            foreach (['courses' => 'Étudiants sans enseignement', 'orientation' => 'Orientations à choisir', 'group' => 'Étudiants sans groupe', 'curriculum' => 'Inscriptions sans maquette'] as $key => $label) {
                $actions[] = $this->action('pedagogy-'.$key, $label, (int) ($counts[$key] ?? 0), 'Suivi pédagogique de l’année '.$year->title,
                    route('dashboard.admin.student-academic.interventions.index', ['year' => $year->id, 'category' => $key], false));
            }
        }

        if ($actor->can('manage official documents') || $actor->can('approve official documents')) {
            $types = OfficialDocumentType::query()->when($faculties->isNotEmpty(), fn ($query) => $query->whereIn('faculty_id', $faculties->pluck('id')))->select('id');
            $actions[] = $this->action('documents', 'Demandes de documents à traiter',
                ServiceRequest::whereIn('official_document_type_id', $types)->whereIn('status', ['open', 'reviewed'])->count(),
                'Attestations, relevés et cartes demandés', route('dashboard.admin.official-documents.index', absolute: false));
        }

        if ($actor->canAny([ResultsAccess::MANAGE, ResultsAccess::JURY, ResultsAccess::PUBLISH])) {
            $states = $this->deliberations($actor, $faculties->pluck('id')->all(), $year?->id);
            $results = route('dashboard.admin.results.index', $yearFilter, false);
            $actions[] = $this->action('deliberations', 'Délibérations en cours', (int) (($states['prepared'] ?? 0) + ($states['open'] ?? 0)),
                'Sessions préparées ou ouvertes, à délibérer', $results);
            $actions[] = $this->action('results-to-publish', 'Résultats à publier', (int) ($states['approved'] ?? 0),
                'Délibérations approuvées en attente de publication', $results);
            $shortcuts[] = $this->shortcut('results', 'Résultats et jurys', 'Délibérations, approbation et publication', $results);
        }

        $alerts = [];
        if (! $year) {
            $alerts[] = ['label' => 'Aucune année académique ouverte', 'detail' => 'Les inscriptions, horaires et résultats de l’année ne peuvent pas être suivis.',
                'href' => route('dashboard.admin.academic-years.index', absolute: false)];
        }
        $administrator = $actor->delegatedAreas() === null && $actor->hasRole('admin') && $actor->can('manage users');
        if ($administrator) {
            if (! InstitutionContext::query()->exists()) {
                $alerts[] = ['label' => 'Établissement à configurer', 'detail' => 'Renseignez l’identité de l’université et la règle d’orientation.',
                    'href' => route('dashboard.admin.academic-structure.index', ['tab' => 'institution'], false)];
            }
            $inactive = User::whereNotNull('deactivated_at')->count();
            $metrics[] = $this->metric('accounts', 'Comptes actifs', User::whereNull('deactivated_at')->count(),
                $inactive > 0 ? $inactive.' compte'.($inactive > 1 ? 's' : '').' désactivé'.($inactive > 1 ? 's' : '') : 'Aucun compte désactivé',
                route('dashboard.admin.accounts.index', absolute: false));
            $shortcuts[] = $this->shortcut('accounts', 'Comptes et fonctions', 'Invitations, fonctions et rattachements', route('dashboard.admin.accounts.index', absolute: false));
        }

        if ($canManageAccess || $canPublish) {
            $shortcuts[] = $this->shortcut('teaching', 'Enseignements', 'Offres de cours et équipes pédagogiques', route('dashboard.admin.teaching.index', $yearFilter, false));
            $shortcuts[] = $this->shortcut('structure', 'Structure académique', 'Facultés, programmes et maquettes', route('dashboard.admin.academic-structure.index', absolute: false));
        }
        $shortcuts[] = $this->shortcut('years', 'Années académiques', 'Ouverture, périodes et clôture des années', route('dashboard.admin.academic-years.index', absolute: false));

        // A delegated function (dean, registrar, admissions, finance…) only sees destinations it may open.
        $areas = $actor->delegatedAreas();
        // A module disabled from the platform console drops out of the dashboard too.
        $features = app(FeatureManager::class);
        $open = fn (string $href) => ! $features->disabled(ModuleCatalog::forPath($href));
        $reachable = fn (array $item) => $open($item['href']) && ($areas === null || in_array($this->area($item['href']), $areas, true));
        [$metrics, $actions, $shortcuts, $alerts] = array_map(fn (array $items) => array_values(array_filter($items, $reachable)), [$metrics, $actions, $shortcuts, $alerts]);
        $activity = array_map(fn (array $event) => ! empty($event['href']) && ! $reachable($event) ? ['href' => null] + $event : $event, $activity);
        $admissions = $features->disabled('admissions') ? null : $admissions;
        $finance = $features->disabled('finance') ? null : $finance;
        $schedule = $features->disabled('teaching') ? null : $schedule;
        if ($areas !== null) {
            $admissions = in_array('enrollments', $areas, true) ? $admissions : null;
            $finance = in_array('finance', $areas, true) ? $finance : null;
            $schedule = in_array('schedule', $areas, true) ? $schedule : null;
        }

        return [
            'setup' => $faculties->isEmpty() && $actor->hasAnyRole(['admin', 'super-admin']) ? array_values(array_filter($this->setup($year), fn (array $step) => $open($step['href']))) : null,
            'focus' => $this->focus($actor),
            'alerts' => $alerts,
            'year' => $year?->only(['id', 'title']),
            'scope' => ['label' => $faculties->isEmpty() ? 'Périmètre institutionnel' : $faculties->pluck('name')->join(', ')],
            'metrics' => $metrics,
            'actions' => $actions,
            'admissions' => $admissions,
            'finance' => $finance,
            'activity' => collect($activity)->sortByDesc('date')->take(6)->values()->all(),
            'schedule' => $schedule,
            'shortcuts' => $shortcuts,
        ];
    }

    /** Start guide: the order in which a new university is set up, each step done or still to do. */
    private function setup(?AcademicYear $year): array
    {
        $admin = '/app/dashboard/admin/';
        $staff = User::whereHas('roles', fn ($query) => $query->whereNotIn('name', ['admin', 'super-admin', 'user', 'candidate', 'student', 'promotion-representative']))->exists();
        $once = 'Une seule fois : l’université';
        $yearly = 'Chaque année';
        $steps = [
            [$once, 'Établissement', 'Nom, sigle de l’université et année où l’étudiant choisit son département (L3).', University::exists(), $admin.'academic-structure?tab=institution'],
            [$once, 'Facultés et départements', 'Ex. : faculté de Droit, départements Droit public et Droit privé.', \App\Models\Faculty::exists() && \App\Models\AcademicStructure\AcademicDepartment::exists(), $admin.'faculties'],
            [$once, 'Programmes et niveaux', 'Un programme = un diplôme : Licence en Droit (L1, L2, L3), Master en Droit (M1, M2).', \App\Models\AcademicStructure\AcademicProgram::whereHas('levels')->exists(), $admin.'academic-structure?tab=programs'],
            [$once, 'Comptes du personnel', 'Doyens, chargés des admissions, appariteurs, agents financiers, enseignants.', $staff, $admin.'accounts'],
            [$yearly, 'Année académique et semestres', 'Dates de l’année, du 1er et du 2e semestre.', $year !== null, $admin.'academic-years'],
            [$yearly, 'Cours de chaque niveau', 'La « maquette » : les cours de L1, L2… avec crédits et semestre. Préparée en brouillon à la création de l’année : vérifiez, puis publiez.', $year && CurriculumVersion::where('academic_year_id', $year->id)->where('status', 'published')->exists(), $admin.'academic-structure?tab=curriculum'],
            [$yearly, 'Frais', 'Ce que paie chaque niveau, et la première tranche à régler pour être inscrit.', $year && \App\Models\Student\FinanceTariff::where('academic_year_id', $year->id)->where('status', 'active')->exists(), $admin.'finance/tariffs'],
            [$yearly, 'Campagne d’admission', 'Ouvrir les candidatures des niveaux qui recrutent (L1, M1).', $year && \App\Models\AcademicStructure\AdmissionCampaign::where('academic_year_id', $year->id)->where('is_open', true)->exists(), $admin.'enrollments/campaigns'],
            [$yearly, 'Cours de l’année : enseignants et horaires', 'Confier chaque cours à un enseignant, puis planifier les séances.', $year && \App\Models\Student\AcademicOffering::where('academic_year_id', $year->id)->whereNotNull('professor_id')->exists(), $admin.'teaching'],
        ];

        return array_map(fn (array $step) => array_combine(['phase', 'label', 'detail', 'done', 'href'], [$step[0], $step[1], $step[2], (bool) $step[3], $step[4]]), $steps);
    }

    private function admissionActivity(Builder $applications): array
    {
        $labels = [
            'submitted' => 'Dossier soumis',
            'analysis_started' => 'Analyse commencée',
            'analysis_completed' => 'Analyse terminée',
            'corrections_requested' => 'Corrections demandées',
            'validated' => 'Admission validée',
            'rejected' => 'Admission rejetée',
        ];

        return EnrollmentEvent::whereIn('enrollment_id', $applications->select('id'))
            ->whereIn('event', array_keys($labels))->whereNotNull('occurred_at')
            ->with('enrollment:id')->orderByDesc('occurred_at')->orderByDesc('id')->limit(6)->get()
            ->map(fn (EnrollmentEvent $event) => [
                'label' => $labels[$event->event],
                'detail' => $event->enrollment->reference,
                'date' => $event->occurred_at->toISOString(),
                'href' => route('dashboard.admin.enrollments.show', ['id' => $event->enrollment_id], false),
            ])->all();
    }

    private function paymentActivity(Builder $payments, array $yearFilter): array
    {
        return $payments->whereNotNull('confirmed_at')->orderByDesc('confirmed_at')->orderByDesc('id')->limit(6)
            ->get(['id', 'academic_enrollment_id', 'amount_cents', 'currency', 'confirmed_at'])
            ->map(fn (StudentPayment $payment) => [
                'label' => 'Paiement confirmé',
                'detail' => number_format($payment->amount_cents / 100, 2, ',', ' ').' '.$payment->currency,
                'date' => $payment->confirmed_at->toISOString(),
                'href' => route('dashboard.admin.finance.index', $yearFilter + ['academic' => $payment->academic_enrollment_id], false),
            ])->all();
    }

    /** Back-office area of an /app/dashboard/admin/… link, as used by the delegation middleware. */
    private function area(string $href): string
    {
        $path = (string) parse_url($href, PHP_URL_PATH);

        return str_starts_with($path, '/app/dashboard/admin/') ? explode('/', substr($path, strlen('/app/dashboard/admin/')))[0] : '';
    }

    /** Main function of the account, used to title the page and order its panels; permissions still decide the content. */
    private function focus(User $actor): string
    {
        return match (true) {
            $actor->delegatedAreas() === null && $actor->hasRole('admin') => 'administration',
            $actor->hasAnyRole(['dean', 'vice-dean']) => 'faculty',
            $actor->hasAnyRole(['registrar', 'academic-secretary']) => 'registry',
            $actor->hasRole('admissions-officer') => 'admissions',
            $actor->hasRole('finance-officer') => 'finance',
            default => 'general',
        };
    }

    /** Deliberations visible to the actor, by state, with the same scope as the « Résultats et jurys » screen. */
    private function deliberations(User $actor, array $faculties, ?int $year): array
    {
        $versions = CurriculumVersion::whereNotNull('published_at')->whereNotNull('academic_year_id')
            ->when($year, fn ($query) => $query->where('academic_year_id', $year))
            ->when($faculties !== [], fn ($query) => $query->where(function ($scope) use ($faculties) {
                $scope->where(fn ($legacy) => $legacy->whereNull('program_snapshot->faculty_id')
                    ->whereHas('program', fn ($program) => $program->whereIn('faculty_id', $faculties)));
                foreach ($faculties as $faculty) {
                    $scope->orWhereJsonContains('program_snapshot->faculty_id', (int) $faculty);
                }
            }));
        $everyRun = $actor->hasRole('admin') && $actor->canAny([ResultsAccess::MANAGE, ResultsAccess::PUBLISH]);

        return AcademicDeliberation::whereIn('academic_result_rule_id', AcademicResultRule::whereIn('curriculum_version_id', $versions->select('id'))->select('id'))
            ->when(! $everyRun, fn ($query) => $query->whereJsonContains('jury->ids', $actor->id))
            ->toBase()->selectRaw('state, COUNT(*) as total')->groupBy('state')->pluck('total', 'state')->map(fn ($total) => (int) $total)->all();
    }

    private function shortcut(string $key, string $label, string $detail, string $href): array
    {
        return compact('key', 'label', 'detail', 'href');
    }

    private function metric(string $key, string $label, int $value, string $detail, string $href): array
    {
        return compact('key', 'label', 'value', 'detail', 'href');
    }

    private function action(string $key, string $label, int $count, string $detail, string $href): array
    {
        return compact('key', 'label', 'count', 'detail', 'href');
    }
}
