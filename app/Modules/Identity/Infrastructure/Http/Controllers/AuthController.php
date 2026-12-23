<?php

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Identity\Application\Services\TwoFactorLogin;
use App\Modules\Identity\Application\UseCases\LoginUser;
use App\Modules\Identity\Application\UseCases\RegisterUser;
use App\Modules\Identity\Domain\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Domain\Exceptions\TooManyLoginAttemptsException;
use App\Modules\Identity\Domain\Exceptions\UserNotFoundException;
use App\Modules\Identity\Domain\Nationality;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    private const EMAIL_TAKEN = 'Cette adresse email existe déjà. Connectez-vous ou utilisez une autre adresse.';

    private const EMAIL_UNKNOWN = 'Cette adresse email est introuvable. Vérifiez-la ou créez un compte.';

    private const WRONG_PASSWORD = 'Mot de passe incorrect. Réessayez ou utilisez « Mot de passe oublié ? ».';

    public function register(Request $request, RegisterUser $useCase)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => User::normalizeEmail($request->input('email'))]);
        }
        try {
            $validated = $request->validate([
                'last_name' => 'required|string|max:255',
                'first_name' => 'required|string|max:255',
                'post_name' => 'nullable|string|max:255',
                'gender' => 'required|in:male,female,other',
                'nationality_code' => Nationality::rules(),
                'email' => ['required', 'email', 'max:255', function ($attribute, $value, $fail) {
                    if (is_string($value) && User::whereRaw('lower(email) = ?', [$value])->exists()) {
                        $fail(self::EMAIL_TAKEN);
                    }
                }],
                'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ], [
                ...Nationality::messages(),
                'required' => 'Renseignez le champ « :attribute ».',
                'string' => 'Le champ « :attribute » doit contenir du texte.',
                'max' => 'Le champ « :attribute » ne peut pas dépasser :max caractères.',
                'gender.in' => 'Sélectionnez une valeur dans la liste.',
                'email.email' => 'Saisissez une adresse email valide.',
                'password.min' => 'Le mot de passe doit contenir au moins :min caractères.',
                'password.letters' => 'Le mot de passe doit contenir au moins une lettre.',
                'password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
                'password.confirmed' => 'Les mots de passe ne correspondent pas.',
            ], [
                'last_name' => 'nom',
                'first_name' => 'prénom',
                'post_name' => 'post-nom',
                'gender' => 'genre',
                'email' => 'adresse email',
                'password' => 'mot de passe',
            ]);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('register.show'));
        }

        try {
            $user = $useCase->execute(
            $validated['last_name'],
            $validated['first_name'],
            $validated['post_name'] ?? null,
            $validated['gender'],
            $validated['email'],
            $validated['password'],
            $validated['nationality_code'],
        );
        } catch (UniqueConstraintViolationException) {
            // Deux envois simultanés du même formulaire : un seul compte est créé.
            throw ValidationException::withMessages(['email' => self::EMAIL_TAKEN])->redirectTo(route('register.show'));
        }

        Auth::loginUsingId($user->id());
        $request->session()->regenerate();

        return redirect()->route('dashboard.index');
    }

    public function login(Request $request, LoginUser $useCase, SecurityMonitor $monitor)
    {
        try {
            $validated = $request->validate([
                'email' => 'required|email',
                'password' => 'required|string',
            ], [
                'email.required' => 'Saisissez votre adresse email.',
                'email.email' => 'Saisissez une adresse email valide.',
                'password.required' => 'Saisissez votre mot de passe.',
                'password.string' => 'Saisissez un mot de passe valide.',
            ]);

            $userId = $useCase->execute($validated['email'], $validated['password']);
            if (User::whereKey($userId)->whereNotNull('deactivated_at')->exists()) {
                $monitor->record('login_blocked_deactivated', SecurityMonitor::WARNING, User::find($userId), identifier: $validated['email'], request: $request);

                return to_route('login.show')->withErrors(['email' => User::DEACTIVATED]);
            }
            if ($challenge = app(TwoFactorLogin::class)->intercept($request, $userId)) {
                $monitor->record('login_password_accepted', SecurityMonitor::INFO, User::find($userId), ['second_factor' => 'pending'], $validated['email'], $request);

                return $challenge;
            }
            Auth::loginUsingId($userId);
            $request->session()->regenerate();
            Inertia::clearHistory();
            Inertia::flash('dashboardArrival', true);

            return redirect()->intended(route('dashboard.index'));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('login.show'));
        } catch (TooManyLoginAttemptsException $e) {
            $monitor->record('login_locked', SecurityMonitor::WARNING, identifier: (string) $request->input('email'), request: $request);

            return to_route('login.show')->withErrors([
                'email' => $e->getMessage(),
            ]);
        } catch (UserNotFoundException|InvalidCredentialsException $e) {
            $monitor->record('login_failed', SecurityMonitor::WARNING, null, ['reason' => $e instanceof UserNotFoundException ? 'unknown_account' : 'bad_password'], (string) $request->input('email'), $request);

            return to_route('login.show')->withErrors($e instanceof UserNotFoundException
                ? ['email' => self::EMAIL_UNKNOWN]
                : ['password' => self::WRONG_PASSWORD]);
        }
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::clearHistory();

        return redirect()->route('login.show')->with('success', 'Déconnexion réussie.');
    }

    public function showRegister()
    {

        return inertia('dashboard/auth/Signup', [
            'status' => session('status'),
            'nationalities' => Nationality::choices(),
        ]);
    }

    public function showLogin(Request $request)
    {
        if ($request->is('app/login')) {
            Inertia::clearHistory();
        }

        return inertia('dashboard/auth/Login', [
            'status' => session('status'),
            'demoAccounts' => \App\Support\DemoAccounts::forLogin(),
        ]);
    }
}
