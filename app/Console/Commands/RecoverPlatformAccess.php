<?php

namespace App\Console\Commands;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Modules\Identity\Application\Services\RevokeCredentials;
use Illuminate\Console\Command;

/**
 * Récupération d'urgence (« bris de glace ») : réactive un super administrateur suspendu depuis le serveur, quand plus
 * aucun super administrateur ne peut se connecter. Motivée, confirmée, inscrite dans l'audit et signalée en alerte.
 * La double authentification perdue se réinitialise ensuite avec usk:two-factor-reset.
 */
final class RecoverPlatformAccess extends Command
{
    protected $signature = 'usk:platform-recover {email : Adresse du super administrateur à réactiver} {--reason= : Motif et référence de la vérification d’identité (obligatoire)}';

    protected $description = 'Réactiver un super administrateur suspendu depuis le serveur (procédure de récupération documentée).';

    public function handle(RevokeCredentials $revoke): int
    {
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 10) {
            $this->error('Indiquez un motif d’au moins 10 caractères avec --reason (qui a vérifié l’identité, comment, quand).');

            return self::FAILURE;
        }
        $user = User::whereRaw('lower(email) = ?', [User::normalizeEmail((string) $this->argument('email'))])->first();
        if (! $user || ! $user->hasRole('super-admin')) {
            $this->error('Aucun super administrateur avec cette adresse.');

            return self::FAILURE;
        }
        if ($user->deactivated_at === null) {
            $this->info('Ce compte est déjà actif. Si la double authentification est perdue : php artisan usk:two-factor-reset '.$user->email.' --reason="…"');

            return self::SUCCESS;
        }
        if (! $this->confirm("Réactiver le super administrateur {$user->email} ?")) {
            return self::FAILURE;
        }
        $user->forceFill(['deactivated_at' => null])->save();
        $revoke->execute($user);
        AcademicAudit::create(['actor_id' => null, 'action' => 'platform_account_recovered', 'entity_type' => 'users', 'entity_id' => $user->id, 'reason' => 'Récupération depuis le serveur : '.$reason]);
        $this->info('Compte réactivé. Il se connecte avec son mot de passe et sa double authentification.');

        return self::SUCCESS;
    }
}
