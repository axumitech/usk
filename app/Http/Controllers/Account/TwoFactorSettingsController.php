<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireRecentTwoFactor;
use App\Modules\Identity\Application\Services\RevokeCredentials;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Vérification en deux étapes depuis « Mon compte ». Chaque changement redemande le mot de passe :
 * une session volée ne suffit ni à enrôler un autre téléphone ni à désactiver la protection.
 */
final class TwoFactorSettingsController extends Controller
{
    private const MESSAGES = ['current_password.current_password' => 'Le mot de passe actuel est incorrect.', 'current_password.required' => 'Saisissez votre mot de passe actuel.'];

    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    /** Les pages privées n'envoient pas de Referer (no-referrer) : les erreurs reviennent sur « Mon compte ». */
    private function validated(array $rules, array $messages = []): array
    {
        try {
            return request()->validate($rules, $messages);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('dashboard.account'));
        }
    }

    public function begin(Request $request)
    {
        $this->validated(['current_password' => ['required', 'current_password']], self::MESSAGES);
        $this->twoFactor->begin($request->user());

        return to_route('dashboard.account', status: 303);
    }

    public function confirm(Request $request)
    {
        $data = $this->validated(['code' => 'required|string|max:16'], ['code.required' => 'Saisissez le code affiché par l’application.']);
        $codes = $this->twoFactor->confirm($request->user(), $data['code']);
        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'Code incorrect. Vérifiez l’heure de votre téléphone et réessayez.'])->redirectTo(route('dashboard.account'));
        }
        // Les autres sessions ont été ouvertes avec le mot de passe seul : elles sont fermées.
        app(RevokeCredentials::class)->execute($request->user(), $request->session()->getId());
        RequireRecentTwoFactor::markConfirmed($request);

        return to_route('dashboard.account', status: 303)->with('success', 'Vérification en deux étapes activée.')->with('twoFactorRecoveryCodes', $codes);
    }

    public function recoveryCodes(Request $request)
    {
        $this->validated(['current_password' => ['required', 'current_password']], self::MESSAGES);
        $codes = $this->twoFactor->regenerateRecoveryCodes($request->user());

        return to_route('dashboard.account', status: 303)->with('success', 'Nouveaux codes de secours générés. Les anciens ne fonctionnent plus.')->with('twoFactorRecoveryCodes', $codes);
    }

    public function disable(Request $request)
    {
        $data = $this->validated(['current_password' => ['required', 'current_password'], 'code' => 'required|string|max:32'], self::MESSAGES + ['code.required' => 'Saisissez un code de l’application ou un code de secours.']);
        $user = $request->user();
        if ($this->twoFactor->enabled($user) && ! $this->twoFactor->verify($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré.'])->redirectTo(route('dashboard.account'));
        }
        $this->twoFactor->disable($user, $user->id, 'Désactivation par l’utilisateur.');

        return to_route('dashboard.account', status: 303)->with('success', $this->twoFactor->required($user)
            ? 'Vérification en deux étapes désactivée. Votre fonction l’exige : configurez votre nouveau téléphone pour continuer.'
            : 'Vérification en deux étapes désactivée.');
    }
}
