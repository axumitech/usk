<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Signale à un utilisateur connecté que ses données ont changé (paiement validé, note publiée…),
 * pour que son écran se recharge sans action de sa part.
 *
 * Le message ne transporte aucune donnée métier : la page relit ses informations par une requête
 * authentifiée ordinaire, avec les mêmes contrôles d'accès qu'un rechargement manuel.
 * Diffusé par la file d'attente, et seulement après validation de la transaction :
 * une panne du serveur temps réel ne peut ni bloquer ni annuler l'opération d'origine.
 */
final class UserDataChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $userId, public readonly string $kind) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'data.changed';
    }

    /** @return array{kind: string} */
    public function broadcastWith(): array
    {
        return ['kind' => $this->kind];
    }
}
