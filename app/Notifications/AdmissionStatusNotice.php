<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Follow-up of an application in the candidate space (analysis started or finished, refusal with its reason). */
final class AdmissionStatusNotice extends Notification
{
    public function __construct(private array $data) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->data;
    }
}
