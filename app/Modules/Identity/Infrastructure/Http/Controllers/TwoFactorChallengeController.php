<?php

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireRecentTwoFactor;
use App\Models\User;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use App\Modules\Identity\Application\Services\TwoFactorLogin;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Second facteur de la connexion : code de l'application d'authentification ou code de secours. */
final class TwoFactorChallengeController extends Controller
{
    public function __construct(private TwoFactorLogin $login, private TwoFactorAuthentication $twoFactor) {}

    public function show(Request $request)
    {
        if (! $this->login->pendingUser($request)) {
            return to_route('login.show')->withErrors(['email' => 'Session de connexion expirée. Reconnectez-vous.']);
        }

        return inertia('dashboard/auth/TwoFactorChallenge');
    }

    public function store(Request $request)
    {
        $user = $this->login->pendingUser($request);
        if (! $user) {
            return to_route('login.show')->withErrors(['email' => 'Session de connexion expirée. Reconnectez-vous.']);
        }
        // Les pages privées n'envoient pas de Referer (no-referrer) : les erreurs reviennent explicitement sur cet écran.
        try {
            $data = $request->validate(['code' => 'required|string|max:32'], ['code.required' => 'Saisissez le code.']);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('two-factor.challenge'));
        }

        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('security.mfa.max_attempts', 5))) {
            $this->login->clear($request);
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            app(SecurityMonitor::class)->record('two_factor_locked', SecurityMonitor::WARNING, $user, identifier: $user->email, request: $request);

            return to_route('login.show')->withErrors(['email' => "Trop de codes erronés. Réessayez dans {$minutes} min."]);
        }

        if (! $this->twoFactor->verify($user, $data['code'])) {
            RateLimiter::hit($key, (int) config('security.mfa.lockout_seconds', 900));
            Audit::record($user->id, 'two_factor_challenge_failed', $user, null, ['ip' => $request->ip()]);
            app(SecurityMonitor::class)->record('two_factor_failed', SecurityMonitor::WARNING, $user, identifier: $user->email, request: $request);

            return to_route('two-factor.challenge', status: 303)->withErrors(['code' => 'Code incorrect ou expiré.']);
        }

        RateLimiter::clear($key);
        $this->login->clear($request);
        if (User::whereKey($user->id)->whereNotNull('deactivated_at')->exists()) {
            return to_route('login.show')->withErrors(['email' => User::DEACTIVATED]);
        }
        Auth::loginUsingId($user->id);
        $request->session()->regenerate();
        RequireRecentTwoFactor::markConfirmed($request);
        Inertia::clearHistory();
        Inertia::flash('dashboardArrival', true);

        return redirect()->intended(route('dashboard.index'));
    }
}
