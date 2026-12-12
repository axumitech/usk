<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\Settings\PlatformSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Paramètres globaux non secrets ; les secrets ne sont présentés que par leur présence (« configuré » ou « absent »). */
final class PlatformSettingsController
{
    public function index(PlatformSettings $settings)
    {
        return Inertia::render('dashboard/platform/Settings', [
            'settings' => $settings->describe(),
            'groups' => PlatformSettings::GROUPS,
            'secrets' => $settings->secrets(),
            'revision' => $settings->revision(),
            'overridesEnabled' => (bool) config('platform.settings_overrides', true),
        ]);
    }

    public function update(Request $request, PlatformSettings $settings)
    {
        $data = $request->validate([
            'values' => 'required|array|min:1', 'reason' => 'required|string|min:8|max:500', 'revision' => 'required|string|size:40',
        ]);
        $count = $settings->update($data['values'], $data['reason'], $request->user(), $data['revision']);

        return back(303)->with('success', $count === 0
            ? 'Aucun changement : les valeurs envoyées sont déjà en place.'
            : $count.' paramètre(s) modifié(s). Ils s’appliquent dès la prochaine requête ; les workers de file les prennent à leur prochain redémarrage.');
    }
}
