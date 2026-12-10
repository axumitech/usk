<?php

namespace App\Support\Push;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client des notifications push web de Whasend (https://whasend.net/docs#push).
 *
 * Seul le serveur parle à Whasend : la clé API n'atteint jamais le navigateur,
 * qui ne connaît que la clé publique VAPID.
 */
final class WhasendPush
{
    private const PUBLIC_KEY_CACHE = 'whasend.push.public-key';

    public function enabled(): bool
    {
        return (bool) config('services.whasend.push_enabled') && filled(config('services.whasend.key'));
    }

    /** Clé VAPID publique à transmettre au navigateur ; null si le push n'est pas disponible. */
    public function publicKey(): ?string
    {
        if (! $this->enabled()) {
            return null;
        }
        if (filled($configured = config('services.whasend.vapid_public_key'))) {
            return $configured;
        }
        if (Cache::has(self::PUBLIC_KEY_CACHE)) {
            return Cache::get(self::PUBLIC_KEY_CACHE) ?: null;
        }

        $key = rescue(function () {
            $response = $this->client()->get('/push/public-key')->throw();

            return $response->json('data.public_key') ?? $response->json('data.key') ?? $response->json('public_key');
        }, null, report: false);

        // Un échec n'est retenu que quelques minutes, pour ne pas interroger Whasend à chaque page.
        Cache::put(self::PUBLIC_KEY_CACHE, is_string($key) ? $key : '', is_string($key) ? now()->addDay() : now()->addMinutes(5));

        return is_string($key) ? $key : null;
    }

    /** Associe le navigateur à l'utilisateur (ou le réassocie si un autre compte l'utilisait). */
    public function subscribe(int $userId, array $subscription, ?string $userAgent): Response
    {
        return $this->client()->put('/push/subscriptions', array_filter([
            'external_user_id' => (string) $userId,
            'subscription' => $subscription,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
        ]));
    }

    public function unsubscribe(int $userId, string $endpoint): Response
    {
        return $this->client()->delete('/push/subscriptions', [
            'external_user_id' => (string) $userId,
            'endpoint' => $endpoint,
        ]);
    }

    public function forgetUser(int $userId): Response
    {
        return $this->client()->delete('/push/users/'.$userId.'/subscriptions');
    }

    /**
     * @param  array{title: string, body: string, url?: string, tag?: string, icon?: string}  $notification
     */
    public function send(int $userId, array $notification, string $idempotencyKey): Response
    {
        return $this->client()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/push/notifications', ['to_user' => (string) $userId] + $notification);
    }

    private function client(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.whasend.url'), '/'))
            ->withToken((string) config('services.whasend.key'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout((int) config('services.whasend.timeout', 10));
    }
}
