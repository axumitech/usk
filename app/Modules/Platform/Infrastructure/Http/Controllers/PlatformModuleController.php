<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleCatalog;
use App\Modules\Platform\Application\ModuleChangeRefused;
use App\Modules\Platform\Application\ModuleInventory;
use App\Modules\Platform\Application\PlatformActivity;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Catalogue des modules, aperçu d'impact, maintenance et désactivation ; aucune donnée n'est touchée. */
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
        $data = $request->validate([
            'state' => ['required', Rule::in(FeatureManager::STATES)],
            'reason' => 'required|string|min:8|max:500',
            'revision' => 'required|integer|min:0',
        ]);
        try {
            $changed = $features->change($module, $data['state'], $data['reason'], $request->user(), (int) $data['revision']);
        } catch (ModuleChangeRefused $refused) {
            return back(303)->withErrors(['module' => $refused->getMessage()]);
        }
        if (! $changed) {
            return back(303)->with('success', "« {$name} » était déjà dans cet état.");
        }
        Audit::record($request->user()->id, FeatureManager::AUDIT_ACTIONS[$data['state']], $request->user(), $data['reason'], ['module' => $module]);

        return back(303)->with('success', match ($data['state']) {
            FeatureManager::MAINTENANCE => "« {$name} » est en maintenance : les autres comptes voient un message de maintenance.",
            FeatureManager::DISABLED => "« {$name} » est désactivé : ses pages, menus, tâches et notifications sont coupés. Ses données sont conservées.",
            default => "« {$name} » est de nouveau ouvert.",
        });
    }
}
