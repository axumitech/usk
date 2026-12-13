<?php

namespace App\Notifications;

use App\Mail\TransactionalEmail;
use Illuminate\Notifications\Notification;

final class ProfessorInvitationNotice extends Notification
{
    public function __construct(private readonly string $recipientName, private readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable)
    {
        return TransactionalEmail::notification([
            'subject' => 'USK — Activez votre espace enseignant',
            'preheader' => 'Choisissez votre mot de passe pour accéder à votre espace enseignant.',
            'eyebrow' => 'VOTRE ESPACE ENSEIGNANT',
            'heading' => 'Votre espace vous attend.',
            'recipientName' => $this->recipientName,
            'paragraphs' => ['L’administration de l’Université Simon Kimbangu vous invite à activer votre espace enseignant. Choisissez votre mot de passe pour y accéder.'],
            'actionUrl' => $this->url,
            'actionLabel' => 'Activer mon espace',
            'noticeTitle' => 'Un lien personnel et temporaire',
            'notice' => 'Ce lien est valable 48 heures et ne peut servir qu’une fois. Si vous n’attendiez pas cette invitation, vous pouvez ignorer cet email.',
            'signature' => 'L’administration de l’université',
        ]);
    }
}
