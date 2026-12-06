<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Who is signed in, in words a member of staff understands: name, function and where they work. */
final class AccountIdentity
{
    /** Strongest function first: it is the one shown in the header. */
    public const LABELS = [
        'super-admin' => 'Super administrateur',
        'admin' => 'Administrateur',
        'rector' => 'Recteur',
        'academic-secretary' => 'Secrétaire général académique',
        'dean' => 'Doyen',
        'vice-dean' => 'Vice-doyen',
        'department-head' => 'Chef de département',
        'registrar' => 'Appariteur',
        'admissions-officer' => 'Chargé des admissions',
        'finance-officer' => 'Agent financier',
        'professor' => 'Enseignant',
        'student' => 'Étudiant',
        'promotion-representative' => 'Représentant de promotion',
        'candidate' => 'Candidat',
        'user' => 'Candidat',
    ];

    public static function for(User $user): array
    {
        $roles = $user->getRoleNames()->all();
        $labels = collect(self::LABELS)->filter(fn ($label, $role) => in_array($role, $roles, true));
        if ($user->studentProfile()->exists()) {
            $labels = collect(['student' => 'Étudiant'])->merge($labels->except(['user', 'candidate', 'student']));
        }
        $faculties = $user->academicFaculties()->pluck('name')->map(fn ($name) => 'Faculté de '.$name)->all();
        $department = DB::table('department_staff')->join('academic_departments', 'academic_departments.id', '=', 'department_staff.department_id')
            ->where('department_staff.user_id', $user->id)->value('academic_departments.name');

        return [
            'role' => $labels->first() ?? 'Utilisateur',
            'roles' => $labels->values()->unique()->all(),
            'affiliation' => $department ? 'Département de '.$department : ($faculties ? implode(', ', $faculties) : null),
            'initials' => mb_strtoupper(mb_substr((string) $user->first_name, 0, 1).mb_substr((string) $user->last_name, 0, 1)) ?: 'U',
        ];
    }
}
