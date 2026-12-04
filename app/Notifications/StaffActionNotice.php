<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Internal notice for a member of staff or a juror: something awaits an action. The url is always an internal path. */
final class StaffActionNotice extends Notification
{
    public function __construct(private string $title, private string $reference, private string $url, private ?string $comment = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'reference' => $this->reference, 'url' => $this->url, 'comment' => $this->comment, 'status' => 'action_expected'];
    }
}
