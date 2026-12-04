# Audit des espaces étudiant professeur et administration USK

**27 novembre 2026 · Branche `main` · Version `57cbd3d7`**

Les trois espaces ont été audités page par page et par fonction. Les annexes décrivent les écrans actifs, leurs onglets, les formulaires, les actions et les variantes soumises à des droits ou à un état du dossier. Chaque ligne indique le fonctionnement, sa preuve et le contrôle à effectuer pour corriger l’écart ou terminer la recette.

| Rapport | Périmètre |
| --- | --- |
| [Étudiant](etudiant.md) | 17 sections principales, huit onglets de cours, profil, inscriptions, résultats, finances, documents, 29 démarches de scolarité, assistance et sorties documentaires. |
| [Professeur](professeur.md) | Cinq vues principales, six onglets de cours, présentation, planning, appel manuel et QR/NFC, annonces, chapitres, dossiers, épreuves, notes et corrections. |
| [Administration](administration.md) | Les seize groupes du menu, du paramétrage de l’établissement à la finance, aux jurys, aux cartes, aux documents et aux contenus du site. |
| [Routes et tests HTTP](routes.md) | 312 routes dédiées et 25 accès associés, avec méthode, contrôleur, garde-fous et tests effectivement observés. |
| [Recette navigateur](navigateur.md) | 152 contrôles de destination ou d’état aux largeurs mobile et ordinateur. La recette indique les redirections, les refus attendus et les écarts reproduits. |

## Priorités de correction

| Priorité | Travail à réaliser | Critère de validation |
| --- | --- | --- |
| P0 · Déploiement | Corriger les cinq avis Composer et vérifier le stockage public/privé, le planificateur, les workers, la restauration et la capacité sur l’hébergement cible. | CI et audit des dépendances au vert, traitement d’un job et d’une tâche planifiée, restauration et retour arrière validés. [Audit global](../audit-global-2026-11-27.md#corrections-prioritaires) |
| P1 · Données d’admission | Préserver les pièces lors de la reprise d’un brouillon et traiter toutes les candidatures ouvertes avant la clôture d’une année. | Rejouer une candidature avec pièce, deux onglets et un dossier soumis en fin d’année. [Admissions](administration.md#admissions-dossiers-et-scolarité) |
| P1 · Finances et accès | Aligner confirmation d’inscription, éligibilité à la carte et relevé sur la règle validée pour la première tranche. Retirer l’application des barèmes de la consultation du compte financier, ou rendre cette opération explicite. | Couvrir tranche 2 seule, bourse, remboursement, consultation sans écriture et application contrôlée d’un barème. [Finance](administration.md) |
| P1 · Enseignement et résultats | Reporter l’épreuve avec son créneau, traiter les sources de notes par groupe et fiabiliser l’effacement d’un statut dans l’appel. | Rejouer le trajet du créneau reporté jusqu’à la clôture de l’épreuve, un jury avec deux groupes et un appel enregistré puis corrigé. [Professeur](professeur.md) · [Recette](navigateur.md#professeur) |
| P1 · Navigation et accessibilité | Garder l’étudiant dans sa rubrique lorsqu’il change d’année. Prévoir un accueil orientant un profil sans inscription. Corriger Échap et le focus du menu administratif mobile. | Contrôler les liens, le dossier sélectionné et le clavier avec sessions sans dossier, actives et terminées. [Étudiant](etudiant.md) · [Administration](administration.md) |
| P2 · Lisibilité et efficacité | Corriger les repères `<main>` en double, offrir des filtres sur l’ensemble du catalogue, afficher les résultats pédagogiques transmis dans une interface, guider la saisie du règlement de jury et clarifier les liens vers notes et corrections. | Rejouer une recherche sur plusieurs pages, une transmission suivie par le jury et les parcours au clavier et au lecteur d’écran. [Recette](navigateur.md) · [Administration](administration.md) |

## Couverture et limites

La suite complète passe avec **514 tests PHP et 160 701 assertions** sur SQLite en mémoire. Les **102 tests frontend** et le build Vite passent. La passe PHP instrumentée a observé des appels directs à **256 des 312 routes dédiées**. Les **56 autres** sont répertoriées et examinées à partir des routes et du code. Elles incluent notamment des actions de configuration, d’administration des évaluations, de finance, de gestion documentaire et des routes partageant des contrôleurs entre rôles. Les décomptes HTTP mesurent les routes exercées, y compris les refus et redirections attendus. [Détail](routes.md)

La passe navigateur vérifie le rendu et des interactions ciblées sur des données fictives. En priorité, compléter les scénarios HTTP de remboursement, d’affectation et d’annulation d’aides, la prévisualisation et la révocation de documents, ainsi que les opérations de correction exercées avec un rôle administrateur. Les preuves de recette matérielle et d’exploitation restent à établir pour la messagerie, les tâches planifiées, le stockage cible, les imprimantes, les téléphones et les lecteurs NFC. Les seuls changements apportés par l’audit sont documentaires.
