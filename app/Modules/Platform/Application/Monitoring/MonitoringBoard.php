<?php

namespace App\Modules\Platform\Application\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Données de l'écran Monitoring. Chaque valeur porte sa nature (temps réel, dernière minute, période) et sa
 * fraîcheur ; une valeur absente reste null et s'affiche « Indisponible ».
 */
final class MonitoringBoard
{
    public const PERIODS = ['1h' => [60, 'minute'], '24h' => [1440, 'minute'], '7d' => [10080, 'hour'], '30d' => [43200, 'hour']];

    public const SERIES = ['http.requests', 'http.5xx', 'http.p95_ms', 'app.exceptions', 'system.load1', 'system.memory_pct', 'system.disk_pct', 'db.latency_ms', 'queue.pending', 'sessions.active'];

    public function __construct(private readonly PlatformAlerts $alerts) {}

    public function period(mixed $value): string
    {
        return is_string($value) && isset(self::PERIODS[$value]) ? $value : '1h';
    }

    /** @return array<string, mixed> */
    public function page(string $period): array
    {
        return [
            'enabled' => (bool) config('operations.metrics.enabled'),
            'period' => $period,
            'latest' => $this->latest(),
            'live' => $this->live(),
            'traffic' => $this->traffic($period),
            'series' => $this->series($period),
            'rules' => $this->alerts->rules(),
            'staleMinutes' => (int) config('operations.metrics.stale_minutes'),
        ];
    }

    /** Dernier échantillon minute de chaque métrique, avec son âge. @return array<string, array{value: float, at: string, age: int, stale: bool, meta: mixed}> */
    private function latest(): array
    {
        $since = CarbonImmutable::now('UTC')->subHours(2)->toDateTimeString();
        $rows = DB::table('metric_samples as s')->where('s.resolution', 'minute')->where('s.bucket_at', '>=', $since)
            ->whereRaw('s.bucket_at = (select max(t.bucket_at) from metric_samples t where t.metric = s.metric and t.resolution = ?)', ['minute'])
            ->get(['s.metric', 's.value', 's.bucket_at', 's.meta']);
        $stale = (int) config('operations.metrics.stale_minutes') * 60;

        return $rows->mapWithKeys(function ($row) use ($stale) {
            $at = CarbonImmutable::parse($row->bucket_at, 'UTC');
            $age = max(0, now()->getTimestamp() - $at->getTimestamp());
            // Les compteurs HTTP portent sur une minute close il y a deux minutes : marge dans le seuil de fraîcheur.
            $margin = str_starts_with($row->metric, 'http.') || $row->metric === 'app.exceptions' ? 180 : 0;

            return [$row->metric => ['value' => (float) $row->value, 'at' => $at->toIso8601String(), 'age' => $age, 'stale' => $age > $stale + $margin, 'meta' => $row->meta ? json_decode($row->meta, true) : null]];
        })->all();
    }

    /** Valeurs lues à l'ouverture de la page. @return array<string, mixed> */
    private function live(): array
    {
        $started = hrtime(true);
        $up = rescue(fn () => (bool) DB::select('select 1'), false, false);
        $latency = $up ? round((hrtime(true) - $started) / 1_000_000, 2) : null;
        $oldest = $up ? DB::table('jobs')->min('available_at') : null;

        return [
            'database' => ['up' => $up, 'latency_ms' => $latency, 'driver' => DB::connection()->getDriverName()],
            'queue' => $up ? ['pending' => DB::table('jobs')->count(), 'failed' => DB::table('failed_jobs')->count(), 'oldest_s' => $oldest ? max(0, time() - (int) $oldest) : null, 'connection' => (string) config('queue.default')] : null,
            'scheduler' => $this->heartbeat('usk:scheduler-heartbeat'),
            'worker' => $this->heartbeat('usk:queue-heartbeat'),
            'sessions' => $up && config('session.driver') === 'database'
                ? DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->whereNotNull('user_id')->where('last_activity', '>=', time() - 900)->count()
                : null,
            'collector' => $this->heartbeat(null),
        ];
    }

    /** @return array{at: ?string, age: ?int} */
    private function heartbeat(?string $key): array
    {
        $at = $key === null
            ? DB::table('metric_samples')->where('metric', 'collector.ms')->where('resolution', 'minute')->max('bucket_at')
            : Cache::get($key);
        if (! is_string($at)) {
            return ['at' => null, 'age' => null];
        }
        $time = CarbonImmutable::parse($at, 'UTC');

        return ['at' => $time->toIso8601String(), 'age' => max(0, now()->getTimestamp() - $time->getTimestamp())];
    }

    /** Requêtes, erreurs, temps de réponse, routes et exceptions sur la période. @return array<string, mixed>|null */
    private function traffic(string $period): ?array
    {
        [$minutes] = self::PERIODS[$period];
        $since = CarbonImmutable::now('UTC')->subMinutes($minutes)->toDateTimeString();
        $resolution = self::PERIODS[$period][1];
        $totals = DB::table('metric_samples')->where('resolution', $resolution)->where('bucket_at', '>=', $since)
            ->whereIn('metric', ['http.requests', 'http.4xx', 'http.5xx', 'app.exceptions'])->groupBy('metric')
            ->selectRaw('metric, sum(value) as total')->pluck('total', 'metric');
        if (! isset($totals['http.requests'])) {
            return null;
        }
        $weighted = DB::table('metric_samples as d')->join('metric_samples as r', function ($join) {
            $join->on('r.bucket_at', '=', 'd.bucket_at')->on('r.resolution', '=', 'd.resolution')->where('r.metric', '=', 'http.requests');
        })->where('d.resolution', $resolution)->where('d.bucket_at', '>=', $since)->where('d.metric', 'http.avg_ms')
            ->selectRaw('sum(d.value * r.value) as weighted, sum(r.value) as n')->first();
        $peak = DB::table('metric_samples')->where('resolution', $resolution)->where('bucket_at', '>=', $since)->whereIn('metric', ['http.p95_ms', 'http.p99_ms'])
            ->groupBy('metric')->selectRaw('metric, max(value) as peak')->pluck('peak', 'metric');

        // Routes et exceptions : détail minute, disponible sur 48 heures.
        $routes = [];
        $classes = [];
        DB::table('metric_samples')->where('resolution', 'minute')->where('bucket_at', '>=', CarbonImmutable::now('UTC')->subMinutes(min($minutes, 2880))->toDateTimeString())
            ->whereIn('metric', ['http.requests', 'app.exceptions'])->whereNotNull('meta')->select(['id', 'metric', 'meta'])
            ->lazyById(500)->each(function ($row) use (&$routes, &$classes) {
                $meta = json_decode($row->meta, true) ?: [];
                if ($row->metric === 'app.exceptions') {
                    foreach ($meta['classes'] ?? [] as $class => $count) {
                        $classes[$class] = ($classes[$class] ?? 0) + $count;
                    }

                    return;
                }
                // Une même route peut figurer dans les deux classements d'une minute : comptée une fois.
                foreach (collect([...($meta['top'] ?? []), ...($meta['slow'] ?? [])])->keyBy('route') as $key => $route) {
                    $routes[$key] ??= ['route' => (string) $key, 'count' => 0, 'total' => 0.0];
                    $routes[$key]['count'] += $route['count'];
                    $routes[$key]['total'] += $route['count'] * $route['ms'];
                }
            });
        $routes = collect($routes)->map(fn ($r) => ['route' => $r['route'], 'count' => $r['count'], 'ms' => $r['count'] ? round($r['total'] / $r['count'], 1) : 0]);
        arsort($classes);
        $requests = (int) $totals['http.requests'];

        return [
            'requests' => $requests,
            'client_errors' => (int) ($totals['http.4xx'] ?? 0),
            'server_errors' => (int) ($totals['http.5xx'] ?? 0),
            'error_rate' => $requests ? round(100 * ($totals['http.5xx'] ?? 0) / $requests, 2) : 0.0,
            'avg_ms' => $weighted && $weighted->n ? round($weighted->weighted / $weighted->n, 1) : null,
            'p95_ms' => isset($peak['http.p95_ms']) ? (float) $peak['http.p95_ms'] : null,
            'p99_ms' => isset($peak['http.p99_ms']) ? (float) $peak['http.p99_ms'] : null,
            'exceptions' => (int) ($totals['app.exceptions'] ?? 0),
            'top' => $routes->sortByDesc('count')->take(8)->values()->all(),
            'slow' => $routes->sortByDesc('ms')->take(8)->values()->all(),
            'classes' => collect($classes)->take(8)->map(fn ($count, $class) => ['class' => $class, 'count' => $count])->values()->all(),
        ];
    }

    /** Séries de la période ; les minutes sans mesure restent absentes (trous), jamais des zéros. @return array<string, list<array{0: int, 1: float}>> */
    private function series(string $period): array
    {
        [$minutes, $resolution] = self::PERIODS[$period];
        $since = CarbonImmutable::now('UTC')->subMinutes($minutes)->toDateTimeString();
        $series = array_fill_keys(self::SERIES, []);
        DB::table('metric_samples')->where('resolution', $resolution)->where('bucket_at', '>=', $since)->whereIn('metric', self::SERIES)
            ->orderBy('bucket_at')->get(['metric', 'bucket_at', 'value'])
            ->each(function ($row) use (&$series) {
                $series[$row->metric][] = [CarbonImmutable::parse($row->bucket_at, 'UTC')->getTimestamp() * 1000, (float) $row->value];
            });

        return $series;
    }
}
