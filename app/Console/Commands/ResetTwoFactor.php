<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Application\Services\RevokeCredentials;
use App\Modules\Identity\Application\Services\TwoFactorAuthentication;
use Illuminate\Console\Command;

/**
 * Perte du téléphone et des codes de secours : réinitialisation par l'exploitation, après vérification
 * de l'identité de la personne hors ligne. Journalisée, toutes les sessions du compte sont fermées.
 */
final class ResetTwoFactor extends Command
{
    protected $signature = 'usk:two-factor-reset {email : Adresse du compte} {--reason= : Motif et référence de la vérification d’identité (obligatoire)}';

    protected $description = 'Réinitialiser la vérification en deux étapes d’un compte (perte du téléphone).';

    public function handle(TwoFactorAuthentication $twoFactor, RevokeCredentials $revoke): int
    {
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 10) {
            $this->error('Indiquez un motif d’au moins 10 caractères avec --reason (qui a vérifié l’identité, comment, quand).');

            return self::FAILURE;
        }
        $user = User::whereRaw('lower(email) = ?', [User::normalizeEmail((string) $this->argument('email'))])->first();
        if (! $user) {
            $this->error('Aucun compte avec cette adresse.');

            return self::FAILURE;
        }
        if ($user->two_factor_secret === null) {
            $this->info('La vérification en deux étapes n’est pas configurée pour ce compte. Rien à faire.');

            return self::SUCCESS;
        }
        if (! $this->confirm("Réinitialiser la vérification en deux étapes de {$user->email} et fermer toutes ses sessions ?")) {
            return self::FAILURE;
        }
        $twoFactor->disable($user, null, 'Réinitialisation par l’exploitation : '.$reason);
        $revoke->execute($user);
        $this->info('Réinitialisé. La personne se connectera avec son mot de passe puis configurera son nouveau téléphone.');

        return self::SUCCESS;
    }
}
