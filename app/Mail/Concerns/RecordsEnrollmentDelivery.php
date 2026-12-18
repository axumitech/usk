<?php

namespace App\Mail\Concerns;

use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mail de dossier d'admission envoyé par la file d'attente : c'est le worker qui inscrit au journal du dossier
 * « email_sent » une fois le message réellement remis au serveur SMTP, ou « email_failed » après le dernier essai.
 */
trait RecordsEnrollmentDelivery
{
    /** Deux nouveaux essais espacés : une panne SMTP passagère ne fait pas perdre le message. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @return array<string, mixed> */
    abstract protected function deliveryPayload(): array;

    /** @param  MailFactory|Mailer  $mailer */
    public function send($mailer)
    {
        $sent = parent::send($mailer);
        $this->recordDelivery('email_sent');

        return $sent;
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Échec définitif d’envoi d’un email de dossier', ['enrollment_id' => $this->enrollment->id, ...$this->deliveryPayload(), 'error' => $exception->getMessage()]);
        $this->recordDelivery('email_failed');
    }

    private function recordDelivery(string $event): void
    {
        try {
            $this->enrollment->events()->create(['event' => $event, 'payload' => $this->deliveryPayload(), 'occurred_at' => now()]);
        } catch (Throwable) {
            Log::warning('Résultat d’envoi d’email non journalisé', ['enrollment_id' => $this->enrollment->id, 'outcome' => $event]);
        }
    }
}
