# État de livraison — USK

**Date :** 4 décembre 2026, veille de la présentation
**Branche :** `feature/usk-finalisation-v1` — commit évalué `da4af8e` (Laravel 12.75.0)
**Détail des contrôles :** `ORDRE_03_RECETTE_FINALE.md`

> **Mise à jour du 4 décembre 2026 (après la recette).** La base de démonstration n'est plus un fichier conservé à part : elle est reconstruite par `php artisan migrate` puis `php artisan db:seed` dans `database/database.sqlite` (voir `README.md` §1). Une base ainsi chargée a été comparée table par table à la copie recettée. Elle contient les mêmes 113 tables et les mêmes données métier ; seuls diffèrent les identifiants aléatoires, les empreintes des PDF générés, et 112 traces et 60 notifications ajoutées par le code du 2 décembre. Les préalables **B1** (migrations en attente) et **B3** (`LARAVEL_STORAGE_PATH`) ne s'appliquent donc plus. **B2** (port 8000) devient : `APP_URL` doit être fixé avant `db:seed`. Les anciens fichiers `usk-demo.sqlite` et `usk-demo-presentation.sqlite` ont été supprimés.

Trois niveaux, à ne pas confondre :

| Niveau | Verdict | En une phrase |
|---|---|---|
| **Prêt pour démonstration** | **OUI, sous réserves** | Les parcours essentiels fonctionnent sur une copie locale de la base de démo, à condition d'appliquer les 4 migrations en attente sur cette copie et de servir l'application sur le port 8000. |
| **Prêt pour recette métier** | **NON, pas encore** | Les données sont fictives ; les règles (seuils, barèmes, décisions de jury) n'ont pas été validées par les services de l'université sur leurs propres cas. |
| **Prêt pour production** | **NON** | Aucun environnement de production n'a été monté ni testé : HTTPS, emails, files d'attente, tâches planifiées, sauvegardes externes, supervision. |

---

## 1. Ce qui est réellement fonctionnel (constaté en local)

Constaté le 4 décembre 2026 sur une **copie** de `database/usk-demo.sqlite` migrée, avec un serveur PHP local, dans Edge sans interface et dans un navigateur réel.

| Domaine | Constat |
|---|---|
| Site public | Accueil, formations, faculté, admission, frais, contact, blog, mentions légales, plan du site : 200. Page 404 dédiée. `sitemap.xml` et `robots.txt` : 200 |
| Authentification | Connexion des 14 rôles, redirection vers le bon espace, déconnexion avec confirmation |
| Navigation entre espaces | Sélecteur d'espace (ex. étudiant ↔ représentation de promotion) |
| Tableaux de bord | Un tableau de bord par fonction ; voir le rapport pour le détail par rôle |
| Structure académique | Pages de structure, facultés, niveaux accessibles aux rôles autorisés, 403 pour les autres |
| Résultats | Fiche officielle 2025-2026 (UE, EC, crédits, décision, recours) ; bulletin et relevé PDF (200, `application/pdf`) |
| Documents PDF | Attestation officielle téléchargée par l'étudiant titulaire, l'administrateur et l'appariteur de la faculté ; refus 403/404 hors périmètre |
| Vérification par QR | Le PDF porte un QR code et un lien ; la page publique `/verifier/document/{référence}` répond 200 pour une référence réelle, 404 « Aucun document trouvé » sinon |
| Justificatifs financiers | File de l'agent financier, téléchargement de la pièce, validation avec motif obligatoire, recalcul du solde ; cloisonnement par faculté (agent de Médecine : 403 sur une pièce de Droit) |
| Permissions | 8 adresses sensibles sondées pour chacun des 14 rôles ; résultats dans le rapport |
| Responsive | Aucun débordement horizontal à 390 px sur l'accueil de chaque rôle ; 1440 px sur 25 pages par rôle |
| Thèmes | Thème sombre appliqué sur l'accueil de chaque rôle ; bascule vérifiée dans le navigateur réel |
| Hors ligne | `/pwa/offline.html` (message clair, « Réessayer ») ; manifeste et service worker servis (200). Le passage effectif hors connexion a été vérifié en ORDRE 02, **pas rejoué** ici |

## 2. Ce qui n'a été testé que sur une base locale

Tout ce qui précède. Aucune fonctionnalité n'a été exercée sur un serveur distant, en HTTPS, avec plusieurs utilisateurs simultanés réels, ni sur la base de démonstration originale (qui n'a pas été modifiée).

## 3. Préalables bloquants pour la démonstration

| # | Préalable | Détail | Décision requise |
|---|---|---|---|
| B1 | **4 migrations en attente** sur `database/usk-demo.sqlite` | `2026_12_01_120000_add_student_department_choice_to_levels`, `2026_12_01_130000_secure_user_identity`, `2026_12_01_140000_configure_department_orientation`, `2026_12_02_090000_attach_professors_to_faculties`. Déjà signalé en ORDRE 01 §12. Appliquées sans erreur sur la copie de recette. | Accord pour migrer **une copie** de la base de démo (recommandé) ou l'original après `php artisan usk:backup` |
| B2 | **Port 8000** | Les PDF archivés contiennent l'adresse `http://127.0.0.1:8000/verifier/document/…` | Servir la démo sur ce port |
| B3 | **`LARAVEL_STORAGE_PATH`** dans `.env` | Sans lui : PDF officiels en 503, pièces en 404 (reproduit en recette) | Déjà présent dans le `.env` local ; à conserver |

## 4. Ce qui dépend d'un service externe

| Service | Usage | État |
|---|---|---|
| Serveur SMTP | Emails (vérification, réinitialisation, notifications) | `MAIL_MAILER=smtp` dans `.env`. **Non testé.** Recette faite avec `MAIL_MAILER=log` |
| Fournisseurs OAuth | Routes `auth/{provider}/redirect` | **Non testé** |
| Images Unsplash, Wikimedia, ui-avatars | Visuels du site et avatars | Chargés depuis Internet. **Comportement hors ligne non testé** |
| Google Maps, YouTube, Vimeo | Carte de contact, vidéos de cours | **Non testé** |

## 5. Services d'exploitation — non démontrés

Ne pas les présenter comme opérationnels.

| Service | Ce qui existe | Ce qui manque |
|---|---|---|
| Files d'attente (workers) | `QUEUE_CONNECTION=database` ; table `jobs` vide | Aucun worker lancé ni supervisé pendant la recette |
| Tâches planifiées (cron) | Planificateur Laravel | Aucune exécution `schedule:run` démontrée |
| Emails | Configuration SMTP | Aucun envoi réel |
| Sauvegardes | Commandes `usk:backup` / `usk:restore` (testées par PHPUnit) | Aucune copie externe, aucune rotation, aucune restauration réelle démontrée |
| HTTPS / domaine | `DocumentPdf` exige une adresse `https://` en production | Aucun certificat ni domaine testé |
| Supervision, journaux centralisés | Journal fichier `storage/logs` | Rien de plus |

## 6. Ce qui manque pour une recette métier

1. Validation par les services (scolarité, finances, facultés) des règles en place : seuil d'activation de 30 %, barèmes, règles de résultats, décisions de jury.
2. Jeu de données représentatif fourni par l'université (anonymisé), à la place des données fictives.
3. Modèles officiels des documents (attestation, carte, bulletin, relevé) validés : les modèles actuels sont des spécimens « fictifs ».
4. Démonstration du choix de département sur des données prévues pour cela (dans la base de démo, toutes les inscriptions en ont déjà un).
5. Rejouer les écritures enseignant (saisie et publication de notes) avec les utilisateurs réels.

## 7. Ce qui manque pour la production

Tout le §5, plus : environnement serveur cible, base de données de production et sa stratégie de migration, gestion des secrets, comptes réels, politique de mots de passe en usage réel, plan de reprise, tests de charge sur l'environnement cible, conformité des données personnelles, et la décision de fusion de la branche (aucun push ni merge effectué à ce jour).
