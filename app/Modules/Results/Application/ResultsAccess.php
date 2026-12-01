<?php

namespace App\Modules\Results\Application;

use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\Student\AcademicDeliberation;
use App\Models\User;
use App\Modules\Teaching\Application\Services\TeachingScope;
use App\Support\UniversityRoles;
use Illuminate\Support\Collection;

final class ResultsAccess
{
    public const MANAGE = 'manage academic results';

    public const JURY = 'deliberate academic results';

    public const PUBLISH = 'publish official results';

    public function faculty(CurriculumVersion $version): int
    {
        return (int) ($version->program_snapshot['faculty_id'] ?? $version->program->faculty_id);
    }

    public function staff(User $user, ?int $faculty = null, ?string $permission = null): void
    {
        abort_unless($user->hasRole('admin') && ($permission ? $user->can($permission) : $user->canAny([self::MANAGE, self::JURY, self::PUBLISH]))
            && ($faculty === null || TeachingScope::allows($user, $faculty)), 403);
    }

    public function seated(User $user, AcademicDeliberation $run): bool
    {
        return in_array($user->id, $run->jury['ids'] ?? [], true);
    }

    public static function sits(User $user): bool
    {
        return ! $user->hasRole('super-admin') && $user->deactivated_at === null
            && AcademicDeliberation::whereJsonContains('jury->ids', $user->id)->exists();
    }

    /** Enseignants et responsables habilités de la faculté, jamais un compte étudiant. */
    public static function eligible(User $user, int $faculty): bool
    {
        return $user->deactivated_at === null && $user->hasVerifiedEmail() && ! $user->hasRole('student')
            && ($user->hasRole('professor') || ($user->hasRole('admin') && TeachingScope::allows($user, $faculty)
                && $user->canAny([self::MANAGE, self::JURY, self::PUBLISH])));
    }

    public static function eligibleMembers(int $faculty): Collection
    {
        return User::with('roles')->whereNull('deactivated_at')->whereNotNull('email_verified_at')
            ->whereHas('roles', fn ($roles) => $roles->whereIn('name', ['professor', 'admin', 'academic-secretary', ...UniversityRoles::FACULTY_STAFF]))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()->filter(fn ($user) => self::eligible($user, $faculty))->values();
    }

    /** La désignation dans une session ouvre cette seule session : aucun rôle ne donne le droit de délibérer partout. */
    public function jury(User $user, AcademicDeliberation $run, bool $chair = false): void
    {
        abort_unless($this->seated($user, $run) && self::eligible($user, (int) $run->context['faculty_id']), 403);
        abort_unless($chair ? $run->jury['chair'] === $user->id : in_array($user->id, $run->attendance ?? [], true), 403);
    }
}
