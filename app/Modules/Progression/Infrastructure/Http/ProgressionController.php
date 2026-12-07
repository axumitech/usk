<?php

namespace App\Modules\Progression\Infrastructure\Http;

use App\Models\AcademicStructure\CurriculumItem;
use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\AcademicYear;
use App\Models\Level;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicLifecycleCase;
use App\Models\Student\AcademicOffering;
use App\Models\Student\AcademicProgression;
use App\Modules\Progression\Application\AcademicLifecycle;
use App\Modules\Progression\Application\ProgressionEvidence;
use App\Modules\Progression\Application\RetakeAssignments;
use App\Modules\Student\Application\Services\AcademicStaffScope;
use App\Modules\Teaching\Application\Services\CourseAudience;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class ProgressionController
{
    public function index(Request $request, ProgressionEvidence $evidence)
    {
        $actor = $request->user();
        abort_unless($actor->canAny([AcademicLifecycle::MANAGE, AcademicLifecycle::APPROVE, 'publish academic content', 'manage academic access']), 403);
        $filters = $request->validate([
            'academic' => 'nullable|integer|min:1', 'year' => 'nullable|integer|min:1', 'q' => 'nullable|string|max:80',
            'kind' => ['nullable', Rule::in(AcademicLifecycleCase::KINDS)], 'status' => 'nullable|in:open,correction,approved,refused',
        ]);
        $entries = AcademicStaffScope::apply(AcademicEnrollment::query(), $actor);
        $load = ['profile.user', 'level.faculty', 'academicYear', 'curriculumVersion', 'application'];
        $entry = isset($filters['academic']) ? (clone $entries)->with($load)->findOrFail($filters['academic'])
            // An exact matricule opens the student's latest enrollment, so nobody has to know its internal number.
            : (isset($filters['q']) ? (clone $entries)->with($load)->where('matricule', trim($filters['q']))
                ->when($filters['year'] ?? null, fn ($q, $year) => $q->where('academic_year_id', $year))->latest('id')->first() : null);
        $allowed = (clone $entries)->when($filters['year'] ?? null, fn ($q, $year) => $q->where('academic_year_id', $year))
            ->when($entry, fn ($q) => $q->whereKey($entry->id))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('matricule', 'like', '%'.$term.'%'))->select('academic_enrollments.id');
        $cases = AcademicLifecycleCase::whereIn('academic_enrollment_id', clone $allowed)
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind));
        $check = $entry ? $evidence->evaluate($entry) : null;
        $progressions = AcademicProgression::whereIn('source_enrollment_id', clone $allowed)->with(['level', 'academicYear', 'target', 'retakeAssignments.registration']);

        return Inertia::render('dashboard/studentAcademic/Progression', [
            'filters' => $filters, 'actor' => $actor->id,
            // Lists shown in the filters and forms, so that nobody types an internal identifier.
            'choices' => [
                'years' => AcademicYear::latest('start_date')->get(['id', 'title'])->map(fn ($year) => ['value' => $year->id, 'label' => $year->title]),
                'levels' => Level::with('faculty:id,name')->orderBy('title')->get(['id', 'title', 'faculty_id'])
                    ->map(fn ($level) => ['value' => $level->id, 'label' => trim($level->title.' · '.$level->faculty?->name, ' ·')]),
                'versions' => CurriculumVersion::with('academicYear:id,title')->where('status', 'published')->orderBy('code')->get(['id', 'code', 'name', 'academic_year_id'])
                    ->map(fn ($version) => ['value' => $version->id, 'label' => trim($version->code.' · '.$version->name.' · '.$version->academicYear?->title, ' ·')]),
            ],
            'abilities' => ['manage' => $actor->can(AcademicLifecycle::MANAGE), 'approve' => $actor->can(AcademicLifecycle::APPROVE),
                'graduation' => $actor->can(AcademicLifecycle::GRADUATE), 'register' => $actor->can('manage academic access')],
            'entry' => $entry ? [
                'id' => $entry->id, 'name' => $entry->profile->user->full_name, 'matricule' => $entry->matricule ?? $entry->profile->matricule,
                'level' => $entry->level->title, 'year' => $entry->academicYear->title,
                'program' => $entry->curriculumVersion?->program_snapshot['name'] ?? null,
                'status' => $check['status'], 'mode' => $check['mode'], 'result' => $check['result']?->reference,
                'can_finish' => ! empty($check['decision']['completion_credits']),
            ] : null,
            'counts' => (clone $cases)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'cases' => $cases->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->latest('id')->paginate(20, ['*'], 'cases_page')->withQueryString()->through(fn ($case) => $case->only(['id', 'reference', 'academic_enrollment_id', 'author_id', 'kind', 'status', 'revision', 'reason', 'response', 'decided_at', 'decided_by', 'target_enrollment_id'])
                    + ['decided_by_name' => $case->decided_by ? \App\Models\User::find($case->decided_by)?->full_name : null,
                        'student' => \App\Models\Student\AcademicEnrollment::with('profile.user')->find($case->academic_enrollment_id)?->profile?->user?->full_name]
                    + ['requested' => $case->context['request'], 'completion' => $case->context['completion'] ?? $case->context['prepared_completion'] ?? null]),
            'progressions' => $progressions->latest('id')->paginate(20, ['*'], 'decisions_page')->withQueryString()->through(fn ($decision) => [
                'id' => $decision->id, 'academic' => $decision->source_enrollment_id, 'student' => $decision->source?->profile?->user?->full_name, 'kind' => $decision->kind, 'level' => $decision->level->title,
                'year' => $decision->academicYear->title, 'target' => $decision->target?->id, 'target_status' => $decision->target?->enrollment_status,
                'retakes' => $decision->decision_snapshot['retakes'] ?? [], 'due_on' => $decision->decision_snapshot['due_on'] ?? null,
                'assigned_items' => $decision->retakeAssignments->filter(fn ($row) => $row->registration->withdrawn_at === null)->pluck('source_item_id')->values(),
                'retake_offers' => $this->retakeOffers($decision),
            ]),
        ]);
    }

    public function propose(Request $request, AcademicEnrollment $academic, AcademicLifecycle $lifecycle)
    {
        $data = $this->proposal($request, ['operation_key' => 'required|uuid']);
        $lifecycle->propose($academic, $request->user(), $data);

        return back(303)->with('success', 'Dossier de parcours enregistré.');
    }

    public function revise(Request $request, AcademicLifecycleCase $case, AcademicLifecycle $lifecycle)
    {
        $request->merge(['kind' => $case->kind]);
        $data = $this->proposal($request, ['revision' => 'required|integer|min:1']);
        $lifecycle->revise($case, $request->user(), $data);

        return back(303)->with('success', 'Dossier soumis à nouveau.');
    }

    private function proposal(Request $request, array $command): array
    {
        return $request->validate($command + [
            'kind' => ['required', Rule::in(AcademicLifecycleCase::KINDS)], 'reason' => 'required|string|min:10|max:1000',
            'level_id' => 'nullable|required_if:kind,reorientation|integer|min:1',
            'year_id' => 'nullable|required_if:kind,resumption|integer|min:1',
            'version_id' => 'nullable|required_if:kind,resumption,reorientation|integer|min:1',
            'application_id' => 'nullable|required_if:kind,cycle|integer|min:1', 'evidence' => 'nullable|required_if:kind,external_transfer|string|min:5|max:500',
        ]);
    }

    public function decide(Request $request, AcademicLifecycleCase $case, AcademicLifecycle $lifecycle)
    {
        $data = $request->validate(['action' => 'required|in:approve,refuse,correct', 'revision' => 'required|integer|min:1', 'reason' => 'required|string|min:10|max:1000']);
        $lifecycle->decide($case, $request->user(), $data);

        return back(303)->with('success', 'Décision de parcours enregistrée.');
    }

    public function retake(Request $request, AcademicProgression $progression, RetakeAssignments $assignments)
    {
        $data = $request->validate(['offering_id' => 'required|integer|min:1', 'item_id' => 'required|integer|min:1', 'reason' => 'required|string|min:10|max:1000']);
        $assignments->assign($progression, AcademicOffering::findOrFail($data['offering_id']), $request->user(), (int) $data['item_id'], $data['reason']);

        return back(303)->with('success', 'Matière rattachée à une inscription pédagogique.');
    }
    /**
     * Offres compatibles pour chaque matière à reprendre : même cours, année et maquette de l’inscription cible.
     * La personne choisit un cours dans une liste au lieu de saisir un numéro d’offre ; le contrôle serveur reste inchangé.
     *
     * @return array<int, list<array{id: int, label: string}>>
     */
    private function retakeOffers(AcademicProgression $decision): array
    {
        $target = $decision->target;
        $items = collect($decision->decision_snapshot['retakes'] ?? [])->pluck('item_id')->filter();
        if (! $target || $target->enrollment_status !== 'confirmed' || $items->isEmpty()) {
            return [];
        }
        $sources = CurriculumItem::whereIn('id', $items)->pluck('source_course_id', 'id');
        $offers = AcademicOffering::with(['course:id,title', 'group.intake', 'professor', 'curriculumItem:id,source_course_id,curriculum_version_id'])
            ->where('academic_year_id', $target->academic_year_id)->whereNull('archived_at')
            ->whereHas('curriculumItem', fn ($q) => $q->where('curriculum_version_id', $target->curriculum_version_id)->whereIn('source_course_id', $sources->filter()->values()))
            ->orderBy('id')->get();

        return $sources->map(fn ($source) => $offers->filter(fn ($offer) => $offer->curriculumItem?->source_course_id === $source)
            ->map(fn ($offer) => ['id' => $offer->id, 'label' => implode(' · ', array_filter([
                $offer->course?->title,
                CourseAudience::groupLabel($offer->group),
                $offer->professor?->full_name,
                $offer->is_published ? null : 'non publiée',
            ]))])->values()->all())->all();
    }
}
