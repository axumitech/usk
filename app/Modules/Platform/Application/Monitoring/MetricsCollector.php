<?php

namespace App\Modules\Platform\Application\Monitoring;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Collecte minute : agrège les fichiers de requêtes et d'exceptions des minutes terminées, puis relève l'état du
 * système, de la base, des files et des sessions. Une mesure impossible n'est pas écrite : l'écran l'affiche
 * « Indisponible », jamais zéro.
 */
final class MetricsCollector
{
    /** Compteurs : additionnés lors de l'agrégation horaire. Les autres métriques sont des moyennes (avec maximum). */
    public const COUNTERS = ['http.requests', 'http.4xx', 'http.5xx', 'app.exceptions'];

    /** @return array<string, float> métriques écrites pour la minute en cours */
    public function collect(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $started = hrtime(true);
        $this->drain($now);
        $bucket = $now->startOfMinute();
        $values = array_filter([
            ...$this->system(),
            ...$this->database(),
            ...$this->queue(),
            ...$this->sessions(),
        ], fn ($sample) => $sample !== null);
        $values['collector.ms'] = [round((hrtime(true) - $started) / 1_000_000, 1), null];
        foreach ($values as $metric => [$value, $meta]) {
            $this->write($metric, $bucket, (float) $value, $meta);
        }

        return array_map(fn ($sample) => (float) $sample[0], $values);
    }

    /** Agrège les fichiers des minutes closes (une minute de marge pour les requêtes encore en cours), puis les supprime. */
    private function drain(CarbonImmutable $now): void
    {
        $directory = MetricsRecorder::directory();
        $last = $now->startOfMinute()->subMinutes(2);
        $files = is_dir($directory) ? (glob($directory.'/*.log') ?: []) : [];
        $seen = ['http' => [], 'exceptions' => []];
        foreach ($files as $file) {
            if (! preg_match('/(http|exceptions)-(\d{12})\.log$/', $file, $match)) {
                continue;
            }
            $minute = CarbonImmutable::createFromFormat('YmdHi', $match[2], 'UTC')->startOfMinute();
            if ($minute->greaterThan($last)) {
                continue;
            }
            $lines = array_filter(explode("\n", (string) @file_get_contents($file)));
            @unlink($file);
            $match[1] === 'http' ? $this->http($minute, $lines) : $this->exceptions($minute, $lines);
            $seen[$match[1]][$minute->getTimestamp()] = true;
        }
        // La minute close sans aucun fichier a réellement compté zéro requête et zéro exception : c'est une mesure.
        if (! isset($seen['http'][$last->getTimestamp()]) && ! $this->exists('http.requests', $last)) {
            $this->http($last, []);
        }
        if (! isset($seen['exceptions'][$last->getTimestamp()]) && ! $this->exists('app.exceptions', $last)) {
            $this->exceptions($last, []);
        }
    }

    /** @param list<string> $lines */
    private function http(CarbonImmutable $minute, array $lines): void
    {
        $durations = [];
        $routes = [];
        $client = $server = 0;
        foreach ($lines as $line) {
            [$status, $duration, $route] = array_pad(explode("\t", $line, 3), 3, '-');
            $status = (int) $status;
            $duration = (float) $duration;
            $durations[] = $duration;
            $client += $status >= 400 && $status < 500 ? 1 : 0;
            $server += $status >= 500 ? 1 : 0;
            $routes[$route] ??= [0, 0.0];
            $routes[$route][0]++;
            $routes[$route][1] += $duration;
        }
        $count = count($durations);
        $routes = collect($routes)->map(fn ($row, $route) => ['route' => (string) $route, 'count' => $row[0], 'ms' => round($row[1] / $row[0], 1)])->values();
        $this->write('http.requests', $minute, $count, $count ? [
            'top' => $routes->sortByDesc('count')->take(5)->values()->all(),
            'slow' => $routes->sortByDesc('ms')->take(5)->values()->all(),
        ] : null);
        $this->write('http.4xx', $minute, $client);
        $this->write('http.5xx', $minute, $server);
        if ($count) {
            sort($durations);
            $this->write('http.avg_ms', $minute, round(array_sum($durations) / $count, 1));
            $this->write('http.p95_ms', $minute, $this->percentile($durations, 0.95));
            $this->write('http.p99_ms', $minute, $this->percentile($durations, 0.99));
        }
    }

    /** @param list<string> $lines */
    private function exceptions(CarbonImmutable $minute, array $lines): void
    {
        $classes = array_count_values(array_map('trim', $lines));
        arsort($classes);
        $this->write('app.exceptions', $minute, count($lines), $classes ? ['classes' => array_slice($classes, 0, 10, true)] : null);
    }

    /** @param list<float> $sorted */
    private function percentile(array $sorted, float $rank): float
    {
        return $sorted[max(0, (int) ceil($rank * count($sorted)) - 1)];
    }

    /** @return array<string, array{0: float, 1: ?array<string, mixed>}|null> */
    private function system(): array
    {
        $load = function_exists('sys_getloadavg') ? @sys_getloadavg() : false;
        $cores = is_readable('/proc/cpuinfo') ? (int) preg_match_all('/^processor\s*:/m', (string) @file_get_contents('/proc/cpuinfo')) : 0;
        $memory = null;
        if (is_readable('/proc/meminfo') && preg_match('/MemTotal:\s+(\d+).*?MemAvailable:\s+(\d+)/s', (string) @file_get_contents('/proc/meminfo'), $m) && (int) $m[1] > 0) {
            $memory = [round(100 * (1 - $m[2] / $m[1]), 1), ['total_mb' => (int) round($m[1] / 1024), 'available_mb' => (int) round($m[2] / 1024)]];
        }
        $total = @disk_total_space(base_path());
        $free = @disk_free_space(base_path());

        return [
            'system.load1' => is_array($load) ? [round($load[0], 2), $cores > 0 ? ['cores' => $cores] : null] : null,
            'system.memory_pct' => $memory,
            'system.disk_pct' => $total && $free !== false ? [round(100 * (1 - $free / $total), 1), ['total_gb' => round($total / 1073741824, 1), 'free_gb' => round($free / 1073741824, 1)]] : null,
        ];
    }

    /** @return array<string, array{0: float, 1: ?array<string, mixed>}|null> */
    private function database(): array
    {
        $started = hrtime(true);
        try {
            DB::select('select 1');
        } catch (Throwable) {
            return ['db.up' => [0, null]];
        }
        $latency = round((hrtime(true) - $started) / 1_000_000, 2);
        $driver = DB::connection()->getDriverName();
        $size = rescue(fn () => match ($driver) {
            'pgsql' => (int) DB::selectOne('select pg_database_size(current_database()) as size')->size,
            'sqlite' => is_file((string) DB::connection()->getDatabaseName()) ? filesize((string) DB::connection()->getDatabaseName()) : null,
            default => null,
        }, null, false);
        $pg = $driver === 'pgsql' ? rescue(fn () => [
            (int) DB::selectOne('select count(*) as n from pg_stat_activity where datname = current_database()')->n,
            (int) DB::selectOne('select count(*) as n from pg_locks where not granted')->n,
        ], null, false) : null;

        return [
            'db.up' => [1, null],
            'db.latency_ms' => [$latency, null],
            'db.size_mb' => $size !== null ? [round($size / 1048576, 1), null] : null,
            'db.connections' => $pg ? [$pg[0], null] : null,
            'db.locks_waiting' => $pg ? [$pg[1], null] : null,
        ];
    }

    /** @return array<string, array{0: float, 1: null}|null> */
    private function queue(): array
    {
        return rescue(function () {
            $oldest = DB::table('jobs')->min('available_at');

            return [
                'queue.pending' => [DB::table('jobs')->count(), null],
                'queue.failed' => [DB::table('failed_jobs')->count(), null],
                'queue.oldest_s' => [$oldest ? max(0, time() - (int) $oldest) : 0, null],
            ];
        }, [], false);
    }

    /** @return array<string, array{0: float, 1: null}|null> */
    private function sessions(): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return rescue(fn () => ['sessions.active' => [DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')->where('last_activity', '>=', time() - 900)->count(), null]], [], false);
    }

    /** @param array<string, mixed>|null $meta */
    private function write(string $metric, CarbonImmutable $bucket, float $value, ?array $meta = null): void
    {
        DB::table('metric_samples')->upsert([[
            'metric' => $metric, 'resolution' => 'minute', 'bucket_at' => $bucket->toDateTimeString(),
            'value' => $value, 'max' => null, 'samples' => 1, 'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]], ['metric', 'resolution', 'bucket_at'], ['value', 'meta']);
    }

    private function exists(string $metric, CarbonImmutable $bucket): bool
    {
        return DB::table('metric_samples')->where('metric', $metric)->where('resolution', 'minute')->where('bucket_at', $bucket->toDateTimeString())->exists();
    }

    /** Signal de vie de la file, écrit au plus toutes les 30 secondes par chaque worker. */
    public static function workerHeartbeat(): void
    {
        static $last = 0;
        if (time() - $last < 30) {
            return;
        }
        $last = time();
        rescue(fn () => Cache::put('usk:queue-heartbeat', now()->toIso8601String(), 900), null, false);
    }
}
