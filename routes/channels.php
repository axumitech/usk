<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Chaque utilisateur n'écoute que son propre canal.
Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->id === $id);
