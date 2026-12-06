<?php

namespace App\Support;

use App\Models\Student\AcademicAudit;
use App\Models\User;

/** Demonstration accounts shown on the login page, only on a database filled by the demonstration seeder. */
final class DemoAccounts
{
    /** [group, email, function, scenario: what the account shows]. Same list as the README table. */
    public const LIST = [
        ['Direction', 'plateforme@usk.test', 'Super administrateur', 'Réglages de la plateforme, comptes, journal.'],
        ['Direction', 'admin@usk.test', 'Administrateur', 'Tout l’établissement : structure, année, campagnes.'],
        ['Direction', 'rectorat@usk.test', 'Recteur', 'Indicateurs de l’université, lecture seule.'],
        ['Direction', 'academique@usk.test', 'Secrétaire général académique', 'Programmes, résultats, documents officiels.'],
        ['Faculté de Droit', 'dean.dr@usk.test', 'Doyen', 'Jurys et publication des résultats.'],
        ['Faculté de Droit', 'department-head.dpu@usk.test', 'Chef de département', 'Étudiants de L3 et Master du Droit public.'],
        ['Faculté de Droit', 'admissions-officer.dr@usk.test', 'Chargé des admissions', 'Candidatures à examiner, admettre ou refuser.'],
        ['Faculté de Droit', 'registrar.dr@usk.test', 'Appariteur', 'Dossiers étudiants, cartes, attestations.'],
        ['Faculté de Droit', 'finance-officer.dr@usk.test', 'Agent financier', 'Paiements, dettes, justificatif à valider.'],
        ['Faculté de Droit', 'professeur.dpu@usk.test', 'Enseignant', 'Cours, présences, travaux et notes.'],
        ['Candidats', 'candidat@usk.test', 'Candidat', 'Aucune demande : faire une candidature.'],
        ['Candidats', 'candidat.attente@usk.test', 'Candidat', 'Demande envoyée, en attente d’examen.'],
        ['Candidats', 'candidat.admis@usk.test', 'Candidat admis', 'Admis en L1 Droit, frais à payer.'],
        ['Candidats', 'candidat.refuse@usk.test', 'Candidat', 'Demande refusée, avec le motif.'],
        ['Étudiants', 'etudiant.paye@usk.test', 'Étudiant · délégué', 'L2 Droit (tronc commun), tout payé.'],
        ['Étudiants', 'etudiant.partiel@usk.test', 'Étudiant', 'L2 Droit, paiement partiel.'],
        ['Étudiants', 'etudiant.dette@usk.test', 'Étudiant', 'Redouble la L2, rien payé : dette.'],
        ['Étudiants', 'etudiant.justificatif@usk.test', 'Étudiant', 'L3 Droit privé, justificatif en attente.'],
        ['Étudiants', 'etudiant.rejete@usk.test', 'Étudiant', 'L3 Droit public, justificatif rejeté avec motif.'],
        ['Étudiants', 'etudiant.l3@usk.test', 'Étudiant', 'Passé en L3, a choisi le Droit public.'],
        ['Étudiants', 'etudiant.echec@usk.test', 'Étudiant', 'Ajourné : redouble la L1, recours rejeté.'],
        ['Étudiants', 'etudiant.rattrapage@usk.test', 'Étudiant', 'Convoqué et noté au rattrapage.'],
        ['Étudiants', 'etudiant.reussi@usk.test', 'Étudiant', 'Licence réussie, inscrit en M1 Droit.'],
        ['Étudiants', 'etudiant.m2@usk.test', 'Étudiant · délégué', 'M2 Droit privé, tout payé.'],
    ];

    /** Null outside a demonstration database. The password is shown only when it is the public local one. */
    public static function forLogin(): ?array
    {
        try {
            if (! AcademicAudit::where('action', 'university_demo_installed')->exists()) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }
        $existing = User::whereIn('email', array_column(self::LIST, 1))->pluck('email')->all();
        $accounts = array_values(array_filter(self::LIST, fn (array $row) => in_array($row[1], $existing, true)));

        return [
            'password' => (string) config('academic_demo.password') === '' ? 'password' : null,
            'accounts' => array_map(fn (array $row) => array_combine(['group', 'email', 'role', 'scenario'], $row), $accounts),
        ];
    }
}
