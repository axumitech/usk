<?php

namespace App\Notifications;

use App\Mail\TransactionalEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

final class StaffInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(private readonly string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable)
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return TransactionalEmail::notification([
            'subject' => 'USK — Activez votre compte institutionnel',
            'preheader' => 'Choisissez votre mot de passe pour accéder à votre espace de travail.',
            'eyebrow' => 'VOTRE ESPACE DE TRAVAIL',
            'heading' => 'Votre compte est prêt.',
            'recipientName' => TransactionalEmail::recipientName($notifiable),
            'paragraphs' => ['L’administration de l’Université Simon Kimbangu vous a ouvert un compte institutionnel. Choisissez votre mot de passe pour l’activer.'],
            'actionUrl' => url(route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()], false)),
            'actionLabel' => 'Choisir mon mot de passe',
            'noticeTitle' => 'Un lien personnel et temporaire',
            'notice' => "Ce lien expire dans {$minutes} minutes. Passé ce délai, utilisez « Mot de passe oublié » ou demandez un nouvel envoi à l’administration.",
            'signature' => 'L’administration de l’université',
        ]);
    }
}
