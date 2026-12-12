<?php

namespace App\Modules\Platform\Application\Support;

use App\Models\Platform\SupportAccessGrant;
use App\Models\User;

/** Données du bandeau d'accès d'assistance, pour le demandeur et pour les administrateurs de l'université. */
final class SupportAccessBanner
{
    /** @return array<string, mixed>|null */
    public static function for(User $user): ?array
    {
        if (! SupportAccess::enabled()) {
            return null;
        }
        $support = app(SupportAccess::class);
        if ($user->hasRole('super-admin')) {
            $grant = $support->active($user);

            return $grant ? [
                'role' => 'requester', 'id' => $grant->id, 'scope' => $grant->scope,
                'expires_at' => $grant->expires_at?->toIso8601String(),
                'home' => route('dashboard.index', ['espace' => 'administration'], false),
                'end' => route('dashboard.platform.support.end', $grant, false),
            ] : null;
        }
        if (! $user->hasRole('admin') || ! $user->can('manage users') || $user->academicFaculties()->exists()) {
            return null;
        }
        $open = SupportAccessGrant::query()->whereNull('revoked_at')->whereNull('refused_at')->latest('id')->limit(20)->get()
            ->map(fn (SupportAccessGrant $grant) => ['grant' => $grant, 'status' => $support->status($grant)])
            ->filter(fn (array $row) => in_array($row['status'], [SupportAccess::PENDING, SupportAccess::ACTIVE], true));
        if ($open->isEmpty()) {
            return null;
        }
        $active = $open->firstWhere('status', SupportAccess::ACTIVE);

        return [
            'role' => 'institution',
            'pending' => $open->where('status', SupportAccess::PENDING)->count(),
            'expires_at' => $active ? $active['grant']->expires_at?->toIso8601String() : null,
            'requester' => $active ? $active['grant']->requester?->full_name : null,
            'manage' => route('dashboard.admin.support-access.index', [], false),
        ];
    }
}
