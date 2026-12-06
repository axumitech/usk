<?php

namespace App\Modules\Results\Infrastructure\Http;

use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\AcademicYear;
use App\Models\Student\AcademicAssessment;
use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicOfficialResult;
use App\Models\Student\AcademicResultRule;
use App\Models\Student\ServiceRequest;
use App\Models\User;
use App\Modules\Results\Application\Deliberations;
use App\Modules\Results\Application\ResultAppeals;
use App\Modules\Results\Application\ResultDocuments;
use App\Modules\Results\Application\ResultInputs;
use App\Modules\Results\Application\ResultRules;
use App\Modules\Results\Application\ResultsAccess;
use App\Modules\Teaching\Application\Services\LearningFiles;
use App\Support\DashboardFormResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Inertia;

final class ResultsController
{
    public function __construct(private ResultsAccess $access, private ResultRules $rules, private ResultInputs $inputs, private Deliberations $deliberations) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $juror = ! $actor->hasRole('admin') || ! $actor->canAny([ResultsAccess::MANAGE, ResultsAccess::JURY, ResultsAccess::PUBLISH]);
        abort_if($juror && ! ResultsAccess::sits($actor), 403);
        $filters = $request->validate(['version' => 'nullable|integer', 'rule' => 'nullable|integer', 'run' => 'nullable|integer',
            'result' => 'nullable|integer', 'year' => 'nullable|integer', 'q' => 'nullable|string|max:100',
            'state' => 'nullable|in:prepared,open,approved,published,abandoned']);
        $faculties = $actor->academicFaculties()->pluck('faculties.id');
        $versions = CurriculumVersion::whereNotNull('published_at')->whereNotNull('academic_year_id')
            ->when($faculties->isNotEmpty(), fn ($q) => $q->where(function ($scope) use ($faculties) {
                $scope->where(fn ($legacy) => $legacy->whereNull('program_snapshot->faculty_id')
                    ->whereHas('program', fn ($program) => $program->whereIn('faculty_id', $faculties)));
                foreach ($faculties as $faculty) {
                    $scope->orWhereJsonContains('program_snapshot->faculty_id', (int) $faculty);
                }
            }));
        $seats = AcademicDeliberation::whereJsonContains('jury->ids', $actor->id)->select('academic_result_rule_id');
        $versions->when($juror, fn ($q) => $q->whereIn('id', AcademicResultRule::whereIn('id', $seats)->select('curriculum_version_id')));
        $years = AcademicYear::whereIn('id', (clone $versions)->select('academic_year_id'))->orderByDesc('start_date')->orderByDesc('id')->get(['id', 'title']);
        $versions->when($filters['year'] ?? null, fn ($q, $id) => $q->where('academic_year_id', $id));
        $version = isset($filters['version']) ? (clone $versions)->with('program', 'academicYear')->findOrFail($filters['version']) : null;
        $ruleQuery = AcademicResultRule::whereIn('curriculum_version_id', (clone $versions)->select('id'))
            ->when($juror, fn ($q) => $q->whereIn('id', $seats))
            ->when($version, fn ($q) => $q->where('curriculum_version_id', $version->id));
        $rule = isset($filters['rule']) ? (clone $ruleQuery)->with('version.program')->findOrFail($filters['rule']) : null;
        $runQuery = AcademicDeliberation::whereIn('academic_result_rule_id', (clone $ruleQuery)->select('id'))
            ->when($rule, fn ($q) => $q->where('academic_result_rule_id', $rule->id))
            ->when(! $actor->canAny([ResultsAccess::MANAGE, ResultsAccess::PUBLISH]), fn ($q) => $q->whereJsonContains('jury->ids', $actor->id));
        $run = isset($filters['run']) ? (clone $runQuery)->with('rule')->withCount('results')->findOrFail($filters['run']) : null;
        $rule ??= $run?->rule;
        $version ??= $rule?->version;
        $result = isset($filters['result']) && $run ? $run->results()->findOrFail($filters['result']) : null;
        $appealQuery = ServiceRequest::whereHas('officialResult.run', fn ($q) => $q->whereIn('academic_result_rule_id', (clone $ruleQuery)->select('id'))
            ->when($rule, fn ($q) => $q->where('academic_result_rule_id', $rule->id))
            ->when($run, fn ($q) => $q->whereKey($run->id)));
        $pendingAppeals = (clone $appealQuery)->whereIn('status', ['open', 'under_review', 'admissible', 'investigating'])->count();
        $appeals = $actor->canAny([ResultsAccess::MANAGE, ResultsAccess::PUBLISH])
            ? $appealQuery->with('officialResult:id,reference,academic_deliberation_id')->latest('id')->paginate(15, ['*'], 'appeals_page')->withQueryString()
                ->through(fn ($row) => $row->only(['id', 'result_target', 'body', 'status', 'response', 'result_revision', 'assigned_to', 'created_at']) + ['assigned_name' => $row->assigned_to ? \App\Models\User::find($row->assigned_to)?->full_name : null, 
                    'reference' => $row->officialResult->reference,
                    'run_id' => $row->officialResult->academic_deliberation_id,
                    'url' => $row->result_attachment ? route('dashboard.admin.results.appeal-file', $row) : null,
                ])
            : null;
        $levels = $version?->units()->get(['level_id', 'level_title'])->unique('level_id')->values() ?? [];
        $items = $version?->units()->with('items:id,curriculum_unit_id,name')->get()->flatMap(fn ($unit) => $unit->items->map(fn ($item) => [
            'id' => $item->id, 'title' => $item->name, 'level_id' => $unit->level_id, 'period_code' => $unit->period_code, 'unit' => $unit->name,
        ])) ?? collect();
        $assessments = $version && ! $juror ? AcademicAssessment::whereHas('resource.offering.curriculumItem', fn ($q) => $q->where('curriculum_version_id', $version->id))
            ->with('resource.offering')->orderBy('id')->paginate(25, ['*'], 'sources_page')->withQueryString()
            ->through(fn ($item) => ['id' => $item->id, 'title' => $item->resource->title, 'ec' => $item->resource->offering->curriculum_item_id, 'session' => $item->session_code, 'state' => $item->state])
            : null;
        $manages = $version && ! $juror && $actor->can(ResultsAccess::MANAGE);
        $decisionCount = $run?->results()->whereNull('decision')->count();
        $rows = $run?->results()->when($filters['q'] ?? null, fn ($q, $name) => $q->where(function ($q) use ($name) {
            $q->where('snapshot->matricule', 'like', '%'.$name.'%')->orWhere('snapshot->student', 'like', '%'.$name.'%');
        }))->orderBy('id')->paginate(25, ['*'], 'dossiers_page')->withQueryString()->through(fn ($row) => $this->summary($row, $run));
        $members = $juror || ! $version ? [] : ResultsAccess::eligibleMembers($this->access->faculty($version))
            ->map(fn ($member) => ['id' => $member->id, 'name' => $member->full_name.($member->hasRole('professor') ? ' · enseignant' : ' · administration')]);

        $areas = $actor->delegatedAreas();

        return Inertia::render('dashboard/results/Administration', [
            'filters' => $filters, 'years' => $years, 'permissions' => ['manage' => $actor->can(ResultsAccess::MANAGE), 'publish' => $actor->can(ResultsAccess::PUBLISH), 'jury' => $run ? $this->access->seated($actor, $run) : $juror,
                'assessments' => $actor->can('publish academic content') && ($areas === null || in_array('assessments', $areas, true))],
            'actor' => $actor->id, 'members' => $members, 'versions' => $versions->with('program', 'academicYear')
                ->latest('id')->paginate(20, ['*'], 'versions_page')->withQueryString()->through(fn ($v) => ['id' => $v->id, 'title' => $v->program->name.' · '.$v->code.' · '.$v->academicYear->title]),
            'version' => $version ? $version->only(['id', 'code', 'periods']) : null,
            'levels' => $levels, 'items' => $items, 'assessments' => $assessments,
            'sources' => $version && ! $juror ? $this->sources($version) : [],
            'ordinary_rules' => $manages ? $this->ordinaryRules($version) : [],
            'rules' => $ruleQuery->when($version, fn ($q) => $q->where('curriculum_version_id', $version->id))->latest('id')->paginate(20, ['*'], 'rules_page')->withQueryString()
                ->through(fn ($row) => $row->only(['id', 'code', 'reference', 'session_code', 'approved_at', 'level_id'])),
            'rule' => $rule ? $rule->only(['id', 'code', 'reference', 'session_code', 'approved_at', 'level_id', 'configuration']) + [
                'can_approve' => $actor->can(ResultsAccess::PUBLISH) && $rule->author_id !== $actor->id && $rule->approved_at === null,
                ...($manages && $rule->approved_at ? $this->preparation($rule) : []),
                'periods' => $rule->version->units()->where('level_id', $rule->level_id)->get(['period_code', 'period_name'])
                    ->unique('period_code')->values()->map(fn ($unit) => ['code' => $unit->period_code, 'name' => $unit->period_name]),
            ] : null,
            'runs' => $runQuery->when($filters['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
                ->latest('id')->paginate(8, ['*'], 'runs_page')->withQueryString(),
            'run' => $run ? $run->toArray() + ['minutes_volumes' => ResultDocuments::volumeCount($run->results_count),
                'publisher' => $run->published_by ? User::find($run->published_by, ['id', 'first_name', 'last_name'])?->full_name : null] : null,
            'dossiers' => $rows, 'undecided' => $decisionCount, 'pending_appeals' => $pendingAppeals,
            'result' => $result ? $this->summary($result, $run) + ['snapshot' => $result->snapshot, 'decision_reason' => $result->decision_reason,
                'eligible_decisions' => array_keys(array_filter($run->context['decisions'], fn ($decision) => ResultRules::permitsDecision($decision, $result->snapshot))),
            ] : null,
            'appeals' => $appeals,
        ]);
    }

    /** Numeric assessments that a regulation of this curriculum can count, with the group they concern. */
    private function sources(CurriculumVersion $version): Collection
    {
        return AcademicAssessment::whereNotNull('maximum_points')->where('state', '!=', 'cancelled')
            ->whereHas('resource.offering', fn ($offer) => $offer->where('academic_year_id', $version->academic_year_id)
                ->whereHas('curriculumItem', fn ($item) => $item->where('curriculum_version_id', $version->id)))
            ->with(['resource.offering.group.intake', 'resource.offering.department'])->orderBy('id')->limit(2000)->get()
            ->map(fn ($row) => ['id' => $row->id, 'title' => $row->resource->title, 'ec' => $row->resource->offering->curriculum_item_id,
                'session' => $row->session_code, 'audience' => ResultRules::audience($row->resource->offering)]);
    }

    private function ordinaryRules(CurriculumVersion $version): Collection
    {
        return AcademicResultRule::where('curriculum_version_id', $version->id)->whereNotNull('approved_at')->orderBy('id')->get()
            ->filter(fn ($row) => ! isset($row->configuration['base_rule_id']) && ! isset($row->configuration['period_code']))
            ->map(fn ($row) => $row->only(['id', 'code', 'session_code', 'level_id']))->values();
    }

    /** Choices offered instead of technical identifiers when a jury is prepared. */
    private function preparation(AcademicResultRule $rule): array
    {
        $published = AcademicDeliberation::where('academic_result_rule_id', $rule->id)->where('state', 'published');

        return [
            'publications' => (clone $published)->latest('id')->get()->unique('scope_key')->values()->map(fn ($run) => ['id' => $run->id,
                'label' => 'Jury n°'.$run->id.' · '.($run->context['period_name'] ?? 'Année').' · édition '.$run->edition]),
            'accepted_appeals' => ServiceRequest::where('status', 'accepted')->whereHas('officialResult', fn ($result) => $result->whereIn('academic_deliberation_id', (clone $published)->select('id')))
                ->with('officialResult')->latest('id')->limit(200)->get()->map(fn ($appeal) => ['id' => $appeal->id, 'label' => 'Recours n°'.$appeal->id.' · '.$appeal->officialResult->snapshot['student']]),
            'roster' => ($rule->configuration['allow_equivalence'] ?? false) ? $this->inputs->roster($rule)->with('profile.user')->limit(2000)->get()
                ->map(fn ($entry) => ['id' => $entry->id, 'label' => trim($entry->profile->user->full_name.' '.($entry->matricule ?? $entry->profile->matricule))])->sortBy('label')->values() : [],
        ];
    }

    public function storeRule(ResultCommandRequest $request, CurriculumVersion $version)
    {
        return DashboardFormResponse::run($request->workspace(), function () use ($request, $version) {
            $rule = $this->rules->create($version, $request->user(), $request->validated());

            return DashboardFormResponse::success(route('dashboard.admin.results.index', ['rule' => $rule->id]), 'Règlement de résultats enregistré.');
        });
    }

    public function approveRule(ResultCommandRequest $request, AcademicResultRule $rule)
    {
        $url = $request->workspace();

        return DashboardFormResponse::run($url, function () use ($request, $rule, $url) {
            $this->rules->approve($rule, $request->user(), $request->validated('reason'));

            return DashboardFormResponse::success($url, 'Règlement de résultats approuvé.');
        });
    }

    public function prepare(ResultCommandRequest $request, AcademicResultRule $rule)
    {
        return DashboardFormResponse::run($request->workspace(), function () use ($request, $rule) {
            $run = $this->deliberations->prepare($rule, $request->user(), $request->validated());

            return DashboardFormResponse::success(route('dashboard.admin.results.index', ['run' => $run->id]), 'Délibération préparée.');
        });
    }

    public function decision(ResultCommandRequest $request, AcademicDeliberation $run, AcademicOfficialResult $result)
    {
        $url = $request->workspace();

        return DashboardFormResponse::run($url, function () use ($request, $run, $result, $url) {
            $this->deliberations->decision($run, $result, $request->user(), $request->validated());

            return DashboardFormResponse::success($url, 'Décision du jury enregistrée.');
        });
    }

    public function transition(ResultCommandRequest $request, AcademicDeliberation $run)
    {
        $url = $request->workspace();

        return DashboardFormResponse::run($url, function () use ($request, $run, $url) {
            $this->deliberations->transition($run, $request->user(), $request->validated());

            return DashboardFormResponse::success($url, match ($request->validated('action')) {
                'open' => 'Délibération ouverte.',
                'approve' => 'Délibération approuvée.',
                'publish' => 'Résultats publiés.',
                'abandon' => 'Délibération abandonnée.',
            });
        });
    }

    public function minutes(Request $request, AcademicDeliberation $run, ResultDocuments $documents)
    {
        $actor = $request->user();
        if ($actor->can(ResultsAccess::PUBLISH)) {
            $this->access->staff($actor, $run->context['faculty_id'], ResultsAccess::PUBLISH);
        } else {
            abort_unless($this->access->seated($actor, $run) && ResultsAccess::eligible($actor, (int) $run->context['faculty_id']), 403);
        }

        $data = $request->validate(['volume' => 'nullable|integer|min:1']);

        return $documents->issue($run, $request->user(), 'minutes', volume: (int) ($data['volume'] ?? 1));
    }

    public function export(Request $request, AcademicDeliberation $run)
    {
        $this->access->staff($request->user(), $run->context['faculty_id'], ResultsAccess::PUBLISH);
        abort_unless($run->state === 'published', 404);

        return response()->streamDownload(function () use ($run) {
            $stream = fopen('php://output', 'w');
            $period = $run->context['period_code'] ?? null;
            $gradeColumn = $period === null ? 'Moyenne annuelle' : 'Moyenne · '.$run->context['period_name'];
            fputcsv($stream, ['Référence', 'Matricule', 'Étudiant', $gradeColumn, 'Crédits acquis (centièmes)', 'Décision'], ';', '"', '');
            foreach ($run->results()->orderBy('id')->cursor() as $row) {
                $grade = $period === null ? $row->snapshot['annual'] : ($row->snapshot['periods'][$period]['grade'] ?? null);
                $columns = [$row->reference, $row->snapshot['matricule'], $row->snapshot['student'], $grade,
                    $row->snapshot['credits']['earned'], $run->context['decisions'][$row->decision]['label']];
                fputcsv($stream, array_map(fn ($value) => is_string($value) && preg_match('/^(?:[\t\r\n]|\s*[=+@-])/u', $value) ? "'".$value : $value, $columns), ';', '"', '');
            }
            fclose($stream);
        }, 'resultats-'.$run->reference.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function certified(Request $request, AcademicOfficialResult $result)
    {
        $run = $result->run;
        $this->access->staff($request->user(), $run->context['faculty_id'], ResultsAccess::PUBLISH);
        abort_unless($run->state === 'published', 404);
        $snapshot = $result->snapshot;
        $snapshot['units'] = collect($snapshot['units'])->map(fn ($unit) => Arr::except($unit, ['raw', 'items']) + [
            'items' => collect($unit['items'])->map(fn ($item) => Arr::except($item, ['raw', 'sources', 'recognition'])),
        ]);

        return response()->json([
            'schema_version' => 1, 'reference' => $result->reference, 'edition' => $run->edition, 'published_at' => $run->published_at,
            'academic_enrollment_id' => $result->academic_enrollment_id, 'decision' => $result->decision,
            'context' => $run->context, 'snapshot' => Arr::except($snapshot, ['equivalences', 'anomalies', 'registrations']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function review(ResultCommandRequest $request, ServiceRequest $appeal, ResultAppeals $appeals)
    {
        $url = $request->workspace();

        return DashboardFormResponse::run($url, function () use ($request, $appeal, $appeals, $url) {
            $appeals->decide($appeal, $request->user(), $request->validated());

            return DashboardFormResponse::success($url, 'Décision sur le recours enregistrée.');
        });
    }

    public function appealFile(Request $request, ServiceRequest $appeal, LearningFiles $files)
    {
        abort_unless($appeal->officialResult, 404);
        $this->access->staff($request->user(), $appeal->officialResult->run->context['faculty_id']);
        abort_unless($request->user()->canAny([ResultsAccess::MANAGE, ResultsAccess::PUBLISH]), 403);

        return $files->stream(['path' => $appeal->result_attachment, 'filename' => 'justificatif-'.basename($appeal->result_attachment ?? '')]);
    }

    private function summary(AcademicOfficialResult $row, AcademicDeliberation $run): array
    {
        $period = $run->context['period_code'] ?? null;

        return $row->only(['id', 'reference', 'decision', 'academic_enrollment_id']) + Arr::only($row->snapshot, ['student', 'matricule', 'annual', 'credits', 'anomalies', 'eliminatory']) + [
            'period_grade' => $period === null ? null : ($row->snapshot['periods'][$period]['grade'] ?? null),
        ];
    }
}
