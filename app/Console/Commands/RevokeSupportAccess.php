<?php

namespace App\Console\Commands;

use App\Modules\Platform\Application\Support\SupportAccess;
use Illuminate\Console\Command;

/** Retour arrière de l'accès d'assistance : révoque toutes les autorisations en attente ou en cours, avec un motif. */
final class RevokeSupportAccess extends Command
{
    protected $signature = 'usk:support-access-revoke-all {--reason= : Motif consigné dans le journal d’audit (8 caractères au moins)}';

    protected $description = 'Révoquer tous les accès d’assistance en attente ou en cours (puis passer SUPPORT_ACCESS_ENABLED=false).';

    public function handle(SupportAccess $support): int
    {
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 8) {
            $this->error('Indiquez un motif d’au moins 8 caractères avec --reason.');

            return self::FAILURE;
        }
        $count = $support->revokeAll($reason);
        $this->info("{$count} accès d’assistance révoqué(s).");

        return self::SUCCESS;
    }
}
