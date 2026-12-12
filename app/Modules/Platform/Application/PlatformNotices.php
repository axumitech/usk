<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use App\Notifications\StaffActionNotice;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Cloche de la console plateforme : mêmes notifications internes que le reste de l'application (enregistrées,
 * poussées sur les navigateurs abonnés et rafraîchies en temps réel), adressées aux super administrateurs.
 * Un envoi en échec ne bloque jamais l'opération d'origine.
 */
final class PlatformNotices
{
    /** Prévient les super administrateurs actifs, sauf l'auteur de l'action. Le lien est un chemin interne. */
    public function toSuperAdmins(string $title, string $reference, string $url, ?string $comment = null, ?int $except = null): void
    {
        $this->send(User::role('super-admin')->whereNull('deactivated_at')->when($except, fn ($query) => $query->whereKeyNot($except))->get(), $title, $reference, $url, $comment);
    }

    /** @param  iterable<User>|User  $recipients */
    public function send(iterable|User $recipients, string $title, string $reference, string $url, ?string $comment = null): void
    {
        $recipients = $recipients instanceof User ? collect([$recipients]) : Collection::make($recipients);
        if ($recipients->isEmpty()) {
            return;
        }
        rescue(fn () => Notification::send($recipients, new StaffActionNotice($title, $reference, $url, $comment)));
    }

    /** @return MorphMany<DatabaseNotification, User> */
    public function query(User $user): MorphMany
    {
        return $user->notifications()->where('type', StaffActionNotice::class);
    }

    /** @return array<string, mixed> unread_count et les 15 dernières notifications */
    public function summary(User $user): array
    {
        $query = $this->query($user);

        return [
            'unread_count' => (clone $query)->whereNull('read_at')->count(),
            'items' => $query->orderByRaw('read_at IS NOT NULL')->latest()->limit(15)->get()->map(fn (DatabaseNotification $notice) => [
                'id' => $notice->id, 'kind' => 'staff', 'reference' => $notice->data['reference'] ?? '', 'title' => $notice->data['title'] ?? null,
                'comment' => $notice->data['comment'] ?? null, 'status' => $notice->data['status'] ?? null,
                'created_at' => $notice->created_at->toISOString(), 'read_at' => $notice->read_at?->toISOString(),
                'open_url' => route('dashboard.platform.notifications.open', $notice->id, false),
            ]),
        ];
    }
}
