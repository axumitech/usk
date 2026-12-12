<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Models\User;
use App\Modules\Platform\Application\AccountSupervision;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Comptes et sessions : liste globale, fiche sans donnée métier, suspension, réactivation, révocation. */
final class PlatformAccountController
{
    public function index(Request $request, AccountSupervision $accounts)
    {
        $filters = $accounts->filters($request->query());

        return Inertia::render('dashboard/platform/Accounts', [
            'filters' => $filters,
            'accounts' => $accounts->page($filters),
            'roles' => $accounts->roles(),
            'breakGlass' => $accounts->breakGlass(),
        ]);
    }

    public function show(Request $request, User $account, AccountSupervision $accounts)
    {
        return Inertia::render('dashboard/platform/Account', [
            'account' => $accounts->show($account),
            'self' => $account->is($request->user()),
            'breakGlass' => $accounts->breakGlass(),
        ]);
    }

    public function suspend(Request $request, User $account, AccountSupervision $accounts)
    {
        $accounts->suspend($account, $request->user(), $this->reason($request));

        return to_route('dashboard.platform.accounts.show', $account, 303)->with('success', 'Compte suspendu : ses sessions sont fermées et il ne peut plus se connecter.');
    }

    public function reactivate(Request $request, User $account, AccountSupervision $accounts)
    {
        $accounts->reactivate($account, $request->user(), $this->reason($request));

        return to_route('dashboard.platform.accounts.show', $account, 303)->with('success', 'Compte réactivé : il peut de nouveau se connecter.');
    }

    public function revoke(Request $request, User $account, AccountSupervision $accounts)
    {
        $reference = $request->validate(['session' => ['nullable', 'string', 'regex:/^[a-f0-9]{16}$/']])['session'] ?? null;
        $closed = $accounts->revokeSessions($account, $request->user(), $this->reason($request), $reference, $request->session()->getId());

        return to_route('dashboard.platform.accounts.show', $account, 303)->with('success', $reference ? 'Session fermée.' : "{$closed} session(s) fermée(s), jetons et « se souvenir de moi » révoqués.");
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => 'required|string|min:8|max:500'])['reason'];
    }
}
