<?php

namespace App\Console\Commands;

use App\Modules\Platform\Application\Monitoring\MetricsAggregator;
use Illuminate\Console\Command;

/** Agrégation horaire des métriques et purge selon la conservation (48 h à la minute, 90 jours à l'heure). */
final class AggregateMetrics extends Command
{
    protected $signature = 'usk:metrics-aggregate';

    protected $description = 'Agréger les métriques à l’heure et purger les échantillons expirés.';

    public function handle(MetricsAggregator $aggregator): int
    {
        $result = $aggregator->run();
        $this->info($result['hours'].' heure(s) agrégée(s), '.$result['pruned'].' échantillon(s) purgé(s).');

        return self::SUCCESS;
    }
}
