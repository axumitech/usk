<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\AcademicStructure\Application\Services\StructureService;
use App\Modules\Platform\Application\InstitutionContext;
use App\Modules\Platform\Application\InstitutionStatistics;
use App\Modules\Platform\Application\InstitutionStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Fiche de l'établissement, statut (activation, configuration, maintenance, suspension) et statistiques agrégées. */
final class PlatformInstitutionController
{
    private const PROFILE = ['description', 'country', 'city', 'website', 'timezone', 'locale', 'currency', 'date_format', 'academic_system'];

    public function edit(InstitutionStatus $status, InstitutionStatistics $statistics)
    {
        $institution = InstitutionContext::query()->with('site:id,address,contact_email,contact_phone')->first();

        return Inertia::render('dashboard/platform/Institution', [
            'institution' => $institution ? [
                ...$institution->only(['code', 'name', 'acronym', 'revision', 'status', 'suspension_reason', ...self::PROFILE]),
                'suspended_at' => $institution->suspended_at?->toIso8601String(),
                'address' => $institution->site?->address, 'contact_email' => $institution->site?->contact_email, 'contact_phone' => $institution->site?->contact_phone,
            ] : null,
            'statuses' => InstitutionStatus::LABELS,
            'timezones' => \DateTimeZone::listIdentifiers(\DateTimeZone::AFRICA),
            'statistics' => fn () => $institution ? $statistics->summary() : null,
            'currentStatus' => $status->current()['status'],
        ]);
    }

    public function update(Request $request, StructureService $service)
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:60'], 'name' => 'required|string|max:255',
            'acronym' => 'nullable|string|max:60', 'revision' => 'required|integer|min:0',
            'reason' => 'required|string|min:8|max:500',
            'description' => 'sometimes|nullable|string|max:2000', 'country' => 'sometimes|nullable|string|max:120',
            'city' => 'sometimes|nullable|string|max:120', 'website' => 'sometimes|nullable|url:https,http|max:255',
            'timezone' => ['sometimes', 'required', 'timezone:all'], 'locale' => ['sometimes', 'required', Rule::in(['fr', 'en'])],
            'currency' => ['sometimes', 'required', Rule::in(['USD', 'CDF', 'EUR'])], 'date_format' => ['sometimes', 'required', Rule::in(['d/m/Y', 'Y-m-d', 'd.m.Y'])],
            'academic_system' => ['sometimes', 'required', Rule::in(['LMD', 'Classique'])],
            'address' => 'sometimes|nullable|string|max:2000', 'contact_email' => 'sometimes|nullable|email|max:255',
            'contact_phone' => 'sometimes|nullable|string|max:255',
        ]);
        $service->save('university', $data, $request->user());

        return back(303)->with('success', 'Fiche de l’établissement enregistrée.');
    }

    public function status(Request $request, InstitutionStatus $status)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(InstitutionStatus::STATES)], 'reason' => 'required|string|min:8|max:500',
            'revision' => 'required|integer|min:0', 'sign_out' => 'boolean',
        ]);
        $signedOut = $status->change($data['status'], $data['reason'], $request->user(), (int) $data['revision'], (bool) ($data['sign_out'] ?? false));
        $label = InstitutionStatus::LABELS[$data['status']];

        return back(303)->with('success', $data['status'] === InstitutionStatus::ACTIVE
            ? 'L’établissement est de nouveau actif : tous les comptes retrouvent l’accès.'
            : "Statut « {$label} » appliqué.".($signedOut > 0 ? " {$signedOut} compte(s) déconnecté(s)." : ' Les sessions ouvertes sont arrêtées à leur prochaine action.'));
    }
}
