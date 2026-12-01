# Université Simon Kimbangu

Plateforme Laravel 12 / React 19 (Inertia). Base de livraison : SQLite ; PostgreSQL et MySQL restent pris en charge.

[Guide d’utilisation](docs/Guide-utilisation-USK.docx) · [Finalisation ORDRE 01](docs/finalisation/ORDRE_01_FINALISATION.md)

Trois usages distincts, à ne jamais mélanger : **démonstration locale**, **installation institutionnelle**, **production**.

## 1. Démonstration locale (données fictives)

Utilisez toujours un fichier SQLite réservé à la démonstration.

```powershell
composer install
npm ci
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/usk-demo.sqlite
```

Dans `.env` : `DB_CONNECTION=sqlite`, `DB_DATABASE=<chemin absolu>/database/usk-demo.sqlite`, `LARAVEL_STORAGE_PATH=<chemin absolu>/storage/app/usk-demo`.

```powershell
php artisan config:clear
php artisan migrate
php artisan db:seed
php artisan storage:link
npm run build
php artisan serve
```

`db:seed` refuse une base qui contient déjà des données et ne modifie pas une démonstration déjà chargée. Pour repartir de zéro, créez un **nouveau fichier** SQLite et changez `DB_DATABASE` : `migrate:fresh` efface toutes les tables de la base configurée et n’est jamais nécessaire.

Les comptes fictifs `…@usk.test` utilisent `DEMO_ACCOUNTS_PASSWORD`, ou `password` si la variable est vide. En environnement `production`, le chargement est refusé, sauf site public de démonstration déclaré (`USK_DEMO_DATA=true` et un mot de passe d’au moins 12 caractères).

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
