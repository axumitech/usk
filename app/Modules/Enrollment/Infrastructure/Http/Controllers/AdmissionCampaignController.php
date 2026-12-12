<?php

namespace App\Modules\Enrollment\Infrastructure\Http\Controllers;

use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicStructure\AdmissionCampaign;
use App\Models\AcademicStructure\University;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Level;
use App\Modules\AcademicStructure\Application\Services\AnnualProgramPreparation;
use App\Modules\AcademicStructure\Application\Services\StructureService;
use App\Modules\Platform\Application\InstitutionContext;
use App\Modules\Student\Application\Services\Audit;
use App\Modules\Teaching\Application\Services\TeachingScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class AdmissionCampaignController
{
    public function index(Request $request)
    {
        $institution = InstitutionContext::query()->first();

        $filters = $request->validate(['level_id' => 'nullable|integer|exists:levels,id']);
        $actor = $request->user();
        $level = isset($filters['level_id']) ? Level::findOrFail($filters['level_id'], ['id', 'title', 'faculty_id']) : null;
        abort_if($level && ! TeachingScope::allows($actor, (int) $level->faculty_id), 403);

        $faculties = $actor->academicFaculties();
        $programs = AcademicProgram::whereHas('faculty', fn ($q) => $q->where('university_id', $institution?->id ?? -1))
            ->when($faculties->exists(), fn ($q) => $q->whereIn('faculty_id', $faculties->select('faculties.id')));
        $campaigns = AdmissionCampaign::whereIn('academic_program_id', (clone $programs)->select('id'));

        if ($level) {
            $programs->whereHas('levels', fn ($q) => $q->whereKey($level->id));
            $campaigns->where('level_id', $level->id);
        }

        return Inertia::render('dashboard/adminEnrollments/Campaigns', [
            'level' => $level?->only(['id', 'title']),
            'campaigns' => $campaigns->latest('id')->paginate(20)->withQueryString(),
            'programs' => $programs->with('levels:id,title')->orderBy('name')->get(['id', 'name']),
            'years' => AcademicYear::where(fn ($q) => $q->whereNull('university_id')->orWhere('university_id', $institution?->id ?? -1))->latest('start_date')->get(['id', 'title']),
            'success' => session('success'),
        ]);
    }

    public function save(Request $request, StructureService $structure, AnnualProgramPreparation $preparation)
    {
        $data = $request->validate([
            'academic_program_id' => 'required|integer', 'academic_year_id' => 'required|integer', 'level_id' => 'required|integer',
            'is_open' => 'required|boolean', 'opens_on' => 'nullable|date_format:Y-m-d', 'closes_on' => 'nullable|date_format:Y-m-d',
            'additional_documents' => 'nullable|string|max:2000', 'reason' => 'required|string|min:5|max:500',
        ]);
        $program = $structure->program($data['academic_program_id']);
        TeachingScope::authorize($request->user(), (int) $program->faculty_id, 'manage academic access');
        $year = $structure->year($data['academic_year_id']);
        if (! $program->levels->contains('id', (int) $data['level_id'])) {
            throw ValidationException::withMessages(['level_id' => 'Le niveau ne correspond pas au programme.']);
        }
        if (! empty($data['opens_on']) && ! empty($data['closes_on']) && $data['opens_on'] > $data['closes_on']) {
            throw ValidationException::withMessages(['closes_on' => 'La clôture doit suivre l’ouverture.']);
        }
        $documents = collect(preg_split('/\R/u', $data['additional_documents'] ?? ''))
            ->map(fn ($label) => trim($label))->filter()->unique()->values();
        if ($documents->count() > 15 || $documents->contains(fn ($label) => mb_strlen($label) > 120)) {
            throw ValidationException::withMessages(['additional_documents' => 'Indiquez au plus 15 pièces de 120 caractères chacune.']);
        }
        DB::transaction(function () use ($data, $program, $year, $documents, $request, $preparation) {
            University::whereKey($program->faculty->university_id)->lockForUpdate()->firstOrFail();
            $program->newQuery()->whereKey($program->id)->lockForUpdate()->firstOrFail();
            $campaign = AdmissionCampaign::updateOrCreate(
                ['academic_program_id' => $program->id, 'academic_year_id' => $data['academic_year_id'], 'level_id' => $data['level_id']],
                ['is_open' => $data['is_open'], 'opens_on' => $data['opens_on'] ?? null, 'closes_on' => $data['closes_on'] ?? null, 'additional_documents' => $documents->all()]
            );
            if ($campaign->is_open) {
                $preparation->ensureAdmissionCohort($program, $year, $request->user()->id);
            }
            Audit::record($request->user()->id, 'admission_campaign_updated', $campaign, $data['reason']);
        }, 3);

        return back()->with('success', 'Campagne enregistrée.');
    }

    /** Opens or closes a campaign in one click; the dates stay as they were. */
    public function toggle(Request $request, AdmissionCampaign $campaign, StructureService $structure, AnnualProgramPreparation $preparation)
    {
        $program = $structure->program($campaign->academic_program_id);
        TeachingScope::authorize($request->user(), (int) $program->faculty_id, 'manage academic access');
        DB::transaction(function () use ($request, $campaign, $program, $structure, $preparation) {
            $campaign->update(['is_open' => ! $campaign->is_open]);
            if ($campaign->is_open) {
                $preparation->ensureAdmissionCohort($program, $structure->year($campaign->academic_year_id), $request->user()->id);
            }
            Audit::record($request->user()->id, 'admission_campaign_updated', $campaign, $campaign->is_open ? 'Campagne ouverte.' : 'Campagne fermée.');
        });

        return back()->with('success', $campaign->is_open ? 'Campagne ouverte.' : 'Campagne fermée.');
    }

    /** A campaign that already received applications is closed, never deleted, so no file loses its context. */
    public function destroy(Request $request, AdmissionCampaign $campaign, StructureService $structure)
    {
        $program = $structure->program($campaign->academic_program_id);
        TeachingScope::authorize($request->user(), (int) $program->faculty_id, 'manage academic access');
        $applications = Enrollment::where('level_id', $campaign->level_id)->where('academic_year_id', $campaign->academic_year_id)->count();
        if ($applications > 0) {
            throw ValidationException::withMessages(['campaign' => "Cette campagne a déjà reçu {$applications} candidature(s) : fermez-la au lieu de la supprimer."]);
        }
        DB::transaction(function () use ($request, $campaign) {
            Audit::record($request->user()->id, 'admission_campaign_deleted', $campaign, 'Campagne supprimée sans candidature.');
            $campaign->delete();
        });

        return back()->with('success', 'Campagne supprimée.');
    }
}
