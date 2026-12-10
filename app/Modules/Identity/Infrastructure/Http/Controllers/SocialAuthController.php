<?php

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\UseCases\SocialLogin;
use App\Modules\Identity\Domain\Entities\User;
use App\Modules\Identity\Domain\Nationality;
use App\Modules\Identity\Infrastructure\Services\SocialiteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SocialAuthController extends Controller
{
    private const PENDING_REGISTRATION = 'social.registration';

    public function redirect(string $provider, SocialiteService $service)
    {
        return $service->redirect($provider);
    }

    public function callback(Request $request, string $provider, SocialiteService $service, SocialLogin $useCase)
    {
        try {
            $socialUser = $service->user($provider);
            $user = $useCase->execute($provider, $socialUser);
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('login.show'));
        } catch (\Throwable $exception) {
            // Retour sans état valide, refus de l'utilisateur ou fournisseur indisponible : rien n'est ouvert.
            if (! $exception instanceof InvalidStateException) {
                report($exception);
            }

            return to_route('login.show')->withErrors(['email' => 'La connexion avec ce fournisseur n’a pas abouti. Réessayez ou utilisez votre mot de passe.']);
        }

        if ($user) {
            return $this->login($request, $user);
        }

        $request->session()->regenerate();
        $request->session()->put(self::PENDING_REGISTRATION, [
            'provider' => $provider,
            'account' => $socialUser,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return to_route('social-registration.show');
    }

    public function showRegistration(Request $request)
    {
        if ($this->pendingRegistration($request) === null) {
            return to_route('login.show');
        }

        return Inertia::render('dashboard/auth/SocialRegistration', ['nationalities' => Nationality::choices()]);
    }

    public function completeRegistration(Request $request, SocialLogin $useCase)
    {
        $pending = $this->pendingRegistration($request);
        if ($pending === null) {
            return to_route('login.show');
        }

        $validated = $request->validate(['nationality_code' => Nationality::rules()], Nationality::messages());
        $user = $useCase->execute($pending['provider'], $pending['account'], $validated['nationality_code']);

        return $this->login($request, $user);
    }

    private function pendingRegistration(Request $request): ?array
    {
        $pending = $request->session()->get(self::PENDING_REGISTRATION);
        if ($pending === null || $pending['expires_at'] <= now()->timestamp) {
            $request->session()->forget(self::PENDING_REGISTRATION);

            return null;
        }

        return $pending;
    }

    private function login(Request $request, User $user)
    {
        $request->session()->forget(self::PENDING_REGISTRATION);
        if (\App\Models\User::whereKey($user->id())->whereNotNull('deactivated_at')->exists()) {
            return to_route('login.show')->withErrors(['email' => \App\Models\User::DEACTIVATED]);
        }
        if ($challenge = app(\App\Modules\Identity\Application\Services\TwoFactorLogin::class)->intercept($request, $user->id())) {
            return $challenge;
        }
        Auth::loginUsingId($user->id());
        $request->session()->regenerate();
        Inertia::clearHistory();
        Inertia::flash('dashboardArrival', true);

        return redirect()->intended(route('dashboard.index'));
    }
}
