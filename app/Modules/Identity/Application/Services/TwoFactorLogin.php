<?php

namespace App\Modules\Identity\Application\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Après un premier facteur valide (mot de passe ou fournisseur d'identité), un compte protégé n'est pas
 * connecté : il reste en attente du second facteur, sans session authentifiée (SEC-V06).
 */
final class TwoFactorLogin
{
    public const SESSION = 'two_factor.login';

    public function __construct(private TwoFactorAuthentication $twoFactor) {}

    public function intercept(Request $request, int $userId): ?RedirectResponse
    {
        $user = User::find($userId);
        if (! $user || ! $this->twoFactor->enabled($user)) {
            $request->session()->forget(self::SESSION);

            return null;
        }
        $request->session()->regenerate();
        $request->session()->put(self::SESSION, ['id' => $user->id, 'expires_at' => now()->addSeconds((int) config('security.mfa.challenge_ttl', 300))->timestamp]);

        return redirect()->route('two-factor.challenge', status: 303);
    }

    public function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION);
        if (! is_array($pending) || ($pending['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget(self::SESSION);

            return null;
        }

        return User::find($pending['id'] ?? 0);
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION);
    }
}
