# Université Simon Kimbangu

Plateforme Laravel 12 / React 19 (Inertia). Base de livraison : SQLite ; PostgreSQL et MySQL restent pris en charge.

[Guide d’utilisation](docs/Guide-utilisation-USK.docx) · [Finalisation ORDRE 01](docs/finalisation/ORDRE_01_FINALISATION.md)

Trois usages distincts, à ne jamais mélanger : **démonstration locale**, **installation institutionnelle**, **production**.

## 1. Démonstration locale (données fictives)

La base de démonstration n’est pas versionnée : elle est **reconstruite par les seeders**. Après un `git pull`, ces commandes donnent exactement les données du [guide de démonstration](docs/finalisation/Guide-demonstration-USK.pdf) (université, 2 facultés — Droit et Santé publique —, chacune avec une Licence L1-L3 puis un Master M1-M2 ; environ 60 comptes `@usk.test` ; candidatures, inscriptions, paiements, résultats, documents officiels).

```powershell
composer install
npm ci
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite
php artisan migrate
php artisan db:seed
php artisan storage:link
npm run build
php artisan serve
```

Aucun réglage de chemin n’est nécessaire : avec `DB_CONNECTION=sqlite` et `DB_DATABASE` absent, la base est `database/database.sqlite` et les pièces générées vont dans `storage/app`. Le chargement dure environ une minute.

- **`APP_URL` avant `db:seed`** : les PDF officiels portent un QR code vers `APP_URL/verifier/document/…`, figé au moment du chargement. En local, gardez `http://127.0.0.1:8000` et servez sur ce port ; en ligne, mettez l’adresse du site **avant** de lancer `db:seed`.
- **Repartir de zéro** (après une démonstration qui a validé un justificatif, par exemple) : arrêtez le serveur, supprimez `database/database.sqlite`, recréez-le vide, puis `php artisan migrate` et `php artisan db:seed`. `db:seed` refuse une base qui contient déjà des données ; `migrate:fresh` n’est jamais nécessaire.

Les comptes fictifs `…@usk.test` utilisent `DEMO_ACCOUNTS_PASSWORD`, ou `password` si la variable est vide.

### Comptes de démonstration

En local, tous les comptes ont le mot de passe `password`. La page de connexion les liste dans l’encadré repliable **« Comptes de démonstration »** : un clic remplit le formulaire. Sur un site de démonstration en ligne, le mot de passe (`DEMO_ACCOUNTS_PASSWORD`) n’est jamais affiché ni écrit dans un document.

Les années : 2025-2026 est clôturée (résultats publiés), 2026-2027 est en cours. En L1 et L2, les étudiants suivent le tronc commun de la faculté ; le département est choisi en L3 (« L3 Droit · Droit public »). Après la L3, l’étudiant passe en M1 du Master.

| Identifiant | Mot de passe | Fonction | Scénario | À montrer |
|---|---|---|---|---|
| `plateforme@usk.test` | `password` | Super administrateur | Plateforme | Réglages, comptes, journal |
| `admin@usk.test` | `password` | Administrateur | Établissement | Structure, année, campagnes, guide de démarrage |
| `rectorat@usk.test` | `password` | Recteur | Lecture | Indicateurs de l’université |
| `academique@usk.test` | `password` | Secrétaire général académique | Programmes | Résultats, documents officiels |
| `dean.dr@usk.test` | `password` | Doyen (Droit) | Jury | Approuver le règlement, publier les résultats |
| `vice-dean.dr@usk.test` | `password` | Vice-doyen (Droit) | Règlements | Règle de passage 60 / 45 crédits (Résultats › Maquettes et règlements) |
| `admissions-officer.dr@usk.test` | `password` | Chargé des admissions | Candidatures | Admettre `candidat.attente` |
| `registrar.dr@usk.test` | `password` | Appariteur | Dossiers | Cartes, attestations |
| `finance-officer.dr@usk.test` | `password` | Agent financier | Caisse | Valider le justificatif de `etudiant.justificatif` |
| `professeur.dpu@usk.test` | `password` | Enseignant | Cours de L1 Droit | Présences, travaux, notes |
| `candidat@usk.test` | `password` | Candidat | Aucune demande | Faire une candidature |
| `candidat.attente@usk.test` | `password` | Candidat | Demande envoyée | Suivi « en attente » |
| `candidat.admis@usk.test` | `password` | Candidat admis | Admis en L1 Droit | Frais à payer |
| `candidat.refuse@usk.test` | `password` | Candidat | Refusé | Motif du refus |
| `etudiant.paye@usk.test` | `password` | Étudiant, délégué | L2 Droit, tout payé | Tronc commun, solde à zéro |
| `etudiant.partiel@usk.test` | `password` | Étudiant | L2 Droit | Paiement partiel |
| `etudiant.dette@usk.test` | `password` | Étudiant | Redouble la L2 | Dette : rien payé |
| `etudiant.justificatif@usk.test` | `password` | Étudiant | L3 Droit privé | Justificatif « En attente » |
| `etudiant.rejete@usk.test` | `password` | Étudiant | L3 Droit public | Justificatif « Rejeté » avec motif, renvoi |
| `etudiant.l3@usk.test` | `password` | Étudiant | L3 Droit public | Département choisi en L3 |
| `etudiant.echec@usk.test` | `password` | Étudiant | Ajourné | Redouble la L1, recours rejeté |
| `etudiant.rattrapage@usk.test` | `password` | Étudiant | Rattrapage | Épreuve de rattrapage notée |
| `etudiant.reussi@usk.test` | `password` | Étudiant | Licence réussie | Inscrit en M1 Droit |
| `etudiant.m2@usk.test` | `password` | Étudiant, délégué | M2 Droit privé | Master, tout payé |

Les mêmes fonctions existent pour la Faculté de Santé publique (`dean.sp`, `finance-officer.sp`, `professeur.epi`… et `etudiant.spl.01` à `etudiant.spl.11`, `etudiant.spm.01` et `.02`). En environnement `production`, le chargement est refusé, sauf site public de démonstration déclaré (`USK_DEMO_DATA=true` et un mot de passe d’au moins 12 caractères).

## 2. Installation institutionnelle (aucune donnée fictive)

```powershell
php artisan migrate --force
php artisan usk:install --email=<adresse> --last-name=<nom> --first-name=<prénom> --platform-email=<adresse> --platform-last-name=<nom> --platform-first-name=<prénom>
```

La commande crée les rôles et les droits, puis le premier administrateur institutionnel et le responsable de plateforme. Aucun mot de passe n’est fixé : chaque titulaire reçoit un lien personnel. `--show-links` affiche ces liens si le courrier n’est pas encore configuré. La commande peut être relancée : elle n’ajoute jamais un second administrateur. Les autres comptes se créent ensuite dans **Administration › Comptes institutionnels**.

Ordre de paramétrage : université, facultés, départements, niveaux et programmes, maquettes, année académique, tarifs, campagne d’admission, règlement des résultats.

## 3. Production

```powershell
php artisan app:preflight --production --database --assets --runtime
```

Le contrôle refuse notamment : `APP_ENV`/`APP_DEBUG` incorrects, HTTPS absent, cache volatil, courrier non distribué, lien `public/storage` absent, migrations en attente, absence d’administrateur, comptes `@usk.test` et mot de passe public connu.

Processus permanents :

```powershell
php artisan queue:work --tries=3 --timeout=120
```

```powershell
php artisan schedule:run
```

(la seconde commande chaque minute, par cron).

Temps réel (mise à jour des pages sans rechargement) :

```powershell
php artisan reverb:start
```

Configuration, Supervisor et Nginx : [Temps réel avec Laravel Reverb](docs/production-readiness/23-temps-reel-reverb.md). Sans Reverb, l’application fonctionne et se rafraîchit toutes les 30 secondes.

## Sauvegarder et restaurer (SQLite)

```powershell
php artisan usk:backup
```

Copie cohérente à chaud de la base, des fichiers privés et publics, avec empreintes et contrôle d’intégrité, dans `storage/app/backups` (`--to=` pour un autre support). Copiez les sauvegardes hors du serveur.

```powershell
php artisan usk:restore <dossier-de-sauvegarde> <dossier-neuf>
```

La restauration vérifie les empreintes et le contenu, et n’écrase jamais une base. Pour la mise en service : arrêter l’application, pointer `DB_DATABASE` vers la base restaurée, replacer `files/private` et `files/public` dans `storage/app`, puis `php artisan config:clear`. Conservez `APP_KEY` : sans elle, les données chiffrées sont illisibles. Pour PostgreSQL ou MySQL, voir [Sauvegardes et restauration](docs/production-readiness/17-sauvegardes-restauration.md).

## Vérifier le code

```powershell
php artisan test
npm run test:frontend
npm run types
npm run lint:check
npm run build
```
