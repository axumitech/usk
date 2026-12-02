# ORDRE 02 — Finalisation UX/UI, simplification et design system

Rédigé le 2 décembre 2026. Branche `feature/usk-finalisation-v1`, base `bf7859f`. Aucun push ni fusion. L'ORDRE 03 n'est pas commencé.

## 1. Statut

**Verdict : PARTIEL — utilisable pour la présentation, avec des réserves nommées en §9.**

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
