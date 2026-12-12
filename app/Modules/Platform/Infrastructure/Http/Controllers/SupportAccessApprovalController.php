<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Models\Platform\SupportAccessGrant;
use App\Modules\Platform\Application\Support\SupportAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Espace d'administration de l'université : approuver, refuser ou révoquer un accès d'assistance. */
final class SupportAccessApprovalController
{
    public function index(SupportAccess $support)
    {
        return Inertia::render('dashboard/supportAccess/Index', [
            'enabled' => SupportAccess::enabled(),
            'grants' => $support->history(),
        ]);
    }

    public function approve(Request $request, SupportAccessGrant $grant, SupportAccess $support)
    {
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        $support->approve($grant, $request->user(), trim((string) ($data['reason'] ?? '')) ?: null);

        return back(303)->with('success', 'Accès approuvé en lecture seule. Il expirera seul ; vous pouvez le révoquer à tout moment.');
    }

    public function refuse(Request $request, SupportAccessGrant $grant, SupportAccess $support)
    {
        $data = $request->validate(['reason' => 'required|string|min:8|max:500']);
        $support->refuse($grant, $request->user(), trim($data['reason']));

        return back(303)->with('success', 'Demande refusée.');
    }

    public function revoke(Request $request, SupportAccessGrant $grant, SupportAccess $support)
    {
        $data = $request->validate(['reason' => 'required|string|min:8|max:500']);
        $support->revoke($grant, $request->user(), trim($data['reason']));

        return back(303)->with('success', 'Accès révoqué : il prend fin immédiatement.');
    }
}
