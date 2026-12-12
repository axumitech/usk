<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Models\Platform\SupportAccessGrant;
use App\Modules\Platform\Application\Support\SupportAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Console : demander un accès d'assistance (mot de passe et motif), suivre son état, y mettre fin. */
final class PlatformSupportAccessController
{
    public function index(Request $request, SupportAccess $support)
    {
        $active = $support->active($request->user());

        return Inertia::render('dashboard/platform/Support', [
            'enabled' => SupportAccess::enabled(),
            'durations' => SupportAccess::durations(),
            'active' => $active ? ['id' => $active->id, 'expires_at' => $active->expires_at?->toIso8601String()] : null,
            'history' => $support->history($request->user()),
            'approvers' => $support->approvers()->count(),
        ]);
    }

    public function store(Request $request, SupportAccess $support)
    {
        $data = $request->validate([
            'reason' => 'required|string|min:8|max:500', 'duration' => 'required|integer', 'password' => 'required|string|current_password',
        ], ['password.current_password' => 'Mot de passe incorrect.']);
        $support->request($request->user(), trim($data['reason']), (int) $data['duration']);

        return back(303)->with('success', 'Demande envoyée aux administrateurs de l’université. Rien n’est ouvert avant leur approbation.');
    }

    public function end(Request $request, SupportAccessGrant $grant, SupportAccess $support)
    {
        abort_unless($grant->user_id === $request->user()->id, 403);
        $data = $request->validate(['reason' => 'nullable|string|max:500']);
        $support->revoke($grant, $request->user(), trim((string) ($data['reason'] ?? '')) ?: 'Fin anticipée par le demandeur');

        // Retour à la console : l'écran d'administration d'où l'on termine n'est plus lisible.
        return redirect()->route('dashboard.platform.support', status: 303)->with('success', 'Accès d’assistance terminé.');
    }
}
