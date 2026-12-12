<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

/** Opérations de maintenance sans risque pour les données (cache des permissions). */
final class PlatformOperationsController
{
    public function index()
    {
        return Inertia::render('dashboard/platform/Operations');
    }

    public function refresh(Request $request, PermissionRegistrar $registrar)
    {
        $data = $request->validate(['reason' => 'required|string|min:8|max:500']);
        $registrar->forgetCachedPermissions();
        Audit::record($request->user()->id, 'platform_permission_cache_refreshed', $request->user(), $data['reason']);

        return back(303)->with('success', 'Cache des permissions actualisé.');
    }
}
