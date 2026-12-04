<?php

namespace App\Modules\Assessment\Infrastructure\Http;

use App\Models\AcademicYear;
use App\Models\Student\AcademicAssessment;
use App\Models\Student\AcademicOffering;
use App\Models\Student\AcademicResource;
use App\Models\Student\AcademicSubmission;
use App\Models\Student\AssessmentHandoff;
use App\Models\Student\AssessmentRecord;
use App\Models\Student\ContentSection;
use App\Modules\Assessment\Application\AssessmentAccess;
use App\Modules\Assessment\Application\AssessmentCopies;
use App\Modules\Assessment\Application\AssessmentCorrections;
use App\Modules\Assessment\Application\AssessmentDraftOptions;
use App\Modules\Assessment\Application\AssessmentParticipantFilters;
use App\Modules\Assessment\Application\AssessmentWorkflow;
use App\Modules\Teaching\Application\Services\CourseAudience;
use App\Modules\Teaching\Application\Services\LearningAccess;
use App\Modules\Teaching\Application\Services\LearningFiles;
use App\Support\DashboardFormResponse;
use App\Support\DocumentUploadLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class AssessmentController
{
    private const REASON = 'required|string|min:5|max:1000';

    private const REVISION = 'required|integer|min:1';

    public function __construct(
        private AssessmentAccess $access,
        private AssessmentWorkflow $workflow,
        private AssessmentCorrections $corrections,
        private AssessmentDraftOptions $draftOptions,
        private AssessmentParticipantFilters $participantFilters,
    ) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $filter = $request->validate([
            'q' => 'nullable|string|max:180', 'year' => 'nullable|integer', 'offering' => 'nullable|integer',
            'resource' => 'nullable|integer', 'record' => 'nullable|integer', 'copy_version' => 'nullable|integer|min:1',
            'state' => 'nullable|in:draft,published,closed,cancelled', 'category' => 'nullable|string|max:60',
            'correction' => 'nullable|in:draft,finalized,validated', 'participation' => ['nullable', Rule::in(AssessmentRecord::PARTICIPATION)],
            'from_gradebook' => 'nullable|boolean', 'gradebook_semester' => 'nullable|in:all,1,2',
            'grades_students_page' => 'nullable|integer|min:1', 'grades_assessments_page' => 'nullable|integer|min:1',
            'participant_q' => 'nullable|string|max:100',
            'participant_group' => ['nullable', AssessmentParticipantFilters::GROUP_RULE],
        ]);
        $scope = $this->access->scope($actor);
        $offer = isset($filter['offering']) ? (clone $scope)->findOrFail($filter['offering']) : null;
        $resource = isset($filter['resource']) ? AcademicResource::with(['offering.course', 'session', 'assessment'])->findOrFail($filter['resource']) : null;
        if ($resource) {
            $this->access->read($actor, $resource->offering);
            abort_unless($resource->assessment && (! $offer || $offer->id === $resource->academic_offering_id), 404);
            $offer = $resource->offering;
        }
        $assessment = $resource?->assessment;
        $prefix = $request->routeIs('dashboard.admin.*') ? 'dashboard.admin.assessments.' : 'dashboard.teaching.assessments.';
        $gradebookUrl = $offer && $prefix === 'dashboard.teaching.assessments.' && ($filter['from_gradebook'] ?? false)
            ? route('dashboard.teaching.index', [
                'view' => 'courses', 'offering' => $offer->id, 'tab' => 'grades', 'year' => $offer->academic_year_id,
                'semester' => $filter['gradebook_semester'] ?? 'all',
            ] + Arr::only($filter, ['grades_students_page', 'grades_assessments_page']), false)
            : null;
        $offerList = (clone $scope)->when($filter['year'] ?? null, fn ($q, $id) => $q->where('academic_year_id', $id));
        $list = AcademicAssessment::whereHas('resource', fn ($q) => $q->whereIn('academic_offering_id', (clone $offerList)->select('id'))
            ->when($offer, fn ($q) => $q->where('academic_offering_id', $offer->id))
            ->when($filter['q'] ?? null, fn ($q, $term) => $q->where('title', 'like', '%'.$term.'%')))
            ->when($filter['category'] ?? null, fn ($q, $category) => $q->where('category', $category));
        $records = $assessment ? $this->participantFilters->records($assessment, $filter) : null;
        $record = isset($filter['record']) && $assessment ? $assessment->records()->with(['group', 'enrollment.profile.user', 'enrollment.group.intake'])->findOrFail($filter['record']) : null;
        $copy = $record ? AcademicSubmission::where('academic_resource_id', $resource->id)
            ->where('academic_enrollment_id', $record->group?->leader_enrollment_id ?? $record->academic_enrollment_id)->first() : null;
        $history = $record?->history()->orderByDesc('revision')->paginate(10, ['*'], 'history_page')->withQueryString()
            ->through(fn ($version) => [
                'revision' => $version->revision, 'created_at' => $version->created_at,
                'snapshot' => Arr::except($version->snapshot, ['feedback_path']),
                'file_url' => empty($version->snapshot['feedback_path']) ? null : route($prefix.'feedback', [$resource, $record, 'version' => $version->revision]),
            ]);
        $recordRow = fn ($row) => $row->only(['id', 'participation', 'correction_state', 'revision', 'points', 'adjustment',
            'criterion_points', 'feedback', 'feedback_filename', 'released_at', 'academic_enrollment_id']) + [
                'name' => $row->enrollment?->profile?->user?->full_name,
                'group' => $row->group?->label, 'group_points' => $row->group?->shared_points,
                'academic_group' => CourseAudience::groupLabel($row->enrollment?->group),
                'matricule' => $row->enrollment?->matricule ?? $row->enrollment?->profile?->matricule,
            ];
        $copyVersion = $copy ? (int) ($filter['copy_version'] ?? $copy->version) : null;
        $snapshot = $copy ? app(AssessmentCopies::class)->snapshot($copy, $copyVersion) : null;
        $groupCandidates = $assessment && $assessment->group_work && in_array($assessment->state, ['draft', 'published'], true)
            ? app(CourseAudience::class)->roster($offer)->whereNotIn('id', $assessment->records()->select('academic_enrollment_id'))
                ->with('profile.user')->orderBy('id')->paginate(25, ['*'], 'candidates_page')->withQueryString()
                ->through(fn ($entry) => ['id' => $entry->id, 'name' => $entry->profile?->user?->full_name])
            : null;
        $stateCounts = (clone $list)->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state');
        $workCounts = ($assessment ? $assessment->records() : AssessmentRecord::whereIn('academic_assessment_id', (clone $list)->select('id')))
            ->selectRaw('correction_state, count(*) as total')->groupBy('correction_state')->pluck('total', 'correction_state');
        $published = (clone $list)->where('state', 'published');
        $upcoming = (clone $published)->whereHas('resource', fn ($q) => $q->where('opens_at', '>', now()))->count();
        $open = $published->whereHas('resource', fn ($q) => $q->where('opens_at', '<=', now())->where('closes_at', '>=', now()))->count();
        $offer?->loadMissing(['course', 'academicYear', 'group.intake']);
        $offerTitle = fn (AcademicOffering $offering) => implode(' · ', array_filter([
            $offering->course?->title, $offering->academicYear?->title, $offering->group?->intake?->name,
        ]));
        $canEdit = $offer && app(LearningAccess::class)->canManage($actor, $offer);
        $draftOptions = $resource ? $this->draftOptions->presentation($resource) : [];
        if (! empty($draftOptions['subject'])) {
            $draftOptions['subject']['download_url'] = route($prefix.'subject', $resource->id, false);
        }

        return Inertia::render('dashboard/teaching/Assessments', [
            'prefix' => $prefix, 'admin' => $actor->hasRole('admin'), 'canEdit' => $canEdit, 'filters' => $filter, 'offering' => $offer?->id,
            'offering_title' => $offer ? $offerTitle($offer) : null,
            'years' => AcademicYear::whereIn('id', (clone $scope)->select('academic_year_id'))
                ->orderByDesc('start_date')->orderByDesc('id')->get(['id', 'title']),
            'gradebook_url' => $gradebookUrl,
            'draft_options' => $this->draftOptions->formConfig(),
            'participant_groups' => $assessment ? $this->participantFilters->groups($assessment) : [],
            'categories' => config('assessment.categories'), 'participation' => AssessmentRecord::PARTICIPATION,
            'participation_summary' => $assessment ? $this->participationSummary($assessment, $resource) : null,
            'state_counts' => $stateCounts, 'work_counts' => $workCounts, 'upcoming_count' => $upcoming, 'open_count' => $open,
            'offers' => $offerList->with(['course', 'academicYear', 'group.intake'])->orderByDesc('academic_year_id')->orderBy('id')
                ->paginate(20, ['*'], 'offers_page')->withQueryString()->through(fn ($offer) => [
                    'id' => $offer->id, 'title' => $offerTitle($offer),
                ]),
            'sessions' => $canEdit ? $offer->sessions()->whereNull('cancelled_at')->orderByDesc('starts_at')->paginate(25, ['id', 'room', 'starts_at', 'is_published'], 'sessions_page')->withQueryString() : null,
            'sections' => $canEdit ? ContentSection::where('academic_offering_id', $offer->id)->orderBy('position')->get(['id', 'title']) : [],
            'items' => $list->when($filter['state'] ?? null, fn ($q, $state) => $q->where('state', $state))->with('resource.offering.course')
                ->latest('id')->paginate(20)->withQueryString()->through(fn ($item) => $this->summary($item)),
            'selected' => $assessment ? $this->summary($assessment) + [
                'body' => $resource->body, 'objectives' => $assessment->objectives, 'attempt_limit' => $assessment->attempt_limit,
                'late_minutes' => $assessment->late_minutes, 'maximum_points' => $assessment->maximum_points, 'weight' => $assessment->weight,
                'group_work' => $assessment->group_work, 'feedback_policy' => $assessment->feedback_policy, 'rubric' => $assessment->rubric,
                'academic_session_id' => $resource->academic_session_id, 'academic_content_section_id' => $resource->academic_content_section_id,
                'session' => $resource->session?->only(['id', 'starts_at', 'ends_at', 'room', 'is_published', 'cancelled_at']),
                'scheduled_publish_notify' => (bool) $assessment->scheduled_publish_notify,
                'scheduled_publish_error' => $assessment->scheduled_publish_error,
            ] + $draftOptions : null,
            'groups' => $assessment?->groups()->orderBy('id')->paginate(20, ['*'], 'groups_page')->withQueryString(),
            'records' => $records?->orderBy('id')->paginate(25, ['*'], 'records_page')->withQueryString()->through($recordRow),
            'record' => $record ? $recordRow($record) : null, 'history' => $history, 'candidates' => $groupCandidates,
            'copy' => $snapshot ? Arr::except($snapshot, ['path']) + [
                'version' => $copyVersion, 'current_version' => $copy->version,
                'download_url' => $snapshot['path'] ? route($prefix.'copy', [$resource, $record, 'version' => $copyVersion]) : null,
            ] : null,
        ]);
    }

    public function store(Request $request, AcademicOffering $offering)
    {
        return DashboardFormResponse::run($this->url($request, $offering->id), function () use ($request, $offering) {
            $resource = $this->draftOptions->save($this->workflow, $offering, $request->user(), $request->validate($this->draftRules()), subject: $request->file('subject'));

            return DashboardFormResponse::success($this->url($request, $offering->id, $resource->id), 'Brouillon de l’évaluation enregistré.');
        });
    }

    public function edit(Request $request, AcademicResource $resource)
    {
        $url = $this->url($request, $resource->academic_offering_id, $resource->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $url) {
            $this->draftOptions->save($this->workflow, $resource->offering, $request->user(), $request->validate($this->draftRules() + [
                'revision' => self::REVISION, 'reason' => self::REASON,
            ]), resource: $resource, subject: $request->file('subject'));

            return DashboardFormResponse::success($url, 'Brouillon enregistré.');
        });
    }

    public function lifecycle(Request $request, AcademicResource $resource)
    {
        $url = $this->url($request, $resource->academic_offering_id, $resource->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $url) {
            $data = $request->validate([
                'action' => 'required|in:publish,close,cancel,schedule', 'revision' => self::REVISION, 'reason' => self::REASON, 'notify' => 'boolean',
                'scheduled_publish_at' => 'present_if:action,schedule|nullable|date_format:Y-m-d\\TH:i', 'scheduled_publish_notify' => 'boolean',
            ]);
            $this->workflow->lifecycle($resource, $request->user(), $data);

            return DashboardFormResponse::success($url, match ($data['action']) {
                'publish' => 'Évaluation publiée.',
                'close' => 'Évaluation clôturée.',
                'cancel' => 'Évaluation annulée.',
                'schedule' => isset($data['scheduled_publish_at']) ? 'Publication programmée.' : 'Programmation retirée.',
            });
        });
    }

    public function group(Request $request, AcademicResource $resource)
    {
        $url = $this->url($request, $resource->academic_offering_id, $resource->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $url) {
            $this->workflow->group($resource, $request->user(), $request->validate([
                'label' => 'required|string|max:120', 'leader' => 'required|integer|min:1', 'members' => 'required|array|min:2|max:50',
                'members.*' => 'required|integer|min:1|distinct', 'revision' => self::REVISION, 'reason' => self::REASON,
            ]));

            return DashboardFormResponse::success($url, 'Groupe d’évaluation enregistré.');
        });
    }

    public function groupScore(Request $request, AcademicResource $resource, int $group)
    {
        $url = $this->url($request, $resource->academic_offering_id, $resource->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $group, $url) {
            $this->corrections->groupScore($resource, $request->user(), $group, $request->validate([
                'points' => 'nullable|string|max:12', 'feedback' => 'nullable|string|max:20000', 'revision' => self::REVISION, 'reason' => self::REASON,
            ]));

            return DashboardFormResponse::success($url, 'Correction du groupe enregistrée.');
        });
    }

    public function correct(Request $request, AcademicResource $resource, AssessmentRecord $record)
    {
        $this->access->write($request->user(), $resource->offering);
        $url = $this->url($request, $resource->academic_offering_id, $resource->id, $record->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $record, $url) {
            $this->corrections->save($resource, $request->user(), $record, $request->validate([
                'participation' => ['required', Rule::in(AssessmentRecord::PARTICIPATION)], 'points' => 'nullable|string|max:12',
                'adjustment' => 'nullable|string|max:12', 'criteria' => 'nullable|array|max:20', 'criteria.*' => 'nullable|string|max:12',
                'feedback' => 'nullable|string|max:20000', 'file' => 'nullable|file|max:'.DocumentUploadLimit::kilobytes(),
                'revision' => self::REVISION, 'reason' => self::REASON,
            ]), $request->file('file'));

            return DashboardFormResponse::success($url, 'Correction enregistrée.');
        });
    }

    public function record(Request $request, AcademicResource $resource, AssessmentRecord $record)
    {
        $url = $this->url($request, $resource->academic_offering_id, $resource->id, $record->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $record, $url) {
            $data = $request->validate([
                'action' => 'required|in:finalize,reopen', 'revision' => self::REVISION, 'reason' => self::REASON,
            ]);
            $this->corrections->record($resource, $request->user(), $record, $data);

            return DashboardFormResponse::success($url, $data['action'] === 'finalize' ? 'Correction finalisée.' : 'Correction rouverte.');
        });
    }

    public function batch(Request $request, AcademicResource $resource)
    {
        $url = $this->url($request, $resource->academic_offering_id, $resource->id);

        return DashboardFormResponse::run($url, function () use ($request, $resource, $url) {
            $data = $request->validate([
                'action' => 'required|in:validate,release', 'revision' => self::REVISION, 'reason' => self::REASON, 'notify' => 'boolean',
            ]);
            $this->corrections->batch($resource, $request->user(), $data);

            return DashboardFormResponse::success($url, $data['action'] === 'validate' ? 'Corrections validées.' : 'Corrections publiées.');
        });
    }

    private function url(Request $request, int $offering, ?int $resource = null, ?int $record = null): string
    {
        $context = Validator::make($request->query(), [
            'year' => 'nullable|integer', 'from_gradebook' => 'nullable|boolean', 'gradebook_semester' => 'nullable|in:all,1,2',
            'grades_students_page' => 'nullable|integer|min:1', 'grades_assessments_page' => 'nullable|integer|min:1',
            'participant_q' => 'nullable|string|max:100',
            'participant_group' => ['nullable', AssessmentParticipantFilters::GROUP_RULE],
        ]);
        $parameters = ['offering' => $offering, 'resource' => $resource, 'record' => $record] + ($context->passes() ? $context->validated() : []);

        return route($request->routeIs('dashboard.admin.*') ? 'dashboard.admin.assessments.index' : 'dashboard.teaching.assessments.index', $parameters);
    }

    public function copy(Request $request, AcademicResource $resource, AssessmentRecord $record, AssessmentCopies $copies)
    {
        $this->access->read($request->user(), $resource->offering);
        $record = $resource->assessment()->firstOrFail()->records()->with('group')->findOrFail($record->id);
        $data = $request->validate(['version' => 'nullable|integer|min:1']);
        $submission = AcademicSubmission::where('academic_resource_id', $resource->id)
            ->where('academic_enrollment_id', $record->group?->leader_enrollment_id ?? $record->academic_enrollment_id)->firstOrFail();

        return $copies->download($submission, isset($data['version']) ? (int) $data['version'] : null);
    }

    public function subject(Request $request, AcademicResource $resource, LearningFiles $files)
    {
        $this->access->read($request->user(), $resource->offering);
        abort_unless($resource->assessment()->exists() && $resource->path, 404);

        return $files->stream($resource->only(AcademicResource::EDITION_FIELDS));
    }

    public function feedback(Request $request, AcademicResource $resource, AssessmentRecord $record, LearningFiles $files)
    {
        $this->access->read($request->user(), $resource->offering);
        $record = $resource->assessment()->firstOrFail()->records()->findOrFail($record->id);
        $data = $request->validate(['version' => 'nullable|integer|min:1']);
        $edition = isset($data['version']) ? $record->history()->where('revision', $data['version'])->firstOrFail()->snapshot
            : $record->only(['feedback_path', 'feedback_filename']);

        return $files->stream(['path' => $edition['feedback_path'], 'filename' => $edition['feedback_filename']]);
    }

    public function handoff(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->hasRole('admin'), 403);
        $scope = $this->access->scope($actor);
        $data = $request->validate(['after' => 'nullable|integer|min:0']);

        $transmissions = AssessmentHandoff::where('id', '>', $data['after'] ?? 0)
            ->whereHas('record.assessment.resource', fn ($query) => $query->whereIn('academic_offering_id', $scope->select('id')));
        if (! $request->header('X-Inertia') && $request->prefers(['application/json', 'text/html']) !== 'text/html') {
            return response()->json($transmissions->orderBy('id')->limit(100)->get(['id', 'payload']))
                ->header('Cache-Control', 'private, no-store');
        }

        $page = $transmissions->with(['record.enrollment:id,matricule', 'record.assessment.resource.offering.course:id,title'])
            ->orderByDesc('id')->paginate(20)->withQueryString()->through(function (AssessmentHandoff $handoff) {
                $record = $handoff->record;
                $resource = $record->assessment->resource;
                $snapshot = $handoff->payload;

                return [
                    'id' => $handoff->id, 'revision' => (int) $handoff->revision,
                    'current' => $record->correction_state === 'validated' && (int) $record->revision === (int) $handoff->revision,
                    'assessment' => $resource->title, 'course' => $resource->offering->course?->title,
                    'student' => $record->enrollment->matricule ?? 'Inscription n° '.$record->academic_enrollment_id,
                    'session' => $snapshot['session_code'] ?? null, 'participation' => $snapshot['participation'] ?? null,
                    'points' => $snapshot['points_hundredths'] ?? null, 'maximum' => $snapshot['maximum_points_hundredths'] ?? null,
                    'validated_at' => $snapshot['validated_at'] ?? $handoff->created_at?->toISOString(),
                    'assessment_url' => route('dashboard.admin.assessments.index', ['resource' => $resource->id, 'record' => $record->id], false),
                ];
            });

        return Inertia::render('dashboard/teaching/AssessmentHandoffs', ['transmissions' => $page]);
    }

    /**
     * What the participant list really counts. A participant row exists only once a copy is handed in, or for everybody
     * when the assessment is closed (or groups are formed): while it is open, rows are handed-in copies, not the audience.
     *
     * @return array{concerned: int|null, frozen: bool, handed_in: int, to_correct: int, corrected: int, missing: int, excused: int}
     */
    private function participationSummary(AcademicAssessment $assessment, AcademicResource $resource): array
    {
        $counts = $assessment->records()->selectRaw('participation, correction_state, count(*) as total')
            ->groupBy('participation', 'correction_state')->get();
        $sum = fn (callable $keep) => (int) $counts->filter($keep)->sum('total');
        $scored = fn ($row) => in_array($row->participation, AssessmentRecord::SCORED, true);

        return [
            // Counted for a published or closed assessment only: a draft has no audience yet.
            'concerned' => in_array($assessment->state, ['draft', 'cancelled'], true) ? null : $this->workflow->eligibleCount($resource),
            'frozen' => $assessment->closed_at !== null,
            'handed_in' => $sum($scored),
            'to_correct' => $sum(fn ($row) => $scored($row) && $row->correction_state === 'draft'),
            'corrected' => $sum(fn ($row) => in_array($row->correction_state, ['finalized', 'validated'], true)),
            'missing' => $sum(fn ($row) => in_array($row->participation, ['not_submitted', 'absent'], true)),
            'excused' => $sum(fn ($row) => in_array($row->participation, ['excused', 'exempt'], true)),
        ];
    }

    private function summary(AcademicAssessment $item): array
    {
        return $item->only(['id', 'state', 'category', 'session_code', 'modality', 'revision']) + [
            'resource_id' => $item->academic_resource_id, 'offering_id' => $item->resource->academic_offering_id,
            'title' => $item->resource->title, 'course' => $item->resource->offering->course?->title,
            'opens_at' => $item->resource->opens_at, 'closes_at' => $item->resource->closes_at,
            'scheduled_publish_at' => $item->scheduled_publish_at?->toISOString(),
            'scheduled_publish_blocked' => $item->scheduled_publish_error !== null,
        ];
    }

    private function draftRules(): array
    {
        return [
            'title' => 'required|string|max:180', 'body' => 'nullable|string|max:20000', 'objectives' => 'nullable|string|max:5000',
            'category' => ['required', Rule::in(array_keys(config('assessment.categories')))], 'session_code' => 'required|alpha_dash:ascii|max:60',
            'modality' => 'required|in:submission,in_person', 'opens_at' => 'nullable|date', 'closes_at' => 'nullable|date',
            'scheduled_publish_at' => 'nullable|date_format:Y-m-d\TH:i', 'scheduled_publish_notify' => 'boolean',
            'academic_session_id' => 'nullable|integer|min:1', 'academic_content_section_id' => 'nullable|integer|min:1',
            'maximum_points' => 'nullable|string|max:12', 'weight' => 'nullable|string|max:12',
            'attempt_limit' => 'required|integer|between:1,20', 'late_minutes' => 'required|integer|between:0,10080',
            'group_work' => 'required|boolean', 'feedback_policy' => 'required|in:finalized,validated',
            'rubric' => 'nullable|array|max:20', 'rubric.*.label' => 'required|string|max:120', 'rubric.*.maximum' => 'required|string|max:12',
        ] + $this->draftOptions->rules();
    }
}
