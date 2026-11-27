# Recette navigateur des trois espaces USK

**27 novembre 2026 · Version `57cbd3d7`**

La recette a utilisé Laravel, SQLite, un build Vite reconstruit et trois comptes fictifs. La base contenait deux années, un dossier étudiant, une candidature, une offre, des séances, un devoir avec remise, un support, un événement, une demande et des versements. Le compte administrateur de recette disposait des droits spécialisés en plus du rôle `admin`. Les essais ont contrôlé le rendu et certains comportements. Les fichiers, opérations d’écriture et cas de droits figurent aussi dans la [matrice des tests HTTP](routes.md).

| Espace | Largeurs en px | Destinations ou états contrôlés | Affichage applicatif |
| --- | --- | ---: | ---: |
| Étudiant | 375 et 1 440 | 43 | 41 affichages et 2 refus attendus |
| Professeur | 390 et 1 440 | 24 | 24 affichages |
| Administration | 375 et 1 440 | 85 | 84 affichages, redirections comprises, et 1 réponse JSON |

Le document racine n’a présenté aucun débordement horizontal à ces largeurs sur les écrans mesurés. L’accueil étudiant a aussi été vérifié à 320 px. La mesure globale laisse à vérifier la lisibilité des colonnes défilantes, le focus, les contrastes et le zoom. Les comptes et écritures sont restés dans la base locale d’audit.

## Étudiant

| Écrans vérifiés | Résultat observé |
| --- | --- |
| Accueil, profil, carte, académique, suivi pédagogique, scolarité, Mes cours, emploi du temps, supports, devoirs, évaluations, résultats, finances, frais annuels, transactions, documents et demandes | Les 17 sections principales s’affichent. Les anciens écrans Académique et Suivi pédagogique restent distincts dans la navigation directe. |
| Profil personnel, accès photo et paramètres du compte | Les trois entrées s’affichent. L’accès photo conduit à la vue « Informations personnelles ». |
| Programme, détail d’événement et détail de semestre | Les trois contextes s’affichent. Le détail d’événement reprend le titre du forum fictif. Le détail de période reprend le semestre choisi. |
| Présences, absences, inscriptions annuelles, parcours, notifications, annonces | Les six écrans s’affichent. Les justifications d’absences produisent deux éléments `<main>` dans le document. |
| Fiche d’un support et version d’un dépôt | Les deux détails s’affichent. L’historique de remise produit deux éléments `<main>`. |
| Huit onglets de la fiche de cours | Infos, séances, supports, en ligne, fichiers, évaluations, vidéos et présence s’affichent avec le bon titre de cours. Fichiers et évaluations répondent 403 tant que les règles requises manquent. Les deux vues s’affichent après activation des règles de recette. |
| Reçus et attestations | Le filtre `view=receipts` ouvre l’écran des reçus. Le contrôle du document téléchargé relève des tests HTTP et de la recette d’impression. |
| Pointage étudiant sur lien signé | L’écran « Confirmer ma présence » s’affiche aux deux largeurs. L’action sur la séance fictive affiche « Présence enregistrée ». L’état est conservé après actualisation. |

**P1.** Le premier audit a reproduit le retour à l’accueil lors du changement d’année depuis Mes cours et Mes résultats. Le sélecteur doit conserver la rubrique lorsque celle-ci existe dans la nouvelle année. [Audit initial](../audit-global-2026-11-27.md#design-et-expérience-utilisateur) · [Parcours et pages](etudiant.md)

## Professeur

| Écrans vérifiés | Résultat observé |
| --- | --- |
| Accueil, Mes cours, emploi du temps, Mes étudiants, annonces | Les cinq vues s’affichent pour un professeur rattaché avec portrait et avec une offre affectée. |
| Fiche cours | Les six onglets s’affichent pour la même offre, vue d’ensemble, séances, étudiants, évaluations, ressources et notes. |
| Détail de séance, détail d’annonce, appel, profil | Les quatre destinations présentent la séance, l’annonce ou le profil correspondant. L’appel permet d’ouvrir le contrôle de présence d’un étudiant inscrit à la séance. |
| Bibliothèque | La liste générale, la liste par offre et la fiche du support sélectionné s’affichent. |
| Évaluations | La liste, la fiche d’une évaluation, le filtre par offre et les états Brouillons, Clôturées et Annulées s’affichent. Le menu « Plus » mène aux évaluations clôturées pour « Notes et corrections ». |

**P1.** Dans l’appel d’une séance passée avec une seule ligne « Absent », sélectionner « Non renseigné » désactive « Enregistrer les présences ». L’ancien statut revient après actualisation. Avec plusieurs lignes, la soumission filtre les valeurs vides selon le code. Le comportement attendu doit être explicite et cohérent entre sélection, sauvegarde et réouverture. [Composant](../../resources/js/pages/dashboard/schedule/Attendance.tsx#L184) · [Routes et pages](professeur.md)

## Administration

| Écrans vérifiés | Résultat observé |
| --- | --- |
| Vue d’ensemble et structure | Vue d’ensemble, établissement, programmes, maquettes, facultés, détail d’une faculté et liste de niveaux s’affichent. L’onglet Facultés de Structure redirige vers le catalogue des facultés. |
| Fiche niveau | Infos, Cours, Professeurs et Conditions s’affichent. L’ancienne URL du niveau redirige vers sa fiche de détail. |
| Années et calendrier | Liste, fiche d’année, semestres et calendrier s’affichent. |
| Admissions | Vue d’ensemble, toutes les candidatures, campagnes et dossier soumis s’affichent. |
| Répertoire et dossier étudiant | Liste, vue grille et fiche s’affichent. Les douze liens ont activé leur onglet avec `aria-current`, Résumé, Identité, Admission, Parcours, Académique, Présences, Finances, Stages et mémoire, Documents, Demandes, Historique, Compte et sécurité. |
| Vues administratives et scolarité | Panneaux Finances, Règles, Enseignements et Demandes, détail de demande, agenda, disponibilités, suivi administratif, clôture, réinscriptions, progression et version de remise s’affichent. |
| Catalogue et personnel | Liste et fiche de cours, liste et fiche enseignant, et offres d’enseignement s’affichent. |
| Supports et horaires | Bibliothèque, liste par offre et fiche du support, planning, salles, appel, historique de séance, absences et rapports s’affichent. |
| Évaluations, jurys et documents | Liste d’évaluations, fiche d’épreuve, résultats et délibérations et documents officiels s’affichent. « Résultats pédagogiques transmis » ouvre une liste JSON brute. |
| Cartes | Demandes, modèles, générations, délivrance et NFC s’affichent. L’aperçu redirige pour un dossier non éligible et s’affiche après ajout de la photo approuvée, de la couverture et du modèle dans la base fictive. |
| Finances | Vue générale, compte individuel, confirmations, justificatifs et barèmes s’affichent. |
| Contenus et paramètres | Actualités, détail d’article, site et SEO s’affichent. Les anciennes URL de création et d’édition redirigent vers l’écran et sa variante de formulaire. |

**P2.** Douze écrans administratifs mesurés comportent deux éléments `<main>` dans un même document. Sont concernés le suivi des inscriptions et sa clôture, l’historique d’un dépôt, la progression, la fiche catalogue de cours, les enseignements, les salles, l’historique d’une séance, les absences, les rapports de présence, les jurys et les documents officiels. Conserver un seul repère principal et convertir les conteneurs internes en sections nommées. Retester avec un lecteur d’écran et le lien d’évitement. [Layout](../../resources/js/components/layouts/Dashboard/Dashboard.tsx) · [Écrans d’administration](administration.md)

## Vérifications restantes sur la cible

- Tester Safari iOS et Chrome Android installés, les lecteurs NFC, l’ouverture depuis les courriels, le zoom, les contrastes en clair et sombre et la lecture des formulaires avec un lecteur d’écran.
- Rejouer les actions conditionnelles avec assistants, coenseignants, administrateurs par faculté et droits spécialisés, étudiants suspendus, inscriptions non confirmées et années fermées. Les tests automatisés et les annexes indiquent les cas déjà exercés et ceux à compléter.
- Tester les éditions PDF et Excel, les impressions et la délivrance de carte, les fichiers de dépôt et les notifications avec leur stockage et leur messagerie de recette. [Checklist de production](../production-readiness/20-checklist-release.md)
