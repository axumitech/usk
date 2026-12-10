<?php

namespace App\Http\Middleware;

use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Closure;
use Illuminate\Http\Request;

/**
 * Revalidation (lot E) : avant une opération sensible (`security.mfa.step_up_routes`), un compte doté de la MFA
 * doit avoir saisi un code depuis moins de `step_up_seconds`. Une session volée ne suffit donc plus pour déléguer
 * des droits, rembourser, changer un barème ou publier des résultats.
 */
final class RequireRecentTwoFactor
{
    public const SESSION = 'two_factor_confirmed_at';

    public const RETURN_TO = 'two_factor_step_up_return';

    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    public static function markConfirmed(Request $request): void
    {
        $request->session()->put(self::SESSION, now()->getTimestamp());
    }

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || $request->isMethodSafe() || ! $request->routeIs(...config('security.mfa.step_up_routes', []))
            || ! $this->twoFactor->enabled($user)) {
            return $next($request);
        }
        $confirmed = (int) $request->session()->get(self::SESSION, 0);
        if ($confirmed > 0 && now()->getTimestamp() - $confirmed <= (int) config('security.mfa.step_up_seconds', 600)) {
            return $next($request);
        }
        $message = 'Opération sensible : confirmez votre identité avec votre code de vérification, puis relancez-la.';
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'confirm_url' => route('dashboard.account.two-factor.verify')], 403);
        }
        $request->session()->put(self::RETURN_TO, url()->previous(route('dashboard.index')));

        return redirect()->route('dashboard.account.two-factor.verify', status: 303)->with('warning', $message);
    }
}
