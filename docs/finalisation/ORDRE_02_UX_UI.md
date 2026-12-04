# ORDRE 02 — Finalisation UX/UI, simplification et design system

Rédigé le 2 décembre 2026. Branche `feature/usk-finalisation-v1`, base `bf7859f`. Aucun push ni fusion. L'ORDRE 03 n'est pas commencé.

## 1. Statut

**Verdict du 2 décembre : PARTIEL — utilisable pour la présentation, avec des réserves nommées en §9.**

> Mise à jour du 4 décembre : les réserves du §9 sont traitées dans le §10 « Complément de clôture de l'ORDRE 02 », qui donne le verdict final.

Ce qui est livré et vérifié :

- un design system partagé ;
- la refonte des pages prioritaires ;
- la navigation simplifiée ;
- les corrections trouvées par la recette navigateur ;
- toutes les suites de tests au vert.

Ce qui ne l'est pas entièrement :

- trois écritures de la recette n'ont pas pu être rejouées à la souris faute de données de démonstration (saisie de note, choix de département, publication de résultats) ;
- certaines pages secondaires n'ont reçu que l'harmonisation globale, sans refonte.

## 2. Design system

Il n'y a pas de nouvelle bibliothèque : React, Tailwind, Radix et Headless UI étaient déjà dans le projet. Le design system tient en deux parties.

| Élément | Emplacement | Contenu |
|---|---|---|
| Jetons | `resources/css/dashboard/system.css` | Couleurs clair/sombre (le sombre est relié aux variables `--usk-night-*` existantes), rayons, hauteur de contrôle 44 px, focus, durées |
| Contrôles natifs | idem | `select` harmonisés (chevron, 44 px, focus, invalide, désactivé) dans tous les espaces et dialogues ; champs en 16 px sur téléphone (pas de zoom iOS) |
| Primitives CSS | idem, préfixe `ds-` | boutons (primaire, secondaire, discret, danger, chargement), lien, en-tête de page, carte, barre d'outils, champ, badge, alerte, état vide, onglets, étapes, statistiques, liste, tableau |
| Composants React | `resources/js/components/design/` | `Button`/`ButtonLink` (état `loading` avec `aria-busy`), `PageHeader`, `StatusBadge` (statut → libellé, ton et icône centralisés), `EmptyState`, `Alert`, `Field` (câblage ARIA), `Combobox` (recherche insensible aux accents) |

Corrections transversales :

- **Taille minimale de texte.** 561 tailles relevées : rien sous 11 px, la plupart des petits textes à 12–13 px, y compris les `clamp()` minimums. Le site public est exclu.
- **Modales en thème sombre.** Les jetons sombres atteignent désormais les dialogues rendus hors de l'application. Avant, un `select` restait blanc dans une modale sombre.
- **Boutons secondaires.** `.admin-secondary` reçoit un style de base. Avant, « Filtrer les copies » s'affichait comme du texte nu.
- **Confirmations.** Couleurs USK et libellés « Confirmer » / « Supprimer ».

## 3. Navigation

- **Rail d'administration.** Fond uni, sans dégradés ni animations. Les libellés sont lisibles : « Année », « Résultats », « Annonces » au lieu de libellés tronqués. Les titres de groupes sont inchangés.
- **Sortir.** « Sortir » est fixé en bas du rail, hors de la zone défilante, et toujours accessible. Son nom accessible est « Sortir : déconnexion ».
- **Sous-menus.** Lignes de 48 px, page courante signalée par `aria-current`.
- **Sélecteur d'espaces.** Contrôle segmenté ; l'espace actif est marqué.
- **Barre supérieure sur téléphone.** Une ligne par libellé, sans rognage. « Voir le site » passe en icône, avec un nom accessible.
- **En-tête de page.** Le surtitre « GESTION UNIVERSITAIRE » répété partout est retiré.

## 4. Pages refondues

| Page | Changement |
|---|---|
| Clôture annuelle | Conditions obligatoires (bouton « Traiter » par condition), avertissements séparés, résumé fixe, justification et confirmation explicite ; règles serveur inchangées |
| Résultats et jurys | Onglets Délibérations / Maquettes et règlements / Recours (synchronisés à l'URL), étapes Préparation → Délibération → Approbation → Publication |
| Suivi pédagogique | En-tête aligné, onglets avec compteurs, tableau, action groupée avec état de chargement |
| Comptes et fonctions | Lignes lisibles : identité, fonctions en pastilles, rattachements, état séparé |
| Enseignants | Tableau compact (photo, spécialité, affectations, statut, « Affecter un cours ») à la place des grandes cartes |
| Justificatifs de paiement | En-tête sobre avec compteur, filtre aligné, étape en badge, action « Examiner » dédiée |
| Accueil étudiant | Bloc « priorités » : inscription, solde à payer, prochaine action ; horaire avant les événements ; confettis retirés |
| Candidatures | Progression en 4 étapes par dossier, pièces manquantes nommées, filtres masqués quand il n'y a qu'un dossier |
| Correction (enseignant) | Contrôle immédiat de la note (format, maximum), « Modifications non enregistrées », « Correction enregistrée » ; protection de concurrence conservée |
| Pages d'erreur | Style commun clair/sombre, logo ; une adresse `/app` inconnue renvoie vers l'espace au lieu de « Se connecter » |

## 5. Défauts trouvés par la recette navigateur et corrigés

| Défaut | Correction |
|---|---|
| Cours étudiant : « Invalid Date — Invalid Date » dans la période | `dateLabel` accepte les dates ISO complètes ; la période affiche jour, mois et année |
| Fiche d'évaluation enseignant : le bouton « Créer une évaluation » était recouvert par les outils (thème, notifications) | Espace réservé à droite sur grand écran |
| « Filtrer les copies » sans style | Style de base `.admin-secondary` |
| `select` blanc dans les modales en sombre | Jetons sombres appliqués à la racine des dialogues |
| Barre supérieure rognée sur téléphone | Libellés sur une ligne avec points de suspension |

## 6. Recette navigateur (Edge sans interface, base copiée)

**Parcours des 14 rôles.** Pour chaque rôle : connexion, puis jusqu'à 25 pages atteintes par les liens de l'espace, à 1440 px. Résultat :

- aucune erreur JavaScript ;
- aucun débordement horizontal ;
- aucun texte sous 11 px après correction.

Les seules réponses en erreur venaient de l'outil de recette lui-même. Le serveur PHP intégré ignorait `LARAVEL_STORAGE_PATH` pour les aperçus de pièces. Il a été relancé avec `variables_order=EGPCS`, et l'aperçu répond 200.

**Écritures rejouées à la souris :**

| Rôle | Action | Preuve |
|---|---|---|
| Agent financier | Valider un justificatif | « justificatif accepté », file 4 → 3 |
| Agent financier | Refuser un justificatif avec motif | message de refus, file 3 → 2 |
| Chargé des admissions | Commencer l'analyse d'un dossier | Soumise → En analyse |
| Administrateur | Attribuer une fonction (Appariteur) avec motif | « Fonctions et rattachements enregistrés », case cochée après rechargement |
| Administrateur | Affecter un cours à un enseignant | « Affectation enregistrée » |
| Candidat | Commencer une candidature et l'enregistrer en brouillon | brouillon créé, redirection vers l'édition |
| Enseignant | Créer une évaluation (brouillon) | « Brouillon de l'évaluation enregistré » |
| Enseignant | Publier l'évaluation avec motif | statut « Publié » |
| Enseignant | Envoyer une annonce | « Annonce publiée. 2 étudiants ont reçu une notification » |

**Non rejoués à la souris**, mais couverts par les tests HTTP :

- **Saisie de note.** Les évaluations de l'enseignant de démonstration n'ont aucune copie.
- **Choix de département.** Tous les étudiants de démonstration ont déjà un département.
- **Publication de résultats et relevé.** La démonstration n'a aucune délibération.

**Largeurs et thèmes.** Contrôle à 360, 390, 430, 768, 1024 et 1440 px, en clair et en sombre, sur 15 pages : administration, finances, étudiant, enseignant, candidat et site public. Aucun débordement, aucune erreur JavaScript.

## 7. Réserves de l'ORDRE 01

| Réserve | Résultat |
|---|---|
| 192 → 186 tests frontend | Vérifié dans Git. L'ancien `admissions.test.mjs` comptait 14 tests (10 générés par la boucle des tarifs figés + 4) ; le nouveau en compte 4 ; `resultRule.test.mjs` en ajoute 4. 192 − 14 + 4 + 4 = 186. Avec les 2 tests de `scoreInput.test.mjs` : **188** |
| 4 migrations en attente | Exécutées sur une copie : effectifs identiques à l'original (262 utilisateurs, 212 inscriptions, 360 paiements, 8 987 audits), intégrité OK, 0 erreur de clé étrangère |
| Base de démonstration | `database/usk-demo.sqlite` intacte : sha1 `ed23c6b6271b28729385b989310c708f602bea4b` avant et après ; toutes les écritures de recette sont allées dans la copie |
| Tests sans build concurrent | Suites lancées après le dernier build, sans build en parallèle |
| Service worker | Edge : `/app/sw.js` 200, enregistré, actif, contrôle la page après rechargement, cache hors ligne créé. Hors ligne, la coquille de l'application est servie (« Ouverture de votre espace… ») ; les données ne sont évidemment pas disponibles |

## 8. Tests

| Suite | Résultat |
|---|---|
| PHPUnit (SQLite en mémoire) | **715 tests, 165 629 assertions, 0 échec**, 0 erreur, code de sortie 0, 8 min 40 s (714 de l'ORDRE 01 + 1 ajouté). Lancé avec `php -d memory_limit=1G vendor/bin/phpunit` : avec la limite par défaut de 128 Mo de ce poste, la suite complète s'arrête sur un manque de mémoire, et `php artisan test` ne transmet pas l'option `-d` au processus PHPUnit |
| Frontend (`npm run test:frontend`) | 188 réussis, 0 échec |
| `npm run types` | 0 erreur |
| `npm run lint:check` | 0 erreur, 0 avertissement |
| `npm run build` | réussi (avertissement de taille de bloc, préexistant) |
| `composer audit` / `npm audit` | 0 avis / 0 vulnérabilité |

Tests modifiés :

- **`student-overview.test.mjs`.** La simulation du module `./types` fournit maintenant `labels`, que l'accueil utilise légitimement pour le statut d'inscription. Aucune assertion n'a changé.
- **`ErrorPagesAndLanguageTest`.** Un test a été ajouté pour le cas de l'adresse `/app` inconnue.
- Aucun test n'a été supprimé ni affaibli.

Prettier : 95 fichiers étaient déjà non conformes avant cet ordre. Les fichiers qui étaient conformes et que j'ai modifiés le restent ; les autres n'ont pas été reformatés en masse.

## 9. Réserves et suites

1. **Recette non rejouée à la souris** (note, choix de département, publication, relevé) : il faut des données de démonstration adaptées. Les tests HTTP couvrent ces écritures.
2. **« 0 participant »** sur une évaluation publiée en cours (M1 Administration publique) : la liste semble ne compter que les copies déposées. Ce comportement n'a pas été changé ; à confirmer avec l'équipe pédagogique.
3. **Pages secondaires.** Structure académique (tableaux larges), tableaux de bord doyen, appariteur et autres fonctions, et finances hors justificatifs : seulement l'harmonisation globale (textes, contrôles, boutons, thème), sans refonte de mise en page.
4. **`Combobox`.** Le composant est prêt mais n'est pas encore branché sur les longues listes.
5. **Site public.** Contrôlé (débordement, thème, largeurs) mais pas refondu. Les stages, mémoires et le paiement en ligne ne sont pas présentés comme opérationnels.
6. **Mémoire PHP pour la suite complète.** Une pointe de 180 Mo a été mesurée. Il faut fixer `memory_limit` à au moins 256 Mo dans le `php.ini` du poste d'intégration, ou lancer PHPUnit directement avec `-d memory_limit=1G`.
7. **Accessibilité.** L'objectif WCAG 2.2 AA est visé (focus visible, cibles de 44 px, noms accessibles, texte ≥ 11 px, mouvement réduit) mais n'a pas été audité avec un outil automatisé ni un lecteur d'écran.

## 10. Complément de clôture de l'ORDRE 02

Rédigé le 4 décembre 2026, sur la même branche, à partir de `b06bcb0`. Aucun push, aucune fusion, l'ORDRE 03 n'est pas commencé. Cette section lève les réserves du §9 ; les sections 1 à 9 restent l'historique de la première livraison.

### 10.1 Réserves du §9 et résultat

| Réserve | Résultat |
|---|---|
| 1. Écritures non rejouées (note, département, résultats) | Rejouées dans le navigateur sur une copie SQLite (§10.4) |
| 2. « 0 participant » | Libellés explicites et testés (§10.3, lot F) |
| 3. Pages secondaires | Structure académique, tableaux de bord par fonction, finances et pages de délégation reprises (lots A, C, D, E) |
| 4. `Combobox` non branché | Branché sur 6 écrans, 11 champs (lot B) |
| 5. Site public | Harmonisé sans nouveau contenu (lot G) |
| 6. Mémoire PHP | Inchangé : à régler sur le poste d'intégration (`-d memory_limit=1G`) |
| 7. Accessibilité non auditée | Audit automatisé axe-core réalisé (lot H) ; pas d'audit au lecteur d'écran |

### 10.2 Lots

**A — Structure académique.** Navigation propre à la structure (`StructureNav.tsx`, page courante signalée par `aria-current`) : établissement → facultés → programmes → niveaux → maquettes. La règle de choix du département est visible à trois endroits, avec son origine :

- colonne « Choix du département » de la liste des programmes ;
- formulaire du programme (« Règle effective : … (règle propre au programme) ») ;
- fiche de la faculté, niveau par niveau (« Selon la règle », « Ouvert à ce niveau », « Choix fermé aux étudiants »).

Les origines possibles sont : règle de l'établissement, règle propre au programme, programme rattaché à un seul département, ou décision propre au niveau. Le calcul est isolé dans `resources/js/lib/orientationRule.ts` et testé (`orientation-rule.test.mjs`). La règle serveur `DepartmentOrientation` est inchangée.

**B — Combobox.** Recherche insensible aux accents et à la casse (`comboboxFilter.ts`, testé par `combobox.test.mjs`). Il est branché uniquement là où les listes sont longues :

| Écran | Champs |
|---|---|
| `components/teaching/AssignmentForm.tsx` (affectation d'un cours) | enseignant, niveau, cours, assistant |
| `results/Administration.tsx` (préparer un jury) | présidence, secrétariat |
| `academicStructure/CurriculumEditor.tsx` | ajout d'un cours à la maquette |
| `academicStructure/WeeklyScheduleForm.tsx` | enseignement de la séance |
| `academicStructure/Index.tsx` | rattachement des inscriptions à une maquette |
| `finance/Index.tsx` | filtres programme et niveau |

Les listes courtes restent des `select` natifs.

**C — Tableaux de bord par rôle.** L'accueil d'administration s'adapte à la fonction de la personne connectée (faculté, scolarité, admissions, finances, administration générale). Il ne montre que les files et raccourcis autorisés. La file « Justificatifs de paiement à vérifier » est ajoutée pour les finances (test `test_the_finance_function_sees_payment_proofs_to_review_first`). Les pages « Direction de département » et « Représentation de promotion » utilisent le design system : en-tête, liste, badges, formulaire avec compteur de caractères. Les liens de chaque tableau de bord ont été vérifiés : aucun ne renvoie d'erreur (admin 18, doyen 12 ; registraire, admissions et finances aussi).

**D — Finances.** Petits textes relevés (montants secondaires, axes, légendes à 13–14 px), filtres en `Combobox`. Le seuil de 30 %, le double contrôle et l'absence de paiement en ligne sont inchangés.

**E — Simplification.** Accueil par fonction, sélecteur d'espaces, navigation de la structure, raccourcis limités aux droits réels, retour « Mon espace étudiant » pour la représentation de promotion. Aucune fonctionnalité supprimée.

**F — « 0 participant ».** Le décompte distingue désormais les étudiants concernés, les copies remises, les non remises et absences, puis les corrections à traiter, finalisées et validées (`assessmentParticipation.ts`, `assessment-participation.test.mjs`, test PHP dans `AssessmentWorkflowTest`).

Avant clôture, le libellé dit « N copie(s) remise(s) sur M étudiants concernés ». Après clôture, il dit « M participants dans la liste ». Tant que l'évaluation est ouverte, une note explique que la saisie se fait après la clôture.

**G — Site public.** Tailles minimales relevées, contrastes corrigés sur l'histoire, l'actualité et les pages facultés, en gardant les teintes USK. Rien d'inventé : pas de nouveau formulaire de contact, pas de nouveau contenu institutionnel.

**H — Accessibilité.** axe-core 4.10.2 a été injecté dans le navigateur de recette uniquement : aucune dépendance de production. Résultats :

- **site public** (accueil, admission, cours, à propos, contact, actualité, frais, une faculté, un cours) : 0 violation, hormis le filigrane décoratif `aria-hidden` ;
- **administration** : 33 pages en clair et en sombre, 0 violation après corrections. Ces corrections sont :
  - le contraste du lien courant ;
  - le contraste des champs de recherche ;
  - `aria-label` sans rôle sur l'indicateur « heure actuelle » du calendrier, corrigé avec `role="img"`.

Le texte courant est à 14–16 px et les contrôles à 15 px ; 11 px reste le minimum des surtitres et codes en capitales. Navigation clavier : focus visible et cibles de 44 px. **Ceci n'est pas une déclaration de conformité WCAG** : aucun audit manuel complet ni test au lecteur d'écran n'a été fait.

**I — Hors connexion.** La page `pwa/offline.html` explique que les données ne sont pas conservées sur l'appareil. Elle propose « Réessayer » et se recharge d'elle-même au retour de la connexion. Ce rechargement a été vérifié dans le navigateur : l'événement `online` provoque une navigation de type `reload`.

Le service worker ne met en cache que cette page. Les navigations `/app/` passent par le réseau, et aucune donnée sensible n'est mise en cache. Un chargement lent affiche « Le chargement prend plus de temps que prévu… » au lieu d'un chargement sans fin.

**K — Design system.** Les nouvelles pages réutilisent `PageHeader`, `Button`/`ButtonLink`, `StatusBadge`, `EmptyState`, `Alert`, `Field` et `Combobox`, ainsi que les jetons `--ds-*`. Aucune nouvelle bibliothèque.

### 10.3 Recette finale

Sur une copie SQLite isolée, avec le serveur PHP intégré :

- **couverture** : 14 rôles et 63 pages, à 360, 390, 430, 768, 1024 et 1440 px, en clair et en sombre ;
- **résultat** : 0 débordement horizontal et 0 erreur JavaScript ;
- **corrections issues de ce passage** : le compteur « 1 pièce » et les compteurs d'annonces.

Les petits textes restants sont des surtitres et codes en capitales (MED, SSPA) ou des contrôles déjà conformes.

### 10.4 Scénarios navigateur (J)

**Préparation des données, sur la copie uniquement.** La base `database/usk-demo.sqlite` n'a pas été modifiée : sha1 `ed23c6b6271b28729385b989310c708f602bea4b`, contrôlé avant et après.

- Échéance du devoir 155 avancée au 4 décembre 2026, 06:00 (remise tardive 06:30) au lieu du 8 décembre, pour pouvoir le clôturer.
- Département retiré des inscriptions 202 (`etudiant.dpu.01`, L2) et 212 (`etudiant.dpu.13`, L3), pour qu'un choix soit possible.
- Mot de passe de recette posé sur les comptes `@usk.test` de la copie.

**J1 — De la saisie de la note à la vue étudiante.**

1. Avant toute remise : « 0 copie remise sur 2 étudiants concernés ».
2. L'étudiant dépose son travail : « Travail transmis · Version 1 ». Le compteur passe à « 1 copie remise sur 2 étudiants concernés ».
3. L'enseignant clôture l'évaluation : « 2 participants dans la liste » (concernés 2, remises 1, non remises 1).
4. L'enseignant saisit 15,50/20 avec une appréciation (« Correction enregistrée »), finalise, puis finalise l'étudiant « Non remis ».
5. L'administration valide les corrections avec un motif (« Validées 2 »), puis publie les appréciations (« Corrections publiées. »).
6. L'étudiant voit « Résultat pédagogique 15,5 / 20 » et l'appréciation.

**J2 — Choix du département.**

1. L'administrateur règle le programme QA-DPU sur « À partir de l'année 3 du programme », avec un motif. Avant, l'origine affichée était « Programme rattaché à un seul département ».
2. Sur la fiche de la faculté Droit, il ajoute « Droit privé » aux départements proposés pour L3 — Droit public, en suivant la règle.
3. Étudiant L3 éligible : le formulaire « Choisir mon département » apparaît. Il choisit Droit privé et voit « Votre département a été confirmé — Département · Droit privé ».
4. Étudiant L2 non éligible : aucun formulaire, et le message « Le choix du département se fait à partir de la 3ᵉ année de votre parcours. ». Un envoi forcé est refusé par le serveur (403 « Le choix du département n'est pas ouvert pour votre niveau ou votre situation. »).

**J3 — Résultats officiels, documents et refus.**

- **Jury publié 2025‑2026 (L1 Droit public).** Les étapes Préparation → Délibération → Approbation → Publication s'affichent, avec présidence et dates. Le procès-verbal PDF et l'export CSV répondent 200.
- **Vue étudiante.** Moyenne 15,00/20, crédits 10/10, décision du jury, fenêtre de recours. Bulletin PDF et relevé annuel PDF : 200 `application/pdf`.
- **QR code.** Il encode `/verifier/document/{référence}`. Le relevé émis est affiché « Valide » avec type, établissement, référence et date. Une référence inconnue donne 404 « Aucun document trouvé pour cette référence. ».
- **Refus.** Le relevé d'un autre étudiant, avec son inscription ou la sienne, renvoie 404 ; la page de résultats d'une autre inscription aussi.
- **Non rejoué.** Un nouveau jury de bout en bout pour 2026‑2027, faute de notes officielles validées pour l'année en cours. Le cycle préparation → approbation → publication reste couvert par les tests HTTP.

### 10.5 Tests du complément

| Suite | Résultat |
|---|---|
| Frontend | **203 réussis**, 0 échec (188 + 15 : `combobox` 6, `orientation-rule` 5, `assessment-participation` 2, `pwa-offline` 2) |
| `npm run types` / `npm run lint:check` | 0 erreur / 0 avertissement |
| `npm run build` | réussi (avertissement de taille de bloc préexistant) |
| PHPUnit complet (`php -d memory_limit=1G vendor/bin/phpunit`, lancé une fois, sans build concurrent) | **718 tests, 165 751 assertions, 0 échec**, code de sortie 0, 4 min 15 s. 715 + 3 nouveaux tests (`AdminDashboardTest` : 2, dont la file des justificatifs ; `AssessmentWorkflowTest` : 1, décompte des participants) ; +122 assertions, toutes dans ces nouveaux tests |
| `npm audit` | 0 vulnérabilité |
| `composer audit` | **Négatif** : 18 avis sur `laravel/framework` v12.71.0 (2 élevés, 15 moyens, 1 faible), publiés les 3 et 4 décembre 2026, après l'audit de référence. Corrigés en 12.74.0. `composer.json` et `composer.lock` ne sont pas modifiés par cet ordre |

Tests modifiés : `tests/Frontend/finance.test.mjs` charge désormais le vrai `Combobox` dans son environnement de simulation, sans aucune assertion changée. Aucun test supprimé ni affaibli.

### 10.6 Réserves restantes

1. **Sécurité des dépendances.** Il faut mettre `laravel/framework` à jour vers ≥ 12.74.0 (avis du 3–4 décembre) puis relancer la suite complète. C'est une étape distincte, hors du périmètre UX de cet ordre.
2. **Jury 2026‑2027 non rejoué** de bout en bout, faute de notes officielles de l'année en cours.
3. **Accessibilité.** Audit automatisé uniquement, pas d'audit manuel ni de test au lecteur d'écran. Aucune conformité WCAG n'est revendiquée.
4. **Mémoire PHP** de la suite complète : voir §9.6.
