<?php

namespace App\Modules\Platform\Application\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Agrégation horaire des échantillons minute (somme des compteurs, moyenne et maximum des jauges), puis purge. */
final class MetricsAggregator
{
    /** @return array{hours: int, pruned: int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $current = $now->startOfHour();
        $hours = 0;
        for ($hour = $current->subHours((int) config('operations.metrics.minute_retention_hours')); $hour->lessThan($current); $hour = $hour->addHour()) {
            $hours += $this->hour($hour);
        }
        $pruned = DB::table('metric_samples')->where('resolution', 'minute')->where('bucket_at', '<', $now->subHours((int) config('operations.metrics.minute_retention_hours'))->toDateTimeString())->delete()
            + DB::table('metric_samples')->where('resolution', 'hour')->where('bucket_at', '<', $now->subDays((int) config('operations.metrics.hour_retention_days'))->toDateTimeString())->delete();

        return ['hours' => $hours, 'pruned' => $pruned];
    }

    /** Recalcule une heure close (idempotent) ; renvoie 1 si elle contenait des échantillons. */
    private function hour(CarbonImmutable $hour): int
    {
        $rows = DB::table('metric_samples')->where('resolution', 'minute')
            ->where('bucket_at', '>=', $hour->toDateTimeString())->where('bucket_at', '<', $hour->addHour()->toDateTimeString())
            ->groupBy('metric')->selectRaw('metric, sum(value) as total, avg(value) as average, max(value) as peak, count(*) as n')->get();
        if ($rows->isEmpty()) {
            return 0;
        }
        DB::table('metric_samples')->upsert($rows->map(fn ($row) => [
            'metric' => $row->metric, 'resolution' => 'hour', 'bucket_at' => $hour->toDateTimeString(),
            'value' => round(in_array($row->metric, MetricsCollector::COUNTERS, true) ? (float) $row->total : (float) $row->average, 2),
            'max' => (float) $row->peak, 'samples' => (int) $row->n, 'meta' => null,
        ])->all(), ['metric', 'resolution', 'bucket_at'], ['value', 'max', 'samples']);

        return 1;
    }
}
