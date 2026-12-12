<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Application\Monitoring\MetricsRecorder;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ObserveHttp
{
    public function __construct(private readonly MetricsRecorder $metrics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $log = (bool) config('operations.http_log');
        $measure = $this->metrics->enabled();
        if (! $log && ! $measure) {
            return $next($request);
        }

        $started = hrtime(true);
        $response = $next($request);
        $elapsed = (hrtime(true) - $started) / 1_000_000;
        $status = $response->getStatusCode();
        if ($measure) {
            // Nom de route ou gabarit d'URL, jamais l'URL réelle (elle peut contenir des identifiants).
            $route = $request->route();
            $this->metrics->request($status, $elapsed, $route ? ($route->getName() ?? $route->uri()) : null);
        }
        if (! $log) {
            return $response;
        }

        $id = (string) Str::uuid();
        $response->headers->set('X-Request-ID', $id);
        $duration = (int) $elapsed;
        if ($status >= 500 || $duration >= config('operations.http_slow_ms')) {
            try {
                Log::warning('http.request.threshold', [
                    'request_id' => $id,
                    'route' => $request->route()?->getName() ?? 'unnamed',
                    'status' => $status,
                    'duration_ms' => $duration,
                ]);
            } catch (Throwable) {
                // An unavailable log sink must not change the result of a committed request.
            }
        }

        return $response;
    }
}
