<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Results\Application\ResultsAccess;

/** Espaces ouverts à une personne cumulant plusieurs fonctions, dans l'ordre d'entrée. */
final class Workspaces
{
    /** @return list<array{key: string, label: string, href: string}> */
    public static function for(User $user): array
    {
        if ($user->hasRole('super-admin')) {
            return [['key' => 'platform', 'label' => 'Plateforme', 'href' => route('dashboard.platform.index', [], false)]];
        }
        $spaces = [];
        if ($user->hasAnyRole(['rector', 'department-head'])) {
            $spaces[] = ['key' => 'direction', 'label' => $user->hasRole('rector') ? 'Rectorat' : 'Direction de département', 'href' => route('dashboard.delegation', [], false)];
        }
        if ($user->hasRole('admin')) {
            $areas = $user->delegatedAreas();
            $spaces[] = ['key' => 'administration', 'label' => 'Administration', 'href' => $areas
                ? route('dashboard.admin.'.$areas[0].'.index', [], false) : route('dashboard.index', ['espace' => 'administration'], false)];
        }
        if ($user->hasRole('student') && $user->studentProfile()->exists()) {
            $spaces[] = ['key' => 'student', 'label' => 'Étudiant', 'href' => route('dashboard.student.index', [], false)];
        }
        if ($user->hasRole('professor')) {
            $spaces[] = ['key' => 'teaching', 'label' => 'Enseignant', 'href' => route('dashboard.teaching.index', [], false)];
        }
        if (! $user->hasRole('admin') && ResultsAccess::sits($user)) {
            $spaces[] = ['key' => 'jury', 'label' => 'Jurys', 'href' => route('dashboard.admin.results.index', [], false)];
        }
        if ($user->hasRole('promotion-representative') && $user->hasRole('student')) {
            $spaces[] = ['key' => 'representation', 'label' => 'Représentation de promotion', 'href' => route('dashboard.delegation', ['vue' => 'promotion'], false)];
        }
        if ($spaces === [] && $user->hasAnyRole(['user', 'candidate'])) {
            $spaces[] = ['key' => 'enrollments', 'label' => 'Inscriptions', 'href' => route('dashboard.enrollments.index', [], false)];
        }

        return $spaces;
    }
}
