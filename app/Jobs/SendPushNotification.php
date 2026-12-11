<?php

namespace App\Jobs;

use App\Support\Push\WhasendPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Relaie une notification enregistrée vers les navigateurs de son destinataire.
 *
 * Toujours en file d'attente : une panne de Whasend ne bloque ni ne ralentit l'opération d'origine.
 * La clé d'idempotence dérive de l'identifiant de la notification, donc une relance ne crée jamais de doublon.
 */
final class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public function __construct(
        public readonly int $userId,
        public readonly string $notificationId,
        public readonly array $notification,
    ) {
        $this->onQueue('push');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(WhasendPush $push): void
    {
        if (! $push->enabled()) {
            return;
        }

        $response = $push->send($this->userId, $this->notification, 'usk-notification-'.$this->notificationId);

        // 409 : déjà envoyée avec cette clé. 4xx (hors 429) : requête refusée, une relance n'y changerait rien.
        if ($response->successful() || $response->status() === 409) {
            if ($response->json('data.status') === 'no_subscribers') {
                Log::info('Notification push sans appareil abonné.', ['user' => $this->userId, 'notification' => $this->notificationId]);
            }

            return;
        }
        if ($response->clientError() && $response->status() !== 429) {
            Log::warning('Notification push refusée par Whasend.', ['status' => $response->status(), 'code' => $response->json('error.code')]);

            return;
        }

        $response->throw();
    }
}
