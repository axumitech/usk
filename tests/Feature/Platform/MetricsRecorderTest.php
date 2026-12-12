<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Application\Monitoring\MetricsAggregator;
use App\Modules\Platform\Application\Monitoring\MetricsCollector;
use App\Modules\Platform\Application\Monitoring\MetricsRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** PR 6 : chaque requête et chaque exception sont comptées, puis agrégées exactement par la collecte minute. */
final class MetricsRecorderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        File::deleteDirectory(MetricsRecorder::directory());
        config(['operations.metrics.enabled' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(MetricsRecorder::directory());
        parent::tearDown();
    }

    private function value(string $metric, CarbonImmutable $bucket, string $resolution = 'minute'): ?float
    {
        $value = DB::table('metric_samples')->where('metric', $metric)->where('resolution', $resolution)->where('bucket_at', $bucket->toDateTimeString())->value('value');

        return $value === null ? null : (float) $value;
    }

    public function test_requests_are_counted_with_exact_percentiles(): void
    {
        $minute = CarbonImmutable::parse('2026-12-12 10:00:00', 'UTC');
        $this->travelTo($minute->addSeconds(10));
        $recorder = app(MetricsRecorder::class);
        foreach (range(1, 100) as $i) {
            $recorder->request($i <= 3 ? 500 : ($i <= 10 ? 404 : 200), $i, $i % 2 ? 'dashboard.index' : 'login.show');
        }
        $recorder->exception(new \RuntimeException('a'));
        $recorder->exception(new \RuntimeException('b'));
        $recorder->exception(new \LogicException('c'));

        app(MetricsCollector::class)->collect($minute->addMinutes(2));

        $this->assertSame(100.0, $this->value('http.requests', $minute));
        $this->assertSame(3.0, $this->value('http.5xx', $minute));
        $this->assertSame(7.0, $this->value('http.4xx', $minute));
        $this->assertSame(50.5, $this->value('http.avg_ms', $minute));
        $this->assertSame(95.0, $this->value('http.p95_ms', $minute));
        $this->assertSame(99.0, $this->value('http.p99_ms', $minute));
        $this->assertSame(3.0, $this->value('app.exceptions', $minute));
        $meta = json_decode(DB::table('metric_samples')->where('metric', 'app.exceptions')->value('meta'), true);
        $this->assertSame(['RuntimeException' => 2, 'LogicException' => 1], $meta['classes']);
        $this->assertSame([], glob(MetricsRecorder::directory().'/*.log'), 'les fichiers traités sont supprimés');
    }

    public function test_a_real_request_is_measured_by_route_name_never_by_url(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:05', 'UTC'));
        $this->get('/app/login')->assertOk();
        $line = trim((string) file_get_contents(MetricsRecorder::directory().'/http-202612121000.log'));
        $this->assertMatchesRegularExpression('/^200\t[\d.]+\tlogin\.show$/', $line);
    }

    public function test_an_open_minute_is_left_for_the_next_collection(): void
    {
        $now = CarbonImmutable::parse('2026-12-12 10:05:30', 'UTC');
        $this->travelTo($now);
        app(MetricsRecorder::class)->request(200, 12, 'x');
        app(MetricsCollector::class)->collect($now);
        $this->assertNull($this->value('http.requests', $now->startOfMinute()));
        $this->assertSame(0.0, $this->value('http.requests', $now->startOfMinute()->subMinutes(2)), 'une minute close sans requête compte zéro');
        $this->assertCount(1, glob(MetricsRecorder::directory().'/*.log'));
    }

    public function test_switching_metrics_off_records_nothing(): void
    {
        config(['operations.metrics.enabled' => false]);
        $this->get('/app/login')->assertOk();
        $this->assertSame([], glob(MetricsRecorder::directory().'/*.log') ?: []);
        $this->artisan('usk:metrics-collect')->assertSuccessful();
        $this->assertSame(0, DB::table('metric_samples')->count());
    }

    public function test_hourly_aggregation_sums_counters_and_averages_gauges_then_prunes(): void
    {
        $hour = CarbonImmutable::parse('2026-12-12 08:00:00', 'UTC');
        foreach ([0 => [10, 40.0], 1 => [20, 60.0]] as $offset => [$requests, $memory]) {
            DB::table('metric_samples')->insert([
                ['metric' => 'http.requests', 'resolution' => 'minute', 'bucket_at' => $hour->addMinutes($offset)->toDateTimeString(), 'value' => $requests, 'samples' => 1],
                ['metric' => 'system.memory_pct', 'resolution' => 'minute', 'bucket_at' => $hour->addMinutes($offset)->toDateTimeString(), 'value' => $memory, 'samples' => 1],
            ]);
        }
        DB::table('metric_samples')->insert(['metric' => 'http.requests', 'resolution' => 'minute', 'bucket_at' => $hour->subDays(3)->toDateTimeString(), 'value' => 1, 'samples' => 1]);

        $result = app(MetricsAggregator::class)->run($hour->addHours(2)->addMinutes(5));

        $this->assertSame(30.0, $this->value('http.requests', $hour, 'hour'));
        $this->assertSame(50.0, $this->value('system.memory_pct', $hour, 'hour'));
        $this->assertSame(60.0, (float) DB::table('metric_samples')->where('metric', 'system.memory_pct')->where('resolution', 'hour')->value('max'));
        $this->assertSame(1, $result['pruned']);
        app(MetricsAggregator::class)->run($hour->addHours(2)->addMinutes(5));
        $this->assertSame(30.0, $this->value('http.requests', $hour, 'hour'), 'l’agrégation est idempotente');
    }
}
