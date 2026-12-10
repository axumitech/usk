<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de défense en profondeur (audit SEC-V03) : CSP à nonce, HSTS, Permissions-Policy.
 * Les réponses qui définissent déjà leur propre CSP (aperçus de fichiers en bac à sable) la conservent.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $mode = config('security.csp');
        if (in_array($mode, ['enforce', 'report-only'], true)) {
            Vite::useCspNonce();
        }

        $response = $next($request);

        if (in_array($mode, ['enforce', 'report-only'], true)) {
            $header = $mode === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only';
            if (! $response->headers->has('Content-Security-Policy') && ! $response->headers->has($header)) {
                $response->headers->set($header, $this->policy($request, (string) Vite::cspNonce()));
            }
        }
        if (! $response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        }
        if (! $response->headers->has('Cross-Origin-Opener-Policy')) {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        }
        if (config('security.hsts') && $request->isSecure() && ! app()->environment('local')) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.max(0, (int) config('security.hsts_max_age')).'; includeSubDomains');
        }
        $response->headers->remove('X-Powered-By');
        if (function_exists('header_remove') && ! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    private function policy(Request $request, string $nonce): string
    {
        $hot = $this->hotOrigin();
        $realtime = $this->realtimeOrigin($request);
        $extra = fn (string $key) => trim((string) config('security.'.$key));
        $directives = [
            'default-src' => "'self'",
            'script-src' => trim("'self' 'nonce-{$nonce}' {$hot}"),
            // React, Inertia et SweetAlert posent des styles en ligne (attribut style) : un nonce ne peut pas les couvrir.
            'style-src' => trim("'self' 'unsafe-inline' {$hot}"),
            'img-src' => trim("'self' data: blob: https: ".$extra('csp_img_src')),
            'font-src' => "'self' data:",
            'media-src' => "'self' blob:",
            'connect-src' => trim("'self' {$realtime} ".($hot ? $hot.' '.preg_replace('#^http#', 'ws', $hot) : '').' '.$extra('csp_connect_src')),
            'frame-src' => trim("'self' ".$extra('csp_frame_src')),
            'worker-src' => "'self'",
            'manifest-src' => "'self'",
            'object-src' => "'none'",
            'base-uri' => "'self'",
            'frame-ancestors' => "'self'",
            // Lot F (ZAP 10055) : form-action ne se replie pas sur default-src. Aucun formulaire n'envoie hors du site.
            'form-action' => "'self'",
        ];

        return implode('; ', array_map(fn ($name, $value) => $name.' '.preg_replace('/\s+/', ' ', $value), array_keys($directives), $directives));
    }

    private function hotOrigin(): string
    {
        $file = Vite::hotFile();
        if (! is_file($file)) {
            return '';
        }
        $url = trim((string) file_get_contents($file));
        $parts = parse_url($url);

        return isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.(str_contains($parts['host'], ':') && ! str_starts_with($parts['host'], '[') ? '['.$parts['host'].']' : $parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '')
            : '';
    }

    private function realtimeOrigin(Request $request): string
    {
        if (config('broadcasting.default') !== 'reverb') {
            return '';
        }
        $realtime = config('security.realtime');
        $secure = ($realtime['scheme'] ?? null) ? $realtime['scheme'] === 'https' : $request->isSecure();
        $host = trim((string) ($realtime['host'] ?? '')) ?: $request->getHost();
        $port = (int) ($realtime['port'] ?? 0) ?: ($secure ? 443 : 80);

        return ($secure ? 'wss' : 'ws').'://'.$host.':'.$port;
    }
}
