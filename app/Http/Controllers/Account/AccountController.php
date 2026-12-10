<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\Services\RevokeCredentials;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use App\Modules\Student\Application\Services\Audit;
use App\Support\AccountIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/** « Mon compte » for every member of staff: who I am, where I work, my password, my second factor. */
final class AccountController extends Controller
{
    public function show(Request $request, TwoFactorAuthentication $twoFactor)
    {
        $user = $request->user();
        $enabled = $twoFactor->enabled($user);

        return Inertia::render('dashboard/account/Show', [
            'account' => [
                'name' => trim($user->first_name.' '.$user->post_name.' '.$user->last_name),
                'email' => $user->email,
                'phone' => $user->phone ?? null,
                'last_login_at' => $user->last_login_at ?? null,
            ] + AccountIdentity::for($user),
            'success' => session('success'),
            'warning' => session('warning'),
            'twoFactor' => [
                'enabled' => $enabled,
                'required' => $twoFactor->required($user),
                'qrCode' => $twoFactor->qrCode($user),
                'secret' => ! $enabled ? $user->two_factor_secret : null,
                'remainingRecoveryCodes' => $enabled ? $twoFactor->remainingRecoveryCodes($user) : 0,
                'recoveryCodes' => session('twoFactorRecoveryCodes'),
            ],
        ]);
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'Le mot de passe actuel est incorrect.',
            'password.confirmed' => 'Les deux nouveaux mots de passe ne sont pas identiques.',
        ]);
        DB::transaction(function () use ($request, $data) {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $user->forceFill(['password' => Hash::make($data['password'])])->save();
            app(RevokeCredentials::class)->execute($user, $request->session()->getId());
            Audit::record($user->id, 'account_password_updated', $user, 'Changement depuis « Mon compte ».');
        });

        return back()->with('success', 'Mot de passe modifié. Vos autres sessions ont été fermées.');
    }
}
