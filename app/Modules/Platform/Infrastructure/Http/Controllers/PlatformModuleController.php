<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleCatalog;
use App\Modules\Platform\Application\ModuleInventory;
use App\Modules\Platform\Application\PlatformActivity;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Catalogue des modules, aperçu d'impact et mise en maintenance pendant une réparation ; aucune donnée n'est touchée. */
final class PlatformModuleController
{
    public function index(PlatformActivity $activity, ModuleInventory $inventory, FeatureManager $features)
    {
        return Inertia::render('dashboard/platform/Modules', [
            'modules' => $activity->modules(),
            'impact' => $inventory->impact(),
            'history' => $features->history(),
        ]);
    }

    public function update(Request $request, string $module, FeatureManager $features)
    {
        abort_unless(ModuleCatalog::exists($module), 404);
        $name = ModuleCatalog::MODULES[$module]['name'];
        if (ModuleCatalog::isEssential($module)) {
            return back(303)->withErrors(['module' => "« {$name} » est un socle de l’application : il ne peut pas être fermé."]);
        }
        $data = $request->validate(['operation' => ['required', Rule::in(['pause', 'resume'])], 'reason' => 'required|string|min:8|max:500']);
        $pause = $data['operation'] === 'pause';
        $changed = $features->change($module, $pause ? FeatureManager::MAINTENANCE : FeatureManager::ENABLED, $data['reason'], $request->user());
        if (! $changed) {
            return back(303)->with('success', $pause ? "« {$name} » était déjà en maintenance." : "« {$name} » était déjà ouvert.");
        }
        Audit::record($request->user()->id, $pause ? 'platform_module_paused' : 'platform_module_resumed', $request->user(), $data['reason'], ['module' => $module]);

        return back(303)->with('success', $pause ? "« {$name} » est en maintenance : les autres comptes voient un message de maintenance." : "« {$name} » est de nouveau ouvert.");
    }
}
