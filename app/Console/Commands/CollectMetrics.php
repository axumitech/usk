<?php

namespace App\Console\Commands;

use App\Modules\Platform\Application\Monitoring\MetricsCollector;
use App\Modules\Platform\Application\Monitoring\PlatformAlerts;
use Illuminate\Console\Command;

/** Collecte minute du monitoring maison, puis évaluation des règles d'alerte. */
final class CollectMetrics extends Command
{
    protected $signature = 'usk:metrics-collect';

    protected $description = 'Relever les métriques de la minute (requêtes, système, base, files) et évaluer les alertes de santé.';

    public function handle(MetricsCollector $collector, PlatformAlerts $alerts): int
    {
        if (! config('operations.metrics.enabled')) {
            $this->info('Collecte désactivée (OPERATIONS_METRICS=false).');

            return self::SUCCESS;
        }
        $values = $collector->collect();
        $alerts->evaluate();
        $this->info(count($values).' métriques relevées en '.($values['collector.ms'] ?? 0).' ms.');

        return self::SUCCESS;
    }
}
