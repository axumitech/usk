# ORDRE 01 — Finalisation technique et fonctionnelle

Rédigé le 2 décembre 2026. Branche `feature/usk-finalisation-v1`, référence `4bcfa54`. Aucun commit, push ni fusion : les changements sont dans l'arbre de travail.

Le rapport d'audit reste local (`.git/info/exclude`). Ce document ne reprend aucune méthode d'exploitation.

## 1. Statut

**Développement terminé et testé sur SQLite ; verdict : PRÊT POUR ORDRE 02.** Trois réserves :

1. l'exploitation sur un serveur réel n'a pas été démontrée (O-10) ;
2. le correctif PostgreSQL 18 n'a pas été exécuté sur ce moteur (I-04) ;
3. trois décisions institutionnelles restent à prendre (C-03, C-04, C-05).

Sur 32 anomalies : 27 corrigées et testées, 1 corrigée mais non testée, 2 partielles, 2 reportées avec justification.

## 2. Résumé des corrections

| Domaine | Résultat |
|---|---|
| Sécurité | Cache persistant (la 6ᵉ tentative est bloquée entre processus), dépendances à jour, politique de mot de passe, limitation sur l'inscription et la réinitialisation, adresse unique quelle que soit la casse, compte désactivé exclu de sa session, contenus publics réservés aux profils habilités, édition concurrente refusée |
| Comptes et rôles | Écran **Comptes et fonctions**, invitation personnelle par courriel, rattachements obligatoires, sélecteur d'espaces, jury par désignation à la session |
| Orientation | L3 par défaut ; réglage par institution, programme ou niveau, avec historique ; refus de l'année 1 et des départements incompatibles |
| Pédagogie | À la confirmation : groupe unique affecté, cours obligatoires inscrits ; écran **Suivi pédagogique** pour les cas à traiter |
| Admissions et finances | Pièces manquantes nommées, motif de refus communiqué au candidat, agents concernés avertis, tarifs publics lus en base, clôture bloquée tant qu'une situation est ouverte |
| Résultats | Calcul par groupe, report d'épreuve suivi jusqu'à la clôture, relevé de deux semestres archivé avec QR et audit, règlement de jury sans JSON |
| Langue et erreurs | Traductions françaises, pages 403/404/419/429/500/503 avec retour |
| Exploitation | `usk:install`, `usk:backup`, `usk:restore`, `usk:email-collisions`, contrôles de production, battement du planificateur |
| Trouvés par la recette | Erreurs 500 sur faculté et détail de niveau, deux messages erronés, rattachement professeur–faculté impossible, progression annuelle mal autorisée |

## 3. Anomalies

| Réf. | Anomalie | Statut | Preuve ou motif |
|---|---|---|---|
| O-01 | Cache inactif | CORRIGÉ ET TESTÉ | `Ordre01SecurityTest` |
| O-02 | Traductions absentes | CORRIGÉ ET TESTÉ | `ErrorPagesAndLanguageTest`, parcours de 14 rôles sans clé brute |
| O-03 | Dépendances vulnérables | CORRIGÉ ET TESTÉ | `composer audit` et `npm audit` : 0 avis |
| O-04 | Rôles non attribuables | CORRIGÉ ET TESTÉ | `InstitutionalAccountsTest` |
| O-05 | Droits jury et diplomation | CORRIGÉ ET TESTÉ | `InstitutionalAccountsTest`, scénario complet |
| O-06 | Initialisation de production | CORRIGÉ ET TESTÉ | `InstallationAndBackupTest` |
| O-07 | Clôture avec dossiers ouverts | CORRIGÉ ET TESTÉ | `AdmissionsFinanceFollowUpTest` |
| O-08 | Étudiant confirmé sans cours | CORRIGÉ ET TESTÉ | `OrientationAndPedagogyTest` |
| O-09 | Tarifs codés en dur | CORRIGÉ ET TESTÉ | `AdmissionsFinanceFollowUpTest`, `admissions.test.mjs` |
| O-10 | Exploitation non démontrée | **PARTIEL** | Sauvegarde, restauration et contrôles testés en local ; serveur, courriel réel, worker et cron permanents non démontrés |
| I-01 | Casse des adresses | CORRIGÉ ET TESTÉ | `Ordre01SecurityTest` |
| I-02 | Double inscription, mot de passe, limitation | CORRIGÉ ET TESTÉ | `Ordre01SecurityTest` ; 4 inscriptions simultanées : 1 créée, 3 refusées |
| I-03 | Titre d'article en double | CORRIGÉ ET TESTÉ | `Ordre01SecurityTest` |
| I-04 | PostgreSQL ≥ 18, code 23001 | **CORRIGÉ MAIS NON TESTÉ** | Code ajouté ; aucun PostgreSQL 18 lancé pendant cet ordre |
| I-05 | Identifiants mal formés, retour OAuth | CORRIGÉ ET TESTÉ | `Ordre01SecurityTest` |
| I-06 | Écrasement en édition simultanée | CORRIGÉ ET TESTÉ | Articles, site et SEO |
| I-07 | Contenus sans contrôle serveur | CORRIGÉ ET TESTÉ | `Ordre01SecurityTest` |
| I-08 | Pages 403/419/429 | CORRIGÉ ET TESTÉ | `ErrorPagesAndLanguageTest` |
| I-09 | Refus de justificatif sans notification | CORRIGÉ ET TESTÉ | `AdmissionsFinanceFollowUpTest` |
| I-10 | Exception de brouillon avalée | CORRIGÉ ET TESTÉ | `AdmissionsFinanceFollowUpTest` |
| I-11 | Choix de département sans historique | CORRIGÉ ET TESTÉ | `OrientationAndPedagogyTest` |
| I-12 | Relevé de deux semestres non archivé | CORRIGÉ ET TESTÉ | `AcademicTeachingTest`, scénario complet |
| I-13 | Redirection interdite | CORRIGÉ ET TESTÉ | `InstitutionalAccountsTest`, `OrientationAndPedagogyTest` |
| I-14 | Cours archivé visible | CORRIGÉ ET TESTÉ | `AdmissionsFinanceFollowUpTest` |
| I-15 | Règlement en JSON | CORRIGÉ ET TESTÉ | `resultRule.test.mjs`, navigateur |
| I-16 | Accueil du représentant | CORRIGÉ ET TESTÉ | `InstitutionalAccountsTest` |
| I-17 | Onglet institution du doyen | CORRIGÉ ET TESTÉ | `InstitutionalAccountsTest` |
| C-01 | Plusieurs groupes par EC | CORRIGÉ ET TESTÉ | `test_each_group_of_a_course_is_calculated_from_its_own_assessments` |
| C-02 | Report d'épreuve | CORRIGÉ ET TESTÉ | Deux tests de report dans `AssessmentWorkflowTest` et `AcademicTeachingTest` |
| C-03 | Activation à 30 % | REPORTÉ AVEC JUSTIFICATION | Réglable ; attend l'écrit de la comptabilité |
| C-04 | Stages, mémoires, paiement en ligne | REPORTÉ AVEC JUSTIFICATION | Modules absents, hors périmètre à la veille de la présentation ; non présentés comme opérationnels |
| C-05 | Double contrôle inactif par défaut | **PARTIEL** | Mécanisme et notifications testés ; activation = décision de direction |

## 4. Fichiers modifiés

138 fichiers suivis (dont 1 supprimé), 49 nouveaux hors ce document, plus `public/build` régénéré. Liste exacte :

```powershell
git status --short -- . ":(exclude)public/build"
```

- **Serveur** : `app/Modules/*`, `app/Support`, `app/Http`, `app/Console/Commands`, `app/Notifications`, `routes`, `config`.
- **Interface** : `resources/js`, `resources/css`, `resources/views/errors`, `lang/fr`.
- **Supprimé** : `database/seeders/UserSeeder.php`, inutilisé, avec un mot de passe connu.
- **Verrous** : `composer.lock`, `package-lock.json`.

## 5. Migrations

| Fichier | Effet |
|---|---|
| `2026_12_01_130000_secure_user_identity` | Adresses normalisées et unicité insensible à la casse ; les comptes en collision sont conservés et listés par `usk:email-collisions` |
| `2026_12_01_140000_configure_department_orientation` | Année d'orientation de l'institution et des programmes, dérogation par niveau |
| `2026_12_02_090000_attach_professors_to_faculties` | Table `faculty_professor` |

Base vierge : 113 tables, intégrité correcte, 0 clé étrangère orpheline. Copie de la base de démonstration : effectifs identiques avant et après (262 comptes, 212 candidatures, 370 inscriptions annuelles, 360 paiements, 370 obligations, 200 résultats, 8 987 audits). **La base `database/usk-demo.sqlite` elle-même n'a pas été migrée** ; voir §12.

## 6. Tests ajoutés

| Fichier | Contenu |
|---|---|
| `Ordre01FullJourneyTest` | 20 étapes sur deux années, par HTTP, acteurs créés par l'application, refus inclus |
| `Ordre01SecurityTest` | Sécurité, identité, concurrence |
| `InstitutionalAccountsTest` | Rôles, rattachements, accueil, jury |
| `OrientationAndPedagogyTest` | Orientation et inscriptions pédagogiques |
| `AdmissionsFinanceFollowUpTest` | Notifications, pièces, clôture, tarifs, brouillon |
| `ErrorPagesAndLanguageTest` | Langue et pages d'erreur |
| `InstallationAndBackupTest` | Installation, démonstration, sauvegarde |
| `AssessmentWorkflowTest`, `AcademicTeachingTest` | Groupes, reports, relevé (complétés) |
| `resultRule.test.mjs` | Éditeur de règlement |

Tests existants adaptés, aucun désactivé. `admissions.test.mjs` contrôlait des tarifs écrits dans le code ; il contrôle désormais les tarifs fournis par le serveur. Les mots de passe de test respectent la nouvelle politique. Total frontend : 192 de référence − 14 anciens tests de tarifs figés + 4 tests de tarifs fournis par le serveur + 4 tests de l’éditeur de règlement = 186.

## 7. Résultats exacts

| Contrôle | Résultat |
|---|---|
| PHPUnit (SQLite) | 714 tests, 165 623 assertions, 0 échec (deux passes complètes ; une passe antérieure, lancée pendant un build qui réécrivait le manifeste, avait eu 1 échec non reproduit) |
| Scénario complet | réussi, 418 assertions |
| Tests frontend | 186 réussis, 0 échec |
| TypeScript | 0 erreur |
| ESLint | 0 erreur, 0 avertissement |
| Build Vite | réussi |
| `composer audit` / `npm audit` | 0 / 0 avis |
| Concurrence SQLite | 4 processus × 100 écritures : 400, 0 erreur |
| Parcours automatique de 14 rôles | 3 041 requêtes, 0 erreur 500, 0 clé brute, aucune page > 1,5 s |
| Affichage mobile 390 px | 57 pages d'administration : 0 débordement horizontal |
| Accessibilité automatique | Aucun bouton sans nom ; un champ sans nom trouvé et corrigé |

Navigateur : connexion, espaces étudiant, professeur, vice-doyen et administration ; thèmes clair et sombre. Les écritures ont été validées par les tests HTTP, pas toutes rejouées à la souris.

Console : message « unknown error fetching script » dans le navigateur intégré. Le script `/app/sw.js` répond 200 ; l'enregistrement du mode hors ligne reste à vérifier dans Chrome ou Edge.

## 8. Décisions techniques

- SQLite : WAL, attente de verrou de 8 s, transactions `IMMEDIATE`, car SQLite ignore `FOR UPDATE`.
- Orientation : priorité niveau, programme, institution.
- Groupe automatique seulement s'il n'en existe qu'un d'ouvert.
- Droits de jury accordés par la désignation à une session, sans rôle artificiel.
- Annuler une séance portant une épreuve publiée est refusé ; il faut la reporter.
- Un brouillon ou un admis non inscrit informe la clôture sans la bloquer.
- Restauration uniquement dans un dossier neuf.
- Pas de reformatage global : l'écart Pint existait avant.

## 9. Règles configurables

| Règle | Réglage |
|---|---|
| Année d'orientation | Structure académique (institution, programme, niveau) |
| Automatisation pédagogique | `STUDENT_AUTOMATIC_PEDAGOGICAL_SYNC` (oui) |
| Seuil d'activation | `STUDENT_ENROLLMENT_ACTIVATION_PERCENTAGE` (30) |
| Double contrôle des paiements | `config/finance.php`, `dual_control` (non) |
| Tarifs, campagnes, pièces, règlement de jury | Écrans d'administration |
| Démonstration autorisée en production | `USK_DEMO_DATA` (non), `DEMO_ACCOUNTS_PASSWORD` |

## 10. Risques résiduels et limites

- O-10 : sans worker ni cron, les courriels et tâches planifiées ne partent pas. `app:preflight` le signale.
- PostgreSQL et MySQL n'ont pas été rejoués pendant cet ordre.
- Un enseignement de maquette versionnée prend le département du programme : une spécialisation dans un programme commun demande des groupes, des programmes séparés ou des enseignements hors maquette.
- Avec `php artisan serve`, `LARAVEL_STORAGE_PATH` doit être écrit dans `.env` : passé seulement comme variable du processus, il est ignoré et les fichiers paraissent absents.
- La page 404 d'une adresse inconnue propose « Se connecter » même à une personne connectée ; le lien ramène à son espace.
- La connexion OAuth réelle n'a pas été testée, faute d'identifiants de fournisseur.

## 11. Fonctionnalités à terminer

Stages, mémoires, paiement en ligne ; newsletter sans formulaire ; `/api/site` sans écran consommateur ; mise en service réelle (serveur, courriel, worker, planificateur, copie externe des sauvegardes).

## 12. Démarrer sur SQLite

La base de démonstration actuelle a **4 migrations en attente** : les trois du §5 et `2026_12_01_120000_add_student_department_choice_to_levels`, déjà présente dans `4bcfa54`. Les appliquer conserve les données ; sauvegardez d'abord.

```powershell
php artisan usk:backup
```

```powershell
php artisan migrate
```

```powershell
php artisan serve
```

Puis ouvrir <http://127.0.0.1:8000>. Nouvelle installation : [README](../../README.md).

## 13. Procédure de recette

Comptes fictifs `…@usk.test` de la démonstration.

1. Candidat : créer un compte, déposer un dossier incomplet (pièces nommées), le compléter, le soumettre.
2. Admissions : examiner, refuser une pièce, puis admettre.
3. Étudiant : transmettre un justificatif. Finances : le refuser (motif reçu), puis l'accepter.
4. Scolarité : confirmer l'inscription ; groupe et cours apparaissent.
5. Orientation : refusée avant L3, proposée en L3, modifiable par niveau ou programme.
6. Professeur : publier une évaluation, corriger, transmettre.
7. Jury : désigner, délibérer avec quorum, publier.
8. Étudiant : consulter le relevé et vérifier son QR.
9. Scolarité : progression, réinscription, diplomation.
10. Clôture : refusée tant qu'un dossier est ouvert, puis acceptée.

Version automatique :

```powershell
php artisan test tests/Feature/Ordre01FullJourneyTest.php
```

## 14. Inventaire UX/UI pour l'ORDRE 02

### Composants communs

| Composant | Problème | Priorité |
|---|---|---|
| Menu réduit | « Communication » coupé sur deux lignes ; déconnexion sous la ligne de flottaison à faible hauteur | Moyenne |
| En-têtes de page | Trois styles : bandeau vert, bandeau illustré, titre simple | Haute |
| Textes secondaires | Très petits (tableaux de finances, bandeaux) ; contraste à mesurer en thème sombre | Haute |
| Onglets | Absence d'espace avec le panneau suivant ; compteurs peu lisibles | Moyenne |
| Listes déroulantes | Styles différents selon les écrans ; libellé collé au champ | Moyenne |
| Liens d'action | Parfois identiques au texte | Haute |
| Pages d'erreur | Sobres, sans logo ; bouton inadapté à une personne connectée sur la 404 | Moyenne |
| Grands bundles | Avertissement de taille au build | Basse |

### Espaces

| Espace | Problème | Priorité |
|---|---|---|
| Administration, clôture | Page presque sans mise en forme : liens « Traiter » invisibles, situations non séparées | Haute |
| Administration, suivi pédagogique | Filtre d'année mal aligné dans le bandeau | Moyenne |
| Administration, comptes | Bouton « Filtrer » seul sur sa ligne ; l'état « Compte ouvert » se mêle aux fonctions | Basse |
| Administration, résultats | Écran long ; règlement, sessions et publication à séparer en étapes | Haute |
| Finances, justificatifs | « Étape » et « Ouvrir le compte » serrés ; aperçu du justificatif absent de la liste | Moyenne |
| Enseignants | Cartes hautes, peu denses pour plus de dix personnes | Moyenne |
| Structure académique | Tableaux larges à faire défiler sur mobile | Moyenne |
| Professeur | Saisie des notes à optimiser sur téléphone | Moyenne |
| Étudiant | Hiérarchie à revoir : échéance, cours du jour, résultat | Moyenne |
| Candidat | Progression du dossier et pièces manquantes à rendre plus visibles | Haute |
| Site public | Harmoniser avec les espaces connectés ; formulaire de contact à décider | Moyenne |

Les lignes Professeur, Étudiant, Candidat, Structure et Site public sont des appréciations de conception, pas des défauts mesurés.
