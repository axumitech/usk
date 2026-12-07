<?php

namespace App\Modules\AcademicYear\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear as EloquentAcademicYear;
use App\Modules\AcademicStructure\Application\Services\CurriculumService;
use App\Models\Enrollment;
use App\Modules\AcademicYear\Application\UseCases\CloseAcademicYear;
use App\Modules\AcademicYear\Application\UseCases\CreateAcademicYear;
use App\Modules\AcademicYear\Application\UseCases\ListAcademicYears;
use App\Modules\AcademicYear\Application\UseCases\OpenAcademicYear;
use App\Modules\AcademicYear\Application\UseCases\UpdateAcademicYear;
use App\Modules\AcademicYear\Domain\Exceptions\DuplicateAcademicYearException;
use App\Modules\AcademicYear\Domain\Repositories\AcademicYearRepository;
use App\Modules\AcademicYear\Infrastructure\Http\Requests\CreateAcademicYearRequest;
use App\Modules\AcademicYear\Infrastructure\Http\Requests\UpdateAcademicYearRequest;
use App\Modules\AcademicYear\Infrastructure\Http\Resources\AcademicYearResource;
use App\Modules\Student\Application\Services\AcademicStaffScope;
use App\Support\DashboardFormResponse;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AcademicYearController extends Controller
{
    public function index(ListAcademicYears $listAcademicYears)
    {
        $years = $listAcademicYears->execute();

        return Inertia::render('dashboard/academicYear/Index', [
            'academicYears' => AcademicYearResource::collection($years),
        ]);
    }

    public function show(Request $request, int $id, AcademicYearRepository $academicYearRepository)
    {
        $year = $academicYearRepository->findById($id);

        if (! $year) {
            abort(404, 'Année académique introuvable');
        }

        $enrollments = AcademicStaffScope::apply(Enrollment::where('academic_year_id', $id), $request->user());
        if (! $request->user()->can('manage academic access')) {
            $enrollments->whereRaw('1 = 0');
        }
        $counts = (clone $enrollments)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('dashboard/academicYear/Show', [
            'academicYear' => AcademicYearResource::make($year),
            'enrollmentStats' => [
                'total' => (int) $counts->sum(),
                'validated' => (int) ($counts['validated'] ?? 0),
                'pending' => (int) ($counts['pending'] ?? 0) + (int) ($counts['submitted'] ?? 0),
                'draft' => (int) ($counts['draft'] ?? 0),
            ],
            'enrollments' => $enrollments
                ->with(['student:id,first_name,last_name', 'level:id,title,code'])
                ->orderByDesc('id')->paginate(8)->withQueryString()
                ->through(fn ($enrollment) => [
                    'id' => $enrollment->id,
                    'student_name' => trim(($enrollment->student?->first_name ?? '').' '.($enrollment->student?->last_name ?? '')) ?: 'Candidat',
                    'level_title' => $enrollment->level?->title,
                    'level_code' => $enrollment->level?->code,
                    'status' => $enrollment->status->value,
                    'status_label' => $enrollment->status->label(),
                ]),
        ]);
    }

    public function store(CreateAcademicYearRequest $request, CreateAcademicYear $createAcademicYear, CurriculumService $curricula)
    {
        try {
            $title = $request->validated()['title'];
            $createAcademicYear->execute(
                $title,
                $request->validated()['start_date'],
                $request->validated()['end_date']
            );
            $message = 'Année académique créée avec succès.';

            // Les maquettes de l’année sont préparées en brouillon tout de suite : l’étape 6 se limite à vérifier et publier.
            $yearId = EloquentAcademicYear::where('title', $title)->latest('id')->value('id');
            try {
                $drafts = $yearId ? $curricula->draftsForNewYear((int) $yearId, $request->user()) : 0;
                if ($drafts > 0) {
                    $message .= " {$drafts} maquette".($drafts > 1 ? 's' : '').' préparée'.($drafts > 1 ? 's' : '').' en brouillon : vérifiez-les et publiez-les dans « Cours de chaque niveau ».';
                }
            } catch (\Throwable $error) {
                report($error);
                $message .= ' Les maquettes n’ont pas pu être préparées : générez-les depuis « Cours de chaque niveau ».';
            }

            return redirect()
                ->route('dashboard.admin.academic-years.index')
                ->with('success', $message);
        } catch (DuplicateAcademicYearException $e) {
            // Cette exception est un "filet de sécurité" au cas où la contrainte DB saute malgré la validation
            return back()->withErrors(['title' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['general' => 'Une erreur est survenue.']);
        }
    }

    public function update(int $id, UpdateAcademicYearRequest $request, UpdateAcademicYear $updateAcademicYear)
    {
        try {
            $validated = $request->validated();

            $updateAcademicYear->execute(
                $id,
                $validated['title'],
                new \DateTimeImmutable($validated['start_date']),
                new \DateTimeImmutable($validated['end_date'])
            );

            return back()
                ->with('success', 'Année académique mise à jour avec succès.');
        } catch (DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return back()->withErrors(['general' => 'La base de données est momentanément indisponible. Vérifiez l’état de l’année avant de réessayer.']);
        }
    }

    public function open(Request $request, int $id, OpenAcademicYear $useCase): RedirectResponse
    {
        return $this->changeStatus($request, $id, $useCase, 'Année académique ouverte avec succès.');
    }

    public function close(Request $request, int $id, CloseAcademicYear $useCase): RedirectResponse
    {
        return $this->changeStatus($request, $id, $useCase, 'Année académique clôturée.');
    }

    private function changeStatus(Request $request, int $id, OpenAcademicYear|CloseAcademicYear $useCase, string $message): RedirectResponse
    {
        abort_unless($request->user()->can('manage academic access'), 403);
        $url = $request->query('return') === 'index'
            ? route('dashboard.admin.academic-years.index')
            : route('dashboard.admin.academic-years.show', $id);

        try {
            $data = $request->validate(['reason' => 'nullable|string|min:10|max:1000']);
            $useCase->execute($id, $request->user()->id, $data['reason'] ?? '');

            return DashboardFormResponse::success($url, $message);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($url);
        } catch (DomainException $exception) {
            return redirect()->to($url, 303)->withErrors(['general' => $exception->getMessage()]);
        } catch (\Illuminate\Database\QueryException $exception) {
            report($exception);

            return redirect()->to($url, 303)->withErrors(['general' => 'La base de données est momentanément indisponible. Vérifiez l’état de l’année avant de réessayer.']);
        }
    }
}
