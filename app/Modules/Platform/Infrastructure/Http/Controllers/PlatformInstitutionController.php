<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\AcademicStructure\Application\Services\StructureService;
use App\Modules\Platform\Application\InstitutionContext;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Identité officielle de l'établissement (nom, code, sigle), avec révision et motif. */
final class PlatformInstitutionController
{
    public function edit()
    {
        return Inertia::render('dashboard/platform/Institution', [
            'institution' => InstitutionContext::query()->first(['code', 'name', 'acronym', 'revision']),
        ]);
    }

    public function update(Request $request, StructureService $service)
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:60'], 'name' => 'required|string|max:255',
            'acronym' => 'nullable|string|max:60', 'revision' => 'required|integer|min:0',
            'reason' => 'required|string|min:8|max:500',
        ]);
        $service->save('university', $data, $request->user());

        return back(303)->with('success', 'Identité institutionnelle enregistrée.');
    }
}
