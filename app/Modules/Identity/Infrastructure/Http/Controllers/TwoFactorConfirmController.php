<?php

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireRecentTwoFactor;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Revalidation (lot E) : ressaisie d'un code avant une opération sensible, pour un utilisateur déjà connecté. */
final class TwoFactorConfirmController extends Controller
{
    public function __construct(private TwoFactorAuthentication $twoFactor, private SecurityMonitor $monitor) {}

    public function show(Request $request)
    {
        if (! $this->twoFactor->enabled($request->user())) {
            return to_route('dashboard.account', status: 303);
        }

        return Inertia::render('dashboard/account/TwoFactorConfirm', ['warning' => session('warning')]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (! $this->twoFactor->enabled($user)) {
            return to_route('dashboard.account', status: 303);
        }
        try {
            $data = $request->validate(['code' => 'required|string|max:32'], ['code.required' => 'Saisissez votre code de vérification.']);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('dashboard.account.two-factor.verify'));
        }

        $key = 'two-factor-step-up:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('security.mfa.max_attempts', 5))) {
            // Trop d'échecs sur une session déjà ouverte : la session est fermée (vol de session probable).
            $this->monitor->record('two_factor_locked', SecurityMonitor::WARNING, $user, ['step_up' => true], $user->email, $request);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('login.show', status: 303)->withErrors(['email' => 'Trop de codes erronés : session fermée par sécurité. Reconnectez-vous.']);
        }
        if (! $this->twoFactor->verify($user, $data['code'])) {
            RateLimiter::hit($key, (int) config('security.mfa.lockout_seconds', 900));
            $this->monitor->record('two_factor_failed', SecurityMonitor::WARNING, $user, ['step_up' => true], $user->email, $request);

            return to_route('dashboard.account.two-factor.verify', status: 303)->withErrors(['code' => 'Code incorrect ou expiré.']);
        }

        RateLimiter::clear($key);
        RequireRecentTwoFactor::markConfirmed($request);
        $this->monitor->record('step_up_confirmed', SecurityMonitor::INFO, $user, request: $request);

        return redirect()->to($request->session()->pull(RequireRecentTwoFactor::RETURN_TO, route('dashboard.index')), 303)
            ->with('success', 'Identité confirmée pour '.intdiv((int) config('security.mfa.step_up_seconds', 600), 60).' minutes. Vous pouvez relancer l’opération.');
    }
}
