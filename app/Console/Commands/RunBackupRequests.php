<?php

namespace App\Console\Commands;

use App\Modules\Platform\Application\Operations\BackupLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Exécute les sauvegardes et vérifications demandées depuis la console. Lancée par le planificateur en arrière-plan
 * plutôt que par la file : une sauvegarde dépasse le délai des workers (120 s) et serait relancée en double.
 */
final class RunBackupRequests extends Command
{
    protected $signature = 'usk:backup-requests';

    protected $description = 'Exécuter les sauvegardes et vérifications demandées depuis la console plateforme.';

    public function handle(BackupLedger $ledger): int
    {
        $ledger->closeStale();
        $done = 0;
        while (($run = $ledger->nextQueued()) !== null && $done < 5) {
            $command = $run->kind === BackupLedger::BACKUP ? 'usk:backup' : 'usk:backup-check';
            Artisan::call($command, ['--trigger' => 'console', '--run' => (int) $run->id], $this->output);
            // Une demande que la commande n'a pas reprise ne doit pas être relancée en boucle.
            $ledger->abandonIfQueued((int) $run->id, 'La commande '.$command.' n’a pas pu reprendre cette demande.');
            $done++;
        }
        if ($done === 0) {
            $this->line('Aucune demande en attente.');
        }

        return self::SUCCESS;
    }
}
