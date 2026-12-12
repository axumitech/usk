<?php

namespace App\Console\Commands;

use App\Models\Student\AcademicAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Purge les événements de sécurité plus anciens que la durée de conservation (12 mois par défaut, arbitrage 3).
 * Le journal d'audit scellé n'est jamais purgé (arbitrage 2) : la purge y est seulement consignée.
 */
final class PruneSecurityEvents extends Command
{
    protected $signature = 'usk:security-prune {--dry-run : Compter sans supprimer}';

    protected $description = 'Supprimer les événements de sécurité au-delà de la durée de conservation (le journal d’audit n’est jamais touché).';

    public function handle(): int
    {
        $months = max(1, (int) config('security.monitoring.retention_months', 12));
        $cutoff = now()->subMonths($months);
        $old = fn () => DB::table('security_events')->where('created_at', '<', $cutoff);
        if ($this->option('dry-run')) {
            $this->info($old()->count()." événement(s) antérieur(s) au {$cutoff->format('d/m/Y')} seraient supprimés.");

            return self::SUCCESS;
        }
        $deleted = 0;
        do {
            $ids = $old()->orderBy('id')->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : DB::table('security_events')->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        if ($deleted > 0) {
            AcademicAudit::create(['actor_id' => null, 'action' => 'security_events_pruned', 'entity_type' => 'security_events', 'entity_id' => 0,
                'reason' => "Conservation de {$months} mois : événements antérieurs au {$cutoff->format('d/m/Y')} supprimés.", 'data' => ['deleted' => $deleted, 'before' => $cutoff->toIso8601String()]]);
        }
        $this->info("{$deleted} événement(s) supprimé(s).");

        return self::SUCCESS;
    }
}
