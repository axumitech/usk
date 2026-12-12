<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\Branding\BrandingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Identité visuelle : brouillon contrôlé (contraste), aperçu, publication et retour à la version précédente. */
final class PlatformBrandingController
{
    public function index(BrandingService $branding)
    {
        return Inertia::render('dashboard/platform/Branding', [
            'published' => $branding->published(),
            'draft' => $branding->draft(),
            'history' => $branding->history(),
            'defaults' => ['colors' => BrandingService::defaults(), 'motto' => BrandingService::DEFAULT_MOTTO],
            'palette' => collect(BrandingService::COLORS)->map(fn ($color) => ['label' => $color[0], 'usage' => $color[1]])->all(),
            'rules' => collect(BrandingService::CONTRAST_RULES)->map(fn ($rule) => ['color' => $rule[0], 'against' => $rule[1], 'minimum' => $rule[2], 'reason' => $rule[3]])->all(),
            'identity' => $branding->identity(),
        ]);
    }

    public function draft(Request $request, BrandingService $branding)
    {
        $data = $request->validate([
            'colors' => 'required|array', 'colors.*' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'motto' => 'required|string|min:2|max:160', 'reason' => 'required|string|min:8|max:500',
            'revision' => 'nullable|integer|min:1',
        ]);
        $version = $branding->saveDraft($data['colors'], trim($data['motto']), $data['reason'], $request->user(), isset($data['revision']) ? (int) $data['revision'] : null);

        return back(303)->with('success', "Brouillon n° {$version} enregistré. Vérifiez l’aperçu puis publiez-le.");
    }

    public function publish(Request $request, BrandingService $branding)
    {
        $data = $request->validate(['version' => 'required|integer|min:1', 'reason' => 'required|string|min:8|max:500']);
        $branding->publish((int) $data['version'], $data['reason'], $request->user());

        return back(303)->with('success', 'Identité visuelle publiée : elle s’applique à toutes les pages dès leur prochain chargement.');
    }

    public function rollback(Request $request, BrandingService $branding)
    {
        $data = $request->validate(['current' => 'nullable|integer|min:1', 'reason' => 'required|string|min:8|max:500']);
        $version = $branding->rollback(isset($data['current']) ? (int) $data['current'] : null, $data['reason'], $request->user());

        return back(303)->with('success', "Version précédente republiée (n° {$version}).");
    }
}
