<?php

namespace App\Support;

use App\Models\User;

/** Chaque fonction ouvre son propre guide : il ne montre que ce qu'elle peut faire. */
final class RoleGuide
{
    /** Rôle => fichier dans public/guides/roles, du plus large au plus restreint. */
    public const FILES = [
        'super-admin' => ['super-administrateur', 'Super administrateur'],
        'admin' => ['administrateur', 'Administrateur'],
        'rector' => ['recteur', 'Recteur'],
        'academic-secretary' => ['secretaire-academique', 'Secrétaire général académique'],
        'dean' => ['doyen', 'Doyen'],
        'vice-dean' => ['doyen', 'Doyen'],
        'department-head' => ['chef-de-departement', 'Chef de département'],
        'admissions-officer' => ['charge-des-admissions', 'Chargé des admissions'],
        'registrar' => ['appariteur', 'Appariteur'],
        'finance-officer' => ['agent-financier', 'Agent financier'],
        'professor' => ['enseignant', 'Enseignant'],
        'student' => ['etudiant', 'Étudiant'],
        'promotion-representative' => ['etudiant', 'Étudiant'],
        'candidate' => ['candidat', 'Candidat'],
        'user' => ['candidat', 'Candidat'],
    ];

    /** @return array{0: string, 1: string} [chemin du fichier, nom affiché] */
    public static function for(User $user): array
    {
        $roles = $user->getRoleNames();
        foreach (self::FILES as $role => [$file, $label]) {
            if ($roles->contains($role) && is_file(public_path("guides/roles/{$file}.pdf"))) {
                return [public_path("guides/roles/{$file}.pdf"), $label];
            }
        }

        return [public_path("guides/roles/candidat.pdf"), 'Candidat'];
    }
}
