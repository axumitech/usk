<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Closure;
use Illuminate\Http\Request;

/**
 * Quand l'établissement l'impose (`SECURITY_MFA_ENFORCE`), un rôle privilégié sans vérification en deux
 * étapes ne peut utiliser que « Mon compte », le temps de l'activer (SEC-V06).
 */
final class RequireTwoFactorEnrollment
{
    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || $request->routeIs('dashboard.account', 'dashboard.account.*')
            || ! $this->twoFactor->required($user) || $this->twoFactor->enabled($user)) {
            return $next($request);
        }
        $message = 'Votre fonction exige la vérification en deux étapes. Activez-la pour accéder au tableau de bord.';
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('dashboard.account', status: 303)->with('warning', $message);
    }
}
