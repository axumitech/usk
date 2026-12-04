<?php

namespace App\Modules\Identity\Application\UseCases;

use App\Modules\Identity\Application\Services\RevokeCredentials;
use App\Modules\Identity\Domain\Repositories\UserRepository;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

final class ResetPassword
{
    public function __construct(private UserRepository $repo) {}

    public function execute(string $email, string $password, string $token): bool
    {
        $status = Password::reset(
            [
                // Le lien peut avoir été ressaisi avec une autre casse que l'adresse enregistrée.
                'email' => $this->repo->findByEmail($email)?->email() ?? $email,
                'password' => $password,
                'password_confirmation' => $password,
                'token' => $token,
            ],
            function ($eloquentUser, $password) {
                $eloquentUser->password = Hash::make($password);
                // Le lien n'a été adressé qu'à cette boîte : l'ouvrir prouve sa possession.
                $eloquentUser->email_verified_at ??= now();
                app(RevokeCredentials::class)->execute($eloquentUser);
                event(new PasswordReset($eloquentUser));
            }
        );

        return $status === Password::PASSWORD_RESET;
    }
}
