<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/** Active staff entitled to act on a faculty; institution-wide staff have no faculty link. */
final class StaffRecipients
{
    public static function for(string $permission, ?int $faculty): Collection
    {
        if (! Permission::where('name', $permission)->where('guard_name', 'web')->exists()) {
            return collect();
        }

        return User::permission($permission)->whereNull('deactivated_at')
            ->where(fn ($query) => $query->whereDoesntHave('academicFaculties')
                ->orWhereHas('academicFaculties', fn ($faculties) => $faculties->whereKey($faculty ?? -1)))
            ->limit(100)->get()->filter(fn (User $user) => $user->hasRole('admin'))->values();
    }
}
