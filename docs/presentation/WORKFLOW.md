# Le fonctionnement d’USK, dans l’ordre

Ce document explique dans quel ordre remplir l’application, à quoi sert chaque notion et qui fait quoi.
Les numéros sont les mêmes que dans le **guide de démarrage** de l’accueil administrateur et dans les onglets de la structure.

## Les mots, en une phrase

| Mot | Ce que c’est | Exemple |
|---|---|---|
| **Établissement** | L’université elle-même. | Université Simon Kimbangu |
| **Faculté** | Un grand domaine d’études. | Faculté de Droit |
| **Département** | Une spécialité de la faculté, choisie par l’étudiant en L3. | Droit public, Droit privé |
| **Cycle** | Le type de diplôme. Il fixe le nombre de semestres par année (2). | Licence, Master |
| **Programme** | Un diplôme d’une faculté : un cycle + ses niveaux. | Licence en Droit ; Master en Droit |
| **Niveau** | Une année d’un programme. | L1 Droit, L2 Droit, L3 Droit ; M1 Droit, M2 Droit |
| **Année académique** | La période de travail, avec ses deux semestres. | 2026-2027 : S1 octobre → mars, S2 avril → septembre |
| **Maquette** (« cours de chaque niveau ») | La liste des cours d’un niveau pour une année : intitulé, crédits, heures, semestre. **Sans maquette publiée, les étudiants du niveau n’ont aucun cours.** | L1 Droit 2026-2027 : Introduction au droit (S1, 5 crédits)… |
| **Catalogue des cours** | Tous les cours qui existent dans l’université, réutilisés d’une maquette à l’autre. | « Introduction au droit » |
| **Cours de l’année** | Un cours de la maquette, confié à un enseignant pour l’année, avec ses séances. | Introduction au droit 2026-2027 — Cécile Kalonji |
| **Groupe (classe)** | Une division d’un niveau très nombreux (horaires, salles). Un seul groupe par niveau suffit le plus souvent. | Groupe A |

Durée des études : **Licence 3 ans (L1–L3), puis Master 2 ans (M1–M2)**. Ce sont deux programmes distincts : après la L3 réussie, l’étudiant passe en M1 du Master de sa faculté.
L’ancienne « durée de la faculté » (4 ans) n’est plus utilisée : la fiche de la faculté affiche maintenant la durée lue dans ses programmes.

## Une seule fois : mettre en place l’université (administrateur)

1. **Établissement** — nom, sigle ; année du choix du département (par défaut L3).
2. **Facultés et départements** — ex. Droit → Droit public, Droit privé.
3. **Programmes et niveaux** — Licence en Droit (L1, L2, L3), Master en Droit (M1, M2). Les codes se créent seuls.
4. **Comptes du personnel** — doyen, vice-doyen, secrétaire académique, chargé des admissions, appariteur, agent financier, enseignants. Chacun reçoit un e-mail pour choisir son mot de passe.

## Chaque année : préparer l’année

5. **Année académique et semestres** — créer l’année, puis saisir les dates du 1er et du 2e semestre (Année › Semestres et périodes). C’est ici qu’on « met les semestres ».
6. **Cours de chaque niveau (maquettes)** — les brouillons sont préparés automatiquement à la création de l’année (à partir des cours de chaque niveau). Il reste à vérifier les cours (crédits, semestre) et publier. Un cours qui manque se crée directement dans la maquette (« Nouveau cours »).
7. **Frais** — barème de chaque niveau et première tranche à payer pour être inscrit.
8. **Campagne d’admission** — ouvrir les candidatures des niveaux qui recrutent (L1, M1), avec dates de début et de fin.
9. **Cours de l’année : enseignants et horaires** — confier chaque cours à un enseignant, puis planifier les séances (salles, horaires).

## Pendant l’année : qui fait quoi

| Étape | Qui | Où | Résultat |
|---|---|---|---|
| A. Candidature | Candidat | Espace candidat | Dossier « Soumis », e-mail de réception |
| B. Examen du dossier | Chargé des admissions | Admissions › Toutes les candidatures | Admis ou refusé (motif), e-mail au candidat |
| C. Paiement | Étudiant, agent financier | Finances (étudiant) ; Frais et paiements › Justificatifs | Justificatif validé ou rejeté (motif, e-mail si rejet) ; inscription confirmée à la 1re tranche (e-mail) |
| D. Cours | Enseignant, étudiants | Espace enseignant ; espace étudiant | Présences, supports, annonces |
| E. Évaluations et notes | Enseignant | Espace enseignant › Évaluations, Notes | Notes corrigées puis envoyées au jury |
| F. Jury | **Vice-doyen** prépare le jury ; **le doyen** préside, décide pour chaque étudiant et approuve | Résultats › Délibérations | Décision par étudiant : admis, ajourné… |
| G. Publication | **Le doyen** publie | Résultats › Délibérations › Publier | Les étudiants voient leurs résultats (e-mail) ; recours possible pendant le délai |
| H. Passage | **Secrétaire académique** ou vice-doyen propose ; **le doyen** approuve | Résultats › Passage en année supérieure | Passage (L1 → L2…, L3 → M1), redoublement, cours à reprendre |
| I. Documents | Étudiant demande ; appariteur contrôle ; doyen signe | Documents | Attestation ou relevé avec QR code |
| J. Clôture | Administrateur | Étudiants › Clôture de l’année | L’année est figée ; on reprend à l’étape 5 pour l’année suivante |

## Le super administrateur (l’équipe technique)

Espace technique (menu « Technique ») : état de la plateforme (base, tâches, e-mails), **journal technique** filtrable (erreurs, avertissements), **activité récente** (qui a fait quoi), **mise en pause d’un module** pendant une réparation (Admissions, Frais et paiements, Cours et horaires, Évaluations et résultats, Documents, Annonces) avec un motif affiché aux utilisateurs, désignation de l’administrateur, rechargement des droits d’accès. Il ne gère pas l’université au quotidien.

## Simplifications appliquées (décidées le 7 décembre 2026)

1. **Un cours se crée depuis la maquette** : « Nouveau cours » dans « Cours de chaque niveau » le crée pour le niveau et l’ajoute à la période ouverte. Le catalogue reste disponible pour consulter ou modifier les cours existants.
2. **Les fiches des niveaux sont dans « Programmes et niveaux »** : chaque niveau d’un programme a son lien « Fiche et admission » (présentation publique, conditions d’admission) ; l’entrée séparée du menu a été retirée, la page reste accessible.
3. **Les groupes sont masqués quand un niveau n’en a qu’un** : les filtres « Groupe » (inscriptions, horaires, rapports de présence) n’apparaissent que si un niveau est partagé en plusieurs groupes la même année.
4. **Les maquettes sont préparées à la création de l’année** : un brouillon par programme actif, depuis les cours de chaque niveau. L’étape 6 se limite à vérifier et publier.
5. **Le cours de reprise se choisit dans une liste** : « Rattacher une offre de reprise » propose les cours compatibles (même cours, année et maquette de l’étudiant), avec le groupe et l’enseignant. Les contrôles restent les mêmes.

## Réglages et ajustements (7 décembre 2026, suite)

- **Seuil d’activation de l’inscription configurable** : Établissement › « Modifier les informations » › « Seuil d’activation de l’inscription (%) ». Vide = valeur par défaut (30 %). Chaque changement est tracé dans le journal d’audit (ancienne et nouvelle valeur, motif).
- **Règle des crédits (60 / 45 / tout validé)** : Résultats › onglet « Maquettes et règlements » › cliquer sur la maquette › encadré « Règle de passage (crédits) » (visible sans rien déplier, pour le vice-doyen et l’administrateur). Un modèle remplit les décisions et ouvre le formulaire du règlement :
  - « Modèle : L1, L2 (60 / 45) » : Admis (passage, 60 crédits), Admis avec dette (passage conditionnel, 45 crédits minimum, reprise des unités non acquises), Ajourné (redouble les unités non acquises) ;
  - « Modèle : dernière année de Licence (tout validé) » : Admis (passage en M1, 60 crédits), Ajourné.
  Le vice-doyen prépare la règle de chaque maquette, le doyen l’approuve ; le système refuse une décision dont le minimum de crédits n’est pas atteint.
- **Chef de département mis en pause** : le rôle n’est plus proposé à la création d’un compte ni dans les comptes de démonstration ; les comptes qui l’ont déjà le gardent.
- **Doyen** : la page Facultés ne montre que sa propre faculté.
- **Listes longues** : pagination « Précédent / Suivant » sur les règlements et les offres de cours de la page des études.
