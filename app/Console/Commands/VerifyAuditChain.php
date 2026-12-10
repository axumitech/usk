<?php

namespace App\Console\Commands;

use App\Models\Student\AcademicAudit;
use App\Modules\Student\Application\Services\AuditChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Vérifie l'intégrité du journal d'audit scellé ; sort en erreur à la moindre anomalie. */
final class VerifyAuditChain extends Command
{
    protected $signature = 'usk:audit-verify
        {--anchor= : Ancre reçue hors du serveur, au format séquence:empreinte}
        {--seal-pending : Sceller les lignes non scellées (après un déploiement), en le journalisant}';

    protected $description = 'Vérifier que le journal d’audit n’a été ni modifié, ni amputé, ni complété rétroactivement.';

    public function handle(): int
    {
        if ($this->option('seal-pending')) {
            $before = AuditChain::verify();
            if ($before['breaks'] !== []) {
                $this->error('Chaîne déjà rompue : scellement refusé. Analysez d’abord les anomalies.');
                $this->report($before);

                return self::FAILURE;
            }
            $sealed = AuditChain::sealPending();
            if ($sealed !== []) {
                AcademicAudit::create(['actor_id' => null, 'action' => 'audit_pending_rows_sealed', 'entity_type' => 'academic_audits', 'entity_id' => end($sealed), 'reason' => 'Scellement manuel par l’exploitation.', 'data' => ['ids' => $sealed]]);
                $this->warn(count($sealed).' ligne(s) scellée(s) : '.implode(', ', $sealed));
            }
        }

        $result = AuditChain::verify();
        $problems = $result['breaks'];
        if ($result['pending'] !== []) {
            $problems[] = count($result['pending']).' ligne(s) non scellée(s) (ids '.implode(', ', array_slice($result['pending'], 0, 20)).') : écrites hors de l’application ou pendant un déploiement.';
        }
        if ($anchor = $this->option('anchor')) {
            [$sequence, $hash] = array_pad(explode(':', (string) $anchor, 2), 2, '');
            if (! hash_equals($hash, (string) AuditChain::hashAt((int) $sequence))) {
                $problems[] = "L’ancre {$sequence} ne correspond plus au journal : réécriture de la chaîne.";
            }
        }

        $this->report($result);
        if ($problems === []) {
            $this->info('Journal d’audit intègre.');

            return self::SUCCESS;
        }
        foreach ($problems as $problem) {
            $this->error($problem);
        }
        Log::critical('security.audit_chain.broken', ['problems' => $problems, 'head' => $result['head']]);

        return self::FAILURE;
    }

    private function report(array $result): void
    {
        $this->line("Lignes : {$result['rows']} — scellées : {$result['sealed']} — tête : {$result['head']['sequence']}:{$result['head']['hash']}");
    }
}
