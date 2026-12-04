<?php

namespace App\Modules\Student\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Student\StudentProfile;
use App\Modules\Student\Application\Services\PedagogicalInterventions;
use App\Support\DashboardFormResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class PedagogicalInterventionController extends Controller
{
    public function index(Request $request, PedagogicalInterventions $interventions)
    {
        $this->guard($request);
        $filters = $request->validate([
            'year' => 'nullable|integer|exists:academic_years,id',
            'category' => ['nullable', Rule::in(array_keys(PedagogicalInterventions::CATEGORIES))],
        ]);
        $year = isset($filters['year']) ? AcademicYear::findOrFail($filters['year'])
            : (AcademicYear::where('status', 'open')->orderByDesc('start_date')->first() ?? AcademicYear::orderByDesc('start_date')->first());
        $counts = $year ? $interventions->counts($request->user(), $year) : [];
        $category = $filters['category'] ?? collect($counts)->filter()->keys()->first() ?? 'group';

        return Inertia::render('dashboard/studentAcademic/Interventions', [
            'years' => AcademicYear::orderByDesc('start_date')->get(['id', 'title', 'status']),
            'year' => $year?->only(['id', 'title', 'status']),
            'categories' => collect(PedagogicalInterventions::CATEGORIES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => $counts[$key] ?? 0])->values(),
            'category' => $category,
            'entries' => $year ? $interventions->query($request->user(), $year, $category)
                ->with(['profile.user', 'level.faculty', 'curriculumVersion', 'promotion.program', 'admissionCohort', 'group.intake', 'department', 'academicYear'])
                ->orderBy('academic_enrollments.id')->paginate(50)->withQueryString()->through(fn ($entry) => $interventions->row($entry)) : null,
            'missingOfferings' => $year ? $interventions->missingOfferings($request->user(), $year) : [],
        ]);
    }

    public function synchronise(Request $request, AcademicYear $year, PedagogicalInterventions $interventions)
    {
        $this->guard($request);
        $url = $this->url($request, $year);

        return DashboardFormResponse::run($url, function () use ($request, $year, $interventions, $url) {
            $data = $this->selection($request);
            $result = $interventions->synchronise($request->user(), $year, $data['enrollments'], $data['reason']);
            $message = $result['processed'].' dossier(s) traité(s) : '.$result['groups'].' groupe(s) affecté(s), '.$result['registered'].' inscription(s) pédagogique(s) ajoutée(s).';

            return DashboardFormResponse::success($url, $result['remaining'] > 0
                ? $message.' '.$result['remaining'].' dossier(s) demandent encore une vérification (prérequis).' : $message);
        });
    }

    public function group(Request $request, AcademicYear $year, PedagogicalInterventions $interventions)
    {
        $this->guard($request);
        $url = $this->url($request, $year);

        return DashboardFormResponse::run($url, function () use ($request, $year, $interventions, $url) {
            $data = $this->selection($request) + $request->validate(['class_id' => 'required|integer|exists:classes,id']);
            $count = $interventions->assignGroup($request->user(), $year, $data['enrollments'], (int) $data['class_id'], $data['reason']);

            return DashboardFormResponse::success($url, $count.' étudiant(s) affecté(s) au groupe. Les inscriptions pédagogiques sont à jour.');
        });
    }

    private function guard(Request $request): void
    {
        Gate::authorize('viewAny', StudentProfile::class);
        abort_unless($request->user()->can('manage academic access'), 403);
    }

    private function selection(Request $request): array
    {
        return $request->validate([
            'enrollments' => 'required|array|min:1|max:'.PedagogicalInterventions::BULK_LIMIT,
            'enrollments.*' => 'required|integer|distinct',
            'reason' => 'required|string|min:10|max:1000',
        ], ['enrollments.required' => 'Sélectionnez au moins un étudiant.']);
    }

    private function url(Request $request, AcademicYear $year): string
    {
        $category = array_key_exists((string) $request->input('category'), PedagogicalInterventions::CATEGORIES) ? $request->input('category') : null;

        return route('dashboard.admin.student-academic.interventions.index', array_filter(['year' => $year->id, 'category' => $category]));
    }
}
