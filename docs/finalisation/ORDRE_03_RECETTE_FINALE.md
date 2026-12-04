# ORDRE 03 — Recette finale, livraison et préparation de la démonstration

**Date :** 4 décembre 2026
**Branche :** `feature/usk-finalisation-v1`
**Commit de départ :** `da4af8e` — security(usk): update Laravel framework to 12.75.0
**Nature :** recette et documentation uniquement. Aucun code applicatif, test, permission, règle métier ou seuil n'a été modifié.

Documents associés : `SCENARIO_DEMONSTRATION.md`, `ETAT_LIVRAISON.md`.

---

## 1. Verdict

**PRÊT POUR DÉMONSTRATION**, avec trois préalables à respecter le jour J (§7) :

1. appliquer les 4 migrations en attente sur **une copie** de la base de démo ;
2. servir l'application sur le port 8000 (adresse figée dans les QR codes) ;
3. garder `LARAVEL_STORAGE_PATH` dans `.env`.

Aucune anomalie bloquante n'a été trouvée dans l'application. Les anomalies relevées sont mineures et documentées au §6. Ce verdict ne vaut ni recette métier ni mise en production (voir `ETAT_LIVRAISON.md`).

## 2. Phase A — Intégrité

| Contrôle | Résultat |
|---|---|
| Branche | `feature/usk-finalisation-v1` |
| Historique | `da4af8e` (HEAD) → `d1922b7` → `b06bcb0` → `bf7859f` → `4bcfa54` ; `d1922b7` est bien ancêtre de HEAD |
| Working tree au départ | propre |
| `da4af8e` | 2 fichiers : `composer.json`, `composer.lock` (7 lignes) — cohérent avec son message |
| `d1922b7` | 449 fichiers, dont `public/build` et des tests frontend — cohérent avec la clôture de l'ORDRE 02 |
| Fichiers sensibles suivis par Git | aucun `.env`, base SQLite, sauvegarde, clé ou certificat. Seuls `.env.example` et du code applicatif (`BackupDatabase.php`, `SqliteBackups.php`…) correspondent aux motifs recherchés. `.env`, `database/*.sqlite*`, `storage/app/*` sont ignorés |
| Secrets dans les diffs `b06bcb0..da4af8e` | aucun : les occurrences de `password`/`token` sont des noms de champs de formulaire dans le code compilé |
| `public/build` | présent et suivi (377 fichiers) |
| Cohérence build / sources | voir §2.1 |
| Laravel installé | `Laravel Framework 12.75.0` (`php artisan --version`) ; `composer.lock` : `v12.75.0` ; `composer.json` : `^12.75` — cohérents |
| Environnement | PHP 8.4.5, Node 24.13.0 |

### 2.1 `public/build` comparé à un build neuf

Un build de production a été produit **dans un dossier temporaire**, sans toucher `public/build`. Après neutralisation des empreintes dans les noms de fichiers :

- mêmes 376 fichiers d'assets, même découpage ;
- **tout le JavaScript est identique** ;
- seule différence : les deux feuilles `app-*.css` du build commité contiennent deux règles en plus, `.bg-emerald-700` et `.hover\:bg-emerald-800:hover`.

Cause : `git log -S` montre que `d1922b7` a retiré ces classes des sources après la génération du build. C'est du CSS mort (~130 octets), sans effet visible. **Le build n'a pas été régénéré ni commité** (consigne). Il pourra être régénéré au prochain build de livraison.

## 3. Phase B — Recette technique

| Contrôle | Commande | Résultat |
|---|---|---|
| Composer | `composer validate` | valide (code 0). Avertissement : contrainte exacte `dompdf/dompdf: 3.1.6` |
| Vulnérabilités PHP | `composer audit` | « No security vulnerability advisories found » |
| Vulnérabilités JS (prod) | `npm audit --omit=dev` | 0 vulnérabilité |
| Version | `php artisan --version` | Laravel 12.75.0 |
| Migrations, base vierge | `migrate` sur une base SQLite vide (dossier temporaire) | toutes appliquées, 82 au statut « Ran », aucune erreur |
| Migrations, copie de la base de démo | `migrate:status` puis `migrate` sur une copie | **4 en attente** (liste au §7), appliquées sans erreur sur la copie |
| PHPUnit | `php -d memory_limit=1G vendor/bin/phpunit` | **718 tests, 165 751 assertions, 0 échec**, 5 min 25 s |
| Frontend | `npm run test:frontend` | **203 tests, 203 réussis, 0 échec** |
| TypeScript | `npm run types` | 0 erreur |
| ESLint | `npm run lint:check` (`--max-warnings=0`) | 0 erreur, 0 avertissement |
| Build | `vite build` (dossier temporaire) | réussi en 11 s. Avertissement : chunks > 500 ko |
| Espaces | `git diff --check` | propre |

**Note PHPUnit.** `php artisan test` s'arrête sur « Allowed memory size of 134217728 bytes exhausted » (limite PHP de 128 Mo de ce poste) et `--parallel` exige ParaTest, absent. Ce n'est pas un échec de test : la même suite passe intégralement avec `memory_limit=1G`, comme lors de l'ORDRE 02.

**Journaux.** `storage/logs/laravel.log` (dernière écriture : 2 décembre) contient 9 erreurs anciennes (17–18 novembre : mémoire et tinker ; 2 décembre : manifeste Vite absent). Aucune ne vient de cette recette. Le journal du serveur de recette est resté vide : **aucune erreur 500 pendant toute la recette**.

## 4. Méthode de la recette navigateur

- Copie de `database/usk-demo.sqlite` et de `storage/app/usk-demo` dans un dossier temporaire ; les 4 migrations appliquées sur la copie.
- Un mot de passe de recette aléatoire posé sur les comptes de la **copie** uniquement (il n'est écrit nulle part dans le dépôt).
- Serveur PHP local, `MAIL_MAILER=log` (aucun email envoyé).
- **Base originale intacte** : sha1 `ed23c6b6271b28729385b989310c708f602bea4b` avant et après, identique à la valeur relevée en ORDRE 02.
- Deux navigateurs :
  1. **Edge sans interface piloté par CDP** : pour chaque rôle, connexion par le formulaire, puis jusqu'à 25 pages atteintes par les liens de l'espace à 1440 px ; erreurs JavaScript, console et réseau ; débordement horizontal ; détection d'erreur 500 ; 8 adresses hors périmètre sondées ; thème sombre ; accueil à 390 px. Captures conservées hors dépôt.
  2. **Navigateur réel intégré** (largeur ≈ 640 px) : site public, connexion, validation d'un justificatif, déconnexion, résultats et documents d'un étudiant, page hors ligne.

**Faux départ, sans incidence sur le verdict.** Un premier passage a été lancé avec un mauvais dossier de stockage. Il a produit des 503 sur les PDF et des 404 sur les pièces et portraits. Ce n'était pas un défaut de l'application : avec le bon dossier, ces erreurs disparaissent. Le passage complet a donc été refait. Ce piège est le préalable B3.

## 5. Phase C — Résultats par rôle

### 5.1 Parcours automatisé : 14 rôles, 255 pages

| Rôle | Compte | Accueil | Pages | Erreurs JS / 500 | Débord. 390 px | Sombre |
|---|---|---|---|---|---|---|
| Étudiant | `etudiant.dpu.02` | `/app/dashboard/student` | 25 | 0 | 0 | OK |
| Représentant de promotion | `etudiant.dpu.01` | `/app/dashboard/student` | 25 | 0 | 0 | OK |
| Candidat | `candidat` | `/app/dashboard/enrollments` | 2 | 0 | 0 | OK |
| Enseignant | `professeur.dpu` | `/app/dashboard/teacher` | 25 | 0 | 0 | OK |
| Secrétariat académique | `academique` | `/app/dashboard` | 25 | 0 | 0 | OK |
| Appariteur / registraire | `registrar.dr` | `/app/dashboard` | 25 | 0 | 0 | OK |
| Admissions | `admissions-officer.dr` | `/app/dashboard` | 25 | 0 (1 lien → 403, §6 A1) | 0 | OK |
| Finances | `finance-officer.dr` | `/app/dashboard` | 25 | 0 | 0 | OK |
| Doyen | `dean.dr` | `/app/dashboard` | 25 | 0 | 0 | OK |
| Vice-doyen | `vice-dean.dr` | `/app/dashboard` | 25 | 0 (3 liens → 403, §6 A1) | 0 | OK |
| Responsable de département | `department-head.dpu` | `/app/dashboard/delegation` | 1 | 0 | 0 | OK |
| Rectorat | `rectorat` | `/app/dashboard/delegation` | 1 | 0 | 0 | OK |
| Administrateur | `admin` | `/app/dashboard` | 25 | 0 | 0 | OK |
| Super-administrateur | `plateforme` | `/app/dashboard/platform` | 1 | 0 | 0 | OK |

Comptes en `@usk.test`. « Sombre » : fond `rgb(13, 21, 29)` appliqué sur l'accueil. Les espaces responsable de département, rectorat et plateforme tiennent sur une page.

### 5.2 Accès interdits : 8 adresses × 14 rôles

Requête GET, depuis la session du rôle, sans suivre les redirections. Préfixe `/app/dashboard` omis.

| Rôle | admin/accounts | finance/payment-proofs | academic-results | academic-structure | platform | teacher | student/enrollments | delegation |
|---|---|---|---|---|---|---|---|---|
| Étudiant | 403 | 403 | 403 | 403 | 403 | 403 | 200 | 403 |
| Représentant | 403 | 403 | 403 | 403 | 403 | 403 | 200 | 200 |
| Candidat | 403 | 403 | 403 | 403 | 403 | 403 | 403 | 403 |
| Enseignant | 403 | 403 | 403 | 403 | 403 | 200 | 403 | 403 |
| Secrétariat | 403 | 403 | 403 | 200 | 403 | 403 | 403 | 403 |
| Appariteur | 403 | 403 | 403 | 403 | 403 | 403 | 403 | 403 |
| Admissions | 403 | 403 | 403 | 403 | 403 | 403 | 403 | 403 |
| Finances | 403 | 200 | 403 | 403 | 403 | 403 | 403 | 403 |
| Doyen | 403 | 403 | 200 | 200 | 403 | 403 | 403 | 403 |
| Vice-doyen | 403 | 403 | 200 | 200 | 403 | 403 | 403 | 403 |
| Resp. département | 403 | 403 | 403 | 403 | 403 | 403 | 403 | 200 |
| Rectorat | 403 | 403 | 403 | 403 | 403 | 403 | 403 | 200 |
| Administrateur | 200 | 200 | 200 | 200 | 403 | 403 | 403 | 403 |
| Super-admin | 403 | 403 | 403 | 403 | 200 | 403 | 403 | 403 |

Chaque 200 correspond à l'espace propre du rôle. Aucun accès hors périmètre constaté.

### 5.3 Documents, reçus et justificatifs (cloisonnement)

| Compte | Ressource | Réponse |
|---|---|---|
| `etudiant.dpu.05` (titulaire) | Attestation ATT-2025-00000001, contexte 2025-2026 | **200 `application/pdf`** (23 857 o) |
| `etudiant.dpu.05` | Attestation d'un autre étudiant (ATT-2025-00000003) | 404 |
| `etudiant.dpu.05` | Bulletin et relevé PDF 2025-2026 | **200 `application/pdf`** (≈ 71 ko chacun) |
| `etudiant.dpu.01` | Son reçu de versement (contexte 2025-2026) | 200 |
| `etudiant.dpu.01` | Reçu d'un autre étudiant | 404 |
| `etudiant.dpu.03` | Sa pièce justificative | 200 |
| `etudiant.dpu.03` | Pièce d'un autre étudiant | 404 |
| `admin` | PDF officiel ; pièce justificative | 200 ; 200 |
| `registrar.dr` | PDF officiel (Droit) | 200 |
| `registrar.med` | Même PDF (autre faculté) | **403** |
| `finance-officer.dr` | Pièce et reçu (Droit) | 200 ; 200 |
| `finance-officer.dr` | PDF officiel | 403 |
| `finance-officer.med` | Pièce et reçu (Droit) | **403** ; **403** |
| `professeur.dpu` | Pièce justificative d'un étudiant | 403 |

### 5.4 Écritures rejouées dans le navigateur réel (copie de la base)

| Rôle | Action | Constat |
|---|---|---|
| Agent financier (Droit) | Ouvrir la file des justificatifs | « 4 à traiter » (QA-JUST-204, -214, -222, -232) |
| Agent financier | Valider QA-JUST-204, motif « Montant et justificatif conformes. » | Motif obligatoire demandé ; « Justificatif accepté » et « Versement confirmé » dans l'historique ; solde recalculé : 35,00 USD versés, 65,00 USD restants |
| Agent financier | Se déconnecter | Demande de confirmation, puis retour à la connexion |

Les autres écritures (note, publication, choix de département, annonces, candidature) ont été rejouées à la souris en ORDRE 02 (§6 et §10.4) et sont couvertes par PHPUnit. **Elles n'ont pas été rejouées ici.**

## 6. Anomalies

### 6.1 Corrigées pendant cette recette

Aucune. Aucune modification de code n'a été nécessaire ni faite.

### 6.2 Restantes

| # | Gravité | Anomalie | Impact | Correction proposée (non appliquée) |
|---|---|---|---|---|
| A1 | Faible | **Liens affichés vers des pages refusées.** Admissions : lien « Conditions générales par niveau » (`adminEnrollments/Campaigns.tsx:59`) → `/admin/levels` = 403. Vice-doyen : onglet « Années académiques » (`academicStructure/StructureNav.tsx:52`) et lien « Étudiants » d'un département (`faculties/Index.tsx:236`) → 403. | Aucun accès indu : le serveur refuse. L'utilisateur tombe sur une page 403. Ces rôles ne figurent pas dans le scénario. | Exposer depuis le contrôleur des booléens de permission (`canViewLevels`, `canViewYears`, `canViewStudents`) et conditionner ces trois liens. Petit changement avec un test par rôle, à faire après la démonstration. |
| A2 | Faible | **QR code figé sur `http://127.0.0.1:8000`.** L'adresse de vérification est inscrite dans le PDF archivé (empreinte SHA-256) au moment de l'émission. | Un téléphone qui scanne le QR pendant la démo n'atteint pas le serveur. Sur un autre port, le lien du PDF ne répond pas. | Pour la démo : port 8000 et vérification ouverte sur le poste. En production : émettre les documents avec l'adresse HTTPS définitive (le code l'exige déjà en production). |
| A3 | Faible (affichage) | **Résultats : message contradictoire.** Pour 2025-2026, le haut de la page affiche « Premier semestre — Évaluations en cours », « Deuxième semestre — En attente du jury », « Résultats pas encore disponibles », alors que la fiche officielle annuelle publiée s'affiche juste en dessous. | Peut surprendre le public. | À analyser : probablement l'état par semestre calculé sur les évaluations de cours, alors que la base de démo n'a que des résultats annuels officiels. Ne rien changer avant la démo ; présenter directement la fiche officielle. |
| A4 | Cosmétique | Sélecteur « Année académique » tronqué (« 202… ») sur l'accueil enseignant à 390 px. | Lisibilité sur mobile. | Élargir le champ ou passer le sélecteur sur toute la largeur en mobile. |
| A5 | Cosmétique | CSS mort dans `public/build` (§2.1). | Aucun. | Régénérer le build au prochain commit de livraison. |
| A6 | Information | Build : chunks > 500 ko après minification. | Premier chargement plus lourd sur réseau lent. Non mesuré sur l'infrastructure cible. | Découpage `manualChunks`, hors périmètre ORDRE 03. |

## 7. Préalables pour la démonstration (rappel)

1. **Migrations en attente** sur `database/usk-demo.sqlite` (déjà signalées en ORDRE 01 §12) :
   - `2026_12_01_120000_add_student_department_choice_to_levels`
   - `2026_12_01_130000_secure_user_identity`
   - `2026_12_01_140000_configure_department_orientation`
   - `2026_12_02_090000_attach_professors_to_faculties`

   Appliquées sans erreur sur la copie de recette. **La base originale n'a pas été migrée** : la consigne interdit de la modifier sans autorisation explicite.
2. Port 8000 (A2).
3. `LARAVEL_STORAGE_PATH` dans `.env` (sinon PDF en 503, pièces en 404 : reproduit en §4).

## 8. Phase D — Livraison : réel, local, externe, non testé

| Élément | Statut |
|---|---|
| Page publique, authentification, navigation, tableaux de bord, structure, résultats, PDF, vérification QR (sur le poste), justificatifs, responsive, thèmes, page 404 | **Fonctionnel, constaté en local** sur copie |
| Choix du département | Couvert par PHPUnit et rejoué en ORDRE 02 sur des données préparées. **Non démontrable** sur la base de démo telle quelle (toutes les inscriptions ont un département) |
| Saisie et publication de notes | Couvert par PHPUnit, rejoué en ORDRE 02. **Non rejoué** ici |
| Page hors ligne | Page et service worker servis (200). Coupure réseau réelle vérifiée en ORDRE 02, **non rejouée** |
| Messages d'erreur et chargements | 403, 404 et dialogues de confirmation constatés ; états vides constatés (candidat sans candidature, étudiant non activé, « Aucune séance ce jour ») |
| Emails, OAuth, images et vidéos externes | **Dépendent d'un service externe, non testés** |
| Workers, cron, sauvegardes externes, HTTPS | **Non démontrés.** Ne pas les déclarer opérationnels |

## 9. Non vérifié

- Comportement sans Internet des pages qui chargent des images, cartes ou vidéos externes.
- Téléphone réel, iOS, Firefox, Safari : seuls Edge et le navigateur intégré ont servi.
- Charge, concurrence, performances sur l'infrastructure cible.
- Lecteurs d'écran (l'audit axe-core de l'ORDRE 02 n'a pas été refait).
- Rôles avec plusieurs fonctions cumulées, hormis étudiant + représentant.
- Base originale migrée : seule la copie l'a été.

## 10. Fichiers

Créés dans `docs/finalisation/` :

- `ORDRE_03_RECETTE_FINALE.md` (ce rapport)
- `SCENARIO_DEMONSTRATION.md`
- `ETAT_LIVRAISON.md`

Aucun autre fichier du dépôt n'a été modifié. Bases copiées, stockage copié, scripts de recette et captures : dossier temporaire hors dépôt.
