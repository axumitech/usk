# Scénario de démonstration — USK

**Présentation :** samedi 5 décembre 2026
**Version :** branche `feature/usk-finalisation-v1`, commit `da4af8e` (Laravel 12.75.0)
**Durée cible :** 35 à 40 minutes, questions comprises
**Base :** données de simulation (`@usk.test`). Toutes les identités, tarifs, notes et décisions sont fictifs ; les écrans l'indiquent (« Licence de simulation », « RECETTE V2 … fictifs », « Attestation fictive USK », « SPÉCIMEN »).

> Aucun mot de passe ne figure dans ce document. Les mots de passe sont remis à part à la personne qui présente.

---

## 1. Préparation (la veille et le matin)

| # | Action | Pourquoi |
|---|---|---|
| P1 | **Partir d'une base neuve** : `database/database.sqlite` vide, puis `php artisan migrate` et `php artisan db:seed` (voir `README.md` §1). Pour rejouer la démo, recommencer ces trois étapes. | Les actions de la démo écrivent en base (validation d'un justificatif, saisie de note). |
| P2 | Contrôler `php artisan migrate:status` : aucune migration en attente. | Une base construite par `migrate` puis `db:seed` est toujours à jour. |
| P3 | Vérifier dans `.env` : `APP_URL=http://127.0.0.1:8000` **avant** `db:seed` ; `DB_DATABASE` et `LARAVEL_STORAGE_PATH` absents (valeurs par défaut) ; emails vers MailHog ou `MAIL_MAILER=log`. | Le QR code des PDF reprend `APP_URL` au moment du chargement. Une base et un stockage qui ne correspondent pas donnent des PDF en 503 et des pièces en 404. |
| P4 | Lancer le serveur sur **le port 8000** : `php artisan serve` → <http://127.0.0.1:8000>. | Les PDF archivés contiennent un QR code vers `http://127.0.0.1:8000/verifier/document/…`. Sur un autre port, le lien du QR ne répond pas. |
| P5 | Ouvrir une fenêtre de navigation privée par rôle, ou se déconnecter entre deux rôles (menu latéral → « Sortir » → « Confirmer »). | Évite de mélanger les sessions. |
| P6 | Fermer une première fois la visite guidée de chaque compte étudiant (croix en haut à droite), sauf si on veut la montrer. | La visite s'ouvre à la première connexion. |
| P7 | Tester le vidéoprojecteur : thème clair/sombre (bouton « Thème du dashboard » en haut), zoom navigateur à 100 %. | Lisibilité. |
| P8 | Avoir le relevé de cette recette sous la main : `ORDRE_03_RECETTE_FINALE.md`. | Réponses aux questions sur les limites. |

**Ne pas faire pendant la démo :** scanner le QR code avec un téléphone (il pointe vers 127.0.0.1, voir §4), envoyer des emails, lancer une sauvegarde externe, montrer une file d'attente ou une tâche planifiée : ces services n'ont pas été démontrés (voir `ETAT_LIVRAISON.md`).

## 2. Comptes de démonstration

Tous existent déjà dans la base de démonstration. **Ne pas les modifier.** Mot de passe : remis séparément.

| Rôle présenté | Compte | Contenu utile |
|---|---|---|
| Étudiant actif + représentant de promotion | `etudiant.dpu.01@usk.test` | L2 Droit public 2026-2027 confirmée ; 2025-2026 terminée ; espace « Représentation de promotion » |
| Étudiant avec documents officiels | `etudiant.dpu.05@usk.test` | Attestation ATT-2025-00000001, bulletin et relevé PDF 2025-2026 (moyenne 15/20) ; inscription 2026-2027 en attente d'activation (bon exemple d'état bloqué) |
| Candidat | `candidat.dpu@usk.test` | 1 candidature en cours d'analyse. (`candidat@usk.test` n'a aucune candidature : utile pour montrer l'état vide) |
| Enseignant | `professeur.dpu@usk.test` | Cours de Droit public L1 à L3, évaluations, carnet de notes |
| Secrétariat académique | `academique@usk.test` | Structure, inscriptions, suivi des étudiants, documents officiels (pas les résultats officiels : 403) |
| Appariteur / registraire (Droit) | `registrar.dr@usk.test` | Inscriptions et documents officiels de la faculté de Droit |
| Agent financier (Droit) | `finance-officer.dr@usk.test` | 4 justificatifs « À vérifier » (QA-JUST-204, -214, -222, -232) |
| Doyen (Droit) | `dean.dr@usk.test` | Pilotage de la faculté, résultats officiels |
| Responsable de département | `department-head.dpu@usk.test` | Direction du département de Droit public |
| Rectorat | `rectorat@usk.test` | Vue d'ensemble |
| Administrateur | `admin@usk.test` | Comptes, fonctions, paramétrage |

## 3. Déroulé chronologique

Durées indicatives. « Résultat attendu » = ce qui a été constaté pendant la recette du 4 décembre 2026 sur une copie de la base.

### Acte 1 — Le site public (4 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 1.1 | Visiteur | `/` | Faire défiler l'accueil | Bandeau « Le savoir pour grandir », diaporama, accès « Trouver ma formation » |
| 1.2 | Visiteur | `/courses` puis `/faculties/1` | Ouvrir une faculté | Fiche faculté et formations |
| 1.3 | Visiteur | `/admission`, `/tuitions` | Montrer conditions et frais | Pages chargées (200) |
| 1.4 | Visiteur | `/page-inexistante` | Taper une adresse fausse | Page « Erreur 404 — Page introuvable » avec liens de retour |
| 1.5 | Visiteur | « Espace étudiant » (en-tête) | Cliquer | Écran de connexion `/app/login` |

### Acte 2 — Le candidat (3 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 2.1 | Candidat `candidat.dpu@usk.test` | `/app/login` | Se connecter | Redirection vers `/app/dashboard/enrollments` (espace candidature) |
| 2.2 | Candidat | Espace candidature | Ouvrir la candidature | 1 candidature « en cours » ; état et étapes du dossier |
| 2.3 | Candidat | `/app/dashboard/admin/accounts` (taper l'adresse) | Tentative d'accès interdit | Refus 403 |

### Acte 3 — L'étudiant (7 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 3.1 | Étudiant `etudiant.dpu.01@usk.test` | `/app/dashboard/student` | Se connecter, fermer la visite guidée | « Bonjour », raccourcis Horaire, Agenda, Évaluations, Supports, Scolarité, Annonces, Paiements |
| 3.2 | Étudiant | Raccourci « Paiements » | Ouvrir | Échéancier, montants payés et restants |
| 3.3 | Étudiant | Bouton « Thème du dashboard » | Basculer clair ↔ sombre | Les deux thèmes s'appliquent sans rechargement |
| 3.4 | Étudiant | Sélecteur d'espace | Passer à « Représentation de promotion » | `/app/dashboard/delegation?vue=promotion` |
| 3.5 | — | Se déconnecter (menu → « Sortir » → « Confirmer ») | | Retour à la connexion |
| 3.6 | Étudiant `etudiant.dpu.05@usk.test` | `/app/dashboard/student` | Montrer l'état bloqué | « Activation initiale en attente », seuil de 30 % de la première tranche, cours indisponibles : la règle financière est visible et expliquée |
| 3.7 | Étudiant | `/app/dashboard/student/results?academic=5` | Ouvrir les résultats 2025-2026 | Fiche de résultats : UE-L1 15,00/20, EC 16 et 14, 10 crédits acquis, « Réussite L1 — décision fictive », publication du 20 juin 2026, délai de recours |
| 3.8 | Étudiant | Même page | Cliquer « Bulletin PDF », puis « Relevé annuel PDF » | PDF téléchargés (≈ 70 Ko chacun) |
| 3.9 | Étudiant | `/app/dashboard/student/documents?academic=5` | Ouvrir « Mes documents » | 11 documents : bulletin, relevé, attestation ATT-2025-00000001 « Valide », carte CAR-2025-00000002 « Expiré », reçu de versement |
| 3.10 | Étudiant | Attestation de simulation | Télécharger | PDF « Attestation fictive USK », mention SPÉCIMEN, QR code et lien de vérification |

> Remarque à anticiper : en haut de la page Résultats, la vue par semestre affiche « Résultats pas encore disponibles » alors que la fiche officielle annuelle, juste en dessous, est publiée. Présenter directement la fiche officielle.

### Acte 4 — Vérifier un document officiel (2 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 4.1 | Visiteur (non connecté) | `/verifier/document/{référence}` (lien imprimé sur le PDF ; la référence change à chaque chargement) | Ouvrir le lien imprimé sous le QR code (copier-coller sur le poste de présentation) | Page publique de vérification : ATT-2025-00000001, statut du document |
| 4.2 | Visiteur | `/verifier/document/00000000-0000-0000-0000-000000000000` | Référence inventée | « Aucun document trouvé pour cette référence. » (404) |

### Acte 5 — L'enseignant (6 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 5.1 | Enseignant `professeur.dpu@usk.test` | `/app/dashboard/teacher` | Se connecter | Espace enseignant, notifications, cours Droit public L1 à L3 |
| 5.2 | Enseignant | Un cours → onglet Évaluations | Montrer une évaluation | Décompte : concernés, copies remises, non remises |
| 5.3 | Enseignant | Carnet de notes | Saisir une note (ex. 15,50/20) avec appréciation, enregistrer | « Correction enregistrée » (rejoué en ORDRE 02 ; voir réserve §5) |
| 5.4 | Enseignant | `/app/dashboard/admin/finance/payment-proofs` (taper l'adresse) | Accès interdit | Refus 403 |

### Acte 6 — Administration académique (7 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 6.1 | Secrétariat `academique@usk.test` | `/app/dashboard` | Se connecter | Tableau de bord adapté à la fonction, files à traiter |
| 6.2 | Secrétariat | `/app/dashboard/admin/academic-structure` | Parcourir la structure | Facultés → départements → niveaux |
| 6.3 | Secrétariat | Inscriptions (menu) | Liste des inscriptions | Données de la base : 2026-2027 = 104 confirmées, 66 en attente de confirmation |
| 6.4 | Doyen `dean.dr@usk.test` | `/app/dashboard/admin/academic-results` | Résultats officiels de la faculté | Résultats 2025-2026 publiés. **Ne pas** ouvrir cette page avec le secrétariat académique : elle lui est refusée (403), conformément à ses permissions |
| 6.5 | Appariteur `registrar.dr@usk.test` | `/app/dashboard/admin/official-documents` | Documents officiels de la faculté | Téléchargement du PDF ATT-2025-00000001 (Droit) autorisé |
| 6.6 | Responsable de département `department-head.dpu@usk.test` | `/app/dashboard/delegation` | Se connecter | « Direction de département » : uniquement le programme de son département (Licence — Droit public, QA-DPU) ; 403 sur la structure, les résultats et les finances |

### Acte 7 — Finances (5 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 7.1 | Agent financier `finance-officer.dr@usk.test` | `/app/dashboard` | Se connecter | « Situation financière » 2026-2027, Droit ; file « Justificatifs de paiement à vérifier » |
| 7.2 | Agent financier | `/app/dashboard/admin/finance/payment-proofs` | Ouvrir la file | « 4 à traiter » : QA-JUST-204, -214, -222, -232 (5,00 USD chacun) |
| 7.3 | Agent financier | « Examiner » sur QA-JUST-204 | Télécharger la pièce | Pièce PDF ouverte |
| 7.4 | Agent financier | « Valider le justificatif QA-JUST-204 » | Choisir le motif « Montant et justificatif conformes. », confirmer | « Justificatif accepté », « Versement confirmé » ; versements confirmés 35,00 USD, reste 65,00 USD |
| 7.5 | Agent financier | Retour à la file | | « 3 à traiter » |
| 7.6 | (option) Agent financier | QA-JUST-214 → « Refuser » | Motif obligatoire | Message de refus, file 3 → 2 |

### Acte 8 — Pilotage (5 min)

| # | Rôle | Page | Action | Résultat attendu |
|---|---|---|---|---|
| 8.1 | Doyen `dean.dr@usk.test` | `/app/dashboard` | Se connecter | Tableau de bord limité au Droit, 2026-2027 : 22 étudiants confirmés, 3 dossiers d'admission, actions « Nouveaux dossiers » |
| 8.2 | Rectorat `rectorat@usk.test` | `/app/dashboard/delegation` | Se connecter | Page « Rectorat » : 5 facultés actives, 1 année ouverte, 104 inscriptions confirmées sur 170 en 2026-2027, détail par faculté ; choix de l'année (2026-2027 / 2025-2026) |
| 8.3 | Administrateur `admin@usk.test` | `/app/dashboard/admin/accounts` | Comptes et fonctions | Liste des comptes, fonctions en pastilles, rattachements |
| 8.4 | Administrateur | Réduire la fenêtre (ou mode mobile) | Responsive | Menu latéral repliable, pas de débordement horizontal |
| 8.5 | — | `/pwa/offline.html` | Montrer la page hors ligne | « Connexion indisponible », aucune donnée conservée, bouton « Réessayer » |

## 4. Points d'attention pendant la présentation

1. **QR code** : il encode `http://127.0.0.1:8000/…`. Le scanner avec un téléphone n'aboutit pas. Montrer la vérification en ouvrant le lien sur le poste.
2. **Données fictives** : le dire dès le début. Aucune donnée officielle de l'USK n'est présente.
3. **Choix du département** : dans la base de démo, toutes les inscriptions ont déjà un département. La démonstration du choix nécessite de préparer une inscription sans département sur la copie (comme en ORDRE 02) ; sinon, ne pas l'annoncer.
4. **Écritures** : chaque action modifie la base. Pour rejouer la démo, recréer `database/database.sqlite` puis `migrate` et `db:seed`.

## 5. Plan de secours

| Incident | Réaction |
|---|---|
| Page blanche ou erreur 500 | `php artisan config:clear`, puis `php artisan migrate:status` |
| PDF en erreur 503 | Stockage non trouvé : la base a été chargée avec un autre `LARAVEL_STORAGE_PATH` ; recréer la base avec les réglages actuels |
| Mot de passe refusé | Ne pas réinitialiser en direct ; passer au compte suivant du même rôle (`*.med`, `*.sp`, etc.) |
| Saisie de note impossible faute d'évaluation ouverte | Montrer le carnet en lecture et la fiche de résultats de l'étudiant |
| Coupure réseau | L'application tourne en local, mais certaines ressources viennent d'Internet : images `images.unsplash.com` et `commons.wikimedia.org`, avatars `ui-avatars.com`, carte Google, vidéos YouTube/Vimeo. Le comportement sans Internet **n'a pas été testé** : prévoir une connexion, ou éviter ces pages |
