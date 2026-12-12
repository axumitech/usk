<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\PlatformActivity;
use App\Modules\Student\Application\Services\Audit;
use App\Support\PlatformModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Mise en pause d'un module pendant une réparation ; aucune donnée n'est touchée. */
final class PlatformModuleController
{
    public function index(PlatformActivity $activity)
    {
        return Inertia::render('dashboard/platform/Modules', ['modules' => $activity->modules()]);
    }

    public function update(Request $request, string $module)
    {
        abort_unless(isset(PlatformModules::MODULES[$module]), 404);
        $data = $request->validate(['operation' => ['required', Rule::in(['pause', 'resume'])], 'reason' => 'required|string|min:8|max:500']);
        $pause = $data['operation'] === 'pause';
        if ($pause) {
            DB::table('platform_module_pauses')->updateOrInsert(['module' => $module], ['reason' => $data['reason'], 'paused_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('platform_module_pauses')->where('module', $module)->delete();
        }
        PlatformModules::forget();
        Audit::record($request->user()->id, $pause ? 'platform_module_paused' : 'platform_module_resumed', $request->user(), $data['reason'], ['module' => $module]);
        $name = PlatformModules::MODULES[$module][0];

        return back(303)->with('success', $pause ? "« {$name} » est en pause : les autres comptes voient un message de maintenance." : "« {$name} » est de nouveau ouvert.");
    }
}
