#!/usr/bin/env bash
# Depuis le dossier de main contenant artisan, sous le compte PHP du sous-domaine.
set +x
set -euo pipefail
umask 022
fail() { printf 'Installation interrompue. %s\n' "$*" >&2; exit 1; }

# Exécuter avec bash depuis la racine du projet, en SSH/cPanel.
# Options : PHP_BIN, NODE_BIN, COMPOSER_BIN, USK_SITE_URL, USK_SKIP_BUILD=1, USK_REPLACE_ENV=1.
site="${USK_SITE_URL:-https://usk.axumindustries.com}"
export USK_SITE_URL="$site"
[[ "$site" == https://* && "$site" != *[[:space:]]* ]] || fail 'USK_SITE_URL doit être une URL HTTPS sans espaces.'
trap 'code=$?; printf "Échec à la ligne %s (code %s). Corrigez le problème puis relancez le script.\n" "$LINENO" "$code" >&2; exit "$code"' ERR

# Un binaire explicite a priorité ; sinon conserver PHP CLI s’il convient.
php_bin="${PHP_BIN:-}"
if [[ -z "$php_bin" ]]; then
    for candidate in "$(command -v php || true)" /opt/alt/php83/usr/bin/php /opt/alt/php82/usr/bin/php; do
        if [[ -x "$candidate" ]] && "$candidate" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'; then
            php_bin="$candidate"; break
        fi
    done
fi
[[ -x "$php_bin" ]] || fail 'PHP >= 8.2 introuvable. Définissez PHP_BIN=/opt/alt/php83/usr/bin/php.'
"$php_bin" -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || fail 'PHP 8.2 minimum requis.'
export PATH="$(dirname "$php_bin"):$PATH"
php() { "$php_bin" "$@"; }
export COMPOSER_MEMORY_LIMIT="${COMPOSER_MEMORY_LIMIT:-1G}"

repo=$(pwd -P)
state="$HOME/.usk-demo-axumindustries"
# Cet état contient les identifiants et la base SQLite : hors du dossier public.
profile="$state/usk_qa_e2e-hebergement"
export USK_QA_FINAL_ROOT="$profile"
simulation='docs/qa-e2e-final/scripts/university.php'
[[ -f artisan && -f .env.example && -f composer.lock ]] || fail 'Lancez ce fichier à la racine du projet Laravel complet (artisan, .env.example, composer.lock).'
[[ -f "$simulation" && -f database/seeders/RecetteV2/RecipeDatabase.php ]] || fail 'Générateur de démo absent : il faut docs/qa-e2e-final/scripts/university.php et database/seeders/RecetteV2/RecipeDatabase.php depuis la branche contenant la recette. Le script seul ne peut pas les remplacer.'
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
[[ -w storage && -w bootstrap/cache ]] || fail 'storage et bootstrap/cache doivent être accessibles en écriture au compte cPanel.' 
[[ ! -L .env && ! -L "$state" ]] || fail 'Utilisez le clone neuf dédié au sous-domaine.'
replace_env=0
if [[ -e .env ]] && ! cmp -s .env .env.example && ! cmp -s .env "$state/site.env"; then
    [[ "${USK_REPLACE_ENV:-0}" == 1 ]] || fail 'Un .env personnalisé existe déjà. Pour convertir ce site en démo avec sauvegarde, relancez avec USK_REPLACE_ENV=1 bash installer-demo-usk-o2switch.sh.'
    [[ -f .env ]] || fail '.env doit être un fichier ordinaire.'
    replace_env=1
fi
if [[ ! -e "$state" ]]; then
    mkdir -m 700 "$state"
    printf '%s\n' "$repo" > "$state/projet"
fi
chmod 700 "$state"
[[ -f "$state/projet" && "$(cat "$state/projet")" == "$repo" ]] || fail 'Ce compte héberge déjà une installation de démo dans un autre dossier.'
if command -v flock >/dev/null; then
    exec 9>"$state/installation.lock"
    flock -n 9 || fail 'Une installation est déjà en cours.'
else
    mkdir "$state/installation.lock.d" 2>/dev/null || fail "Installation verrouillée. Si aucune installation ne tourne, supprimez $state/installation.lock.d puis relancez."
    trap 'rmdir "$state/installation.lock.d" 2>/dev/null || true' EXIT
fi
if [[ -f "$state/termine" ]]; then
    cmp -s .env "$state/site.env" || fail 'La configuration de la démo a changé.'
    printf 'Démo déjà installée. %s/app/login\n' "$site"
    exit 0
fi
[[ "$replace_env" == 1 || ! -f bootstrap/cache/config.php ]] || cmp -s .env "$state/site.env" || fail 'Cette copie possède déjà une configuration Laravel active.'
if [[ ! -f "$state/en-cours" ]]; then
    [[ ! -e "$profile" && ! -L "$profile" ]] || fail 'Un autre profil existe déjà.'
    for dir in storage/app/private storage/app/public; do
        [[ ! -L "$dir" ]] || fail "Le stockage $dir est partagé."
        if [[ -d "$dir" && -n "$(find "$dir" -mindepth 1 ! -name .gitignore -print -quit)" ]]; then
            fail "Des fichiers existent déjà dans $dir. Utilisez une copie neuve."
        fi
    done
    touch "$state/en-cours"
fi
[[ ! -L storage && ! -L storage/app ]] || fail 'Le stockage doit appartenir au clone dédié.'
if [[ -L public/storage ]]; then
    [[ "$(readlink -f public/storage)" == "$(readlink -f storage/app/public)" ]] || fail 'public/storage pointe vers un autre site.'
elif [[ -e public/storage ]]; then
    fail 'public/storage existe déjà sous forme de dossier ou de fichier.'
fi

# Sauvegarder hors du webroot avant de remplacer une configuration existante.
# Les contrôles de stockage ci-dessus restent obligatoires pour éviter de mélanger deux sites.
if [[ "$replace_env" == 1 ]]; then
    backup=$(mktemp -d "$state/sauvegarde-env.XXXXXXXX")
    chmod 700 "$backup"
    cp .env "$backup/site.env"
    chmod 600 "$backup/site.env"
    if [[ -f bootstrap/cache/config.php ]]; then
        cp bootstrap/cache/config.php "$backup/config.php"
        chmod 600 "$backup/config.php"
        rm -- bootstrap/cache/config.php
    fi
    cp .env.example .env
    chmod 600 .env
    printf 'Configuration précédente sauvegardée dans %s\n' "$backup"
fi

php -r 'foreach (["pdo_sqlite","gd","zip","mbstring","dom","xml","curl","fileinfo","openssl"] as $e) if (!extension_loaded($e)) {fwrite(STDERR, "Extension PHP absente : $e. Activez-la dans le sélecteur PHP cPanel pour cette version.\n"); exit(1);}'
printf 'PHP utilisé : %s\n' "$php_bin"
composer_bin="${COMPOSER_BIN:-$(command -v composer || true)}"
[[ -f "$composer_bin" ]] || fail 'Composer absent : indiquez COMPOSER_BIN=/chemin/composer.phar.'
# Exécuter Composer avec le même PHP que Laravel, y compris ses scripts @php.
php "$composer_bin" --version
if [[ ! -f "$state/dependances" || ! -f vendor/autoload.php ]]; then
    # La recette utilise éventuellement Faker : conserver les dépendances dev.
    php "$composer_bin" install --no-interaction --prefer-dist --no-scripts
    touch "$state/dependances"
fi
php "$composer_bin" check-platform-reqs
php artisan package:discover --ansi

if [[ "${USK_SKIP_BUILD:-0}" != 1 ]]; then
    node_bin="${NODE_BIN:-$(command -v node || true)}"
    if [[ -z "${NODE_BIN:-}" ]] && { [[ ! -x "$node_bin" ]] || ! "$node_bin" -e 'process.exit(Number(process.versions.node.split(".")[0]) >= 20 ? 0 : 1)'; }; then
        for candidate in /opt/alt/alt-nodejs22/root/usr/bin/node /opt/alt/alt-nodejs20/root/usr/bin/node; do
            if [[ -x "$candidate" ]]; then node_bin="$candidate"; break; fi
        done
    fi
    [[ -x "$node_bin" ]] || fail 'Node absent. Activez Node 20/22 via cPanel ou transférez public/build puis utilisez USK_SKIP_BUILD=1.'
    export PATH="$(dirname "$node_bin"):$PATH"
    node -e 'process.exit(Number(process.versions.node.split(".")[0]) >= 20 ? 0 : 1)' || fail 'Utilisez Node 20 ou supérieur.'
    command -v npm >/dev/null || fail 'npm absent du PATH de Node.'
    if [[ ! -f "$state/compilation" || ! -f public/build/manifest.json ]]; then
        npm ci --include=dev --no-audit --no-fund
    fi
else
    [[ -f public/build/manifest.json ]] || fail 'Transférez le dossier public/build compilé avant USK_SKIP_BUILD=1.'
fi

if [[ ! -f "$profile/final-qa.json" ]]; then
    [[ -t 0 ]] || fail 'Saisissez le mot de passe depuis un terminal interactif.'
    IFS= read -r -s -p 'Mot de passe commun du guide USK : ' pass
    printf '\n'
    [[ -n "$pass" ]] || fail 'Mot de passe vide.'
    printf '%s' "$pass" | php -r '
        require "vendor/autoload.php";
        $root = getenv("USK_QA_FINAL_ROOT");
        umask(0077);
        Database\Seeders\RecetteV2\RecipeDatabase::initialize($root);
        $profile = Database\Seeders\RecetteV2\RecipeDatabase::profile($root);
        $pass = stream_get_contents(STDIN);
        $json = json_encode(["token" => $profile["token"], "password" => $pass], JSON_THROW_ON_ERROR);
        $file = tempnam($root,".identifiants-");
        if (!$file || file_put_contents($file,$json) !== strlen($json) || !rename($file,$root."/final-qa.json")) { exit(1); }'
    unset pass
fi
if [[ ! -f "$state/prete" ]]; then
    APP_ENV=local php -d memory_limit=1G "$simulation" simulate
    APP_ENV=local php -d memory_limit=1G "$simulation" verify
    mkdir -p storage/app/{private,public}
    cp -R "$profile/storage/app/private/." storage/app/private/
    cp -R "$profile/storage/app/public/." storage/app/public/
    chmod -R a+rX storage/app/public
    touch "$state/prete"
fi

if [[ ! -f "$state/site.env" ]]; then
    php -r '
        require "vendor/autoload.php";
        $p = Database\Seeders\RecetteV2\RecipeDatabase::profile(getenv("USK_QA_FINAL_ROOT"));
        $settings = [
            "APP_NAME"=>"USK Démonstration", "APP_ENV"=>"staging", "APP_DEBUG"=>"false",
            "APP_URL"=>getenv("USK_SITE_URL"), "APP_KEY"=>$p["app_key"],
            "APP_LOCALE"=>"fr","APP_FALLBACK_LOCALE"=>"fr","DB_CONNECTION"=>"sqlite",
            "DB_DATABASE"=>$p["database"],"DB_URL"=>"","DB_FOREIGN_KEYS"=>"true",
            "FILESYSTEM_DISK"=>"local","SESSION_DRIVER"=>"database","SESSION_COOKIE"=>"usk_demo_session",
            "SESSION_SECURE_COOKIE"=>"true","QUEUE_CONNECTION"=>"sync","CACHE_STORE"=>"file",
            "MAIL_MAILER"=>"log","MAIL_FROM_ADDRESS"=>"noreply@usk.test","ADMISSIONS_NOTIFICATION_EMAIL"=>"admissions@usk.test",
            "SEO_INDEXABLE"=>"false","VITE_USE_BUILD"=>"true"
        ];
        foreach ($settings as $k=>$v) echo $k, "=", "\"", addcslashes($v,"\\\"\$"), "\"", PHP_EOL;
    ' > "$state/site.env.tmp"
    chmod 600 "$state/site.env.tmp"
    mv "$state/site.env.tmp" "$state/site.env"
fi
tmpenv=$(mktemp "$repo/.env.demo.XXXXXX")
trap 'if [[ -e "$tmpenv" ]]; then rm -f -- "$tmpenv"; fi; if ! command -v flock >/dev/null; then rmdir "$state/installation.lock.d" 2>/dev/null || true; fi' EXIT
cp "$state/site.env" "$tmpenv"
chmod 600 "$tmpenv"
[[ ! -e .env ]] || cmp -s .env .env.example || cmp -s .env "$state/site.env" || fail 'Le .env a changé pendant la préparation.'
mv -T "$tmpenv" .env

php artisan config:clear
php artisan package:discover --ansi
if [[ "${USK_SKIP_BUILD:-0}" != 1 && ( ! -f "$state/compilation" || ! -f public/build/manifest.json ) ]]; then
    npm run build
    touch "$state/compilation"
fi
if [[ ! -L public/storage ]]; then php artisan storage:link; fi
php artisan config:cache
php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $expected = Database\Seeders\RecetteV2\RecipeDatabase::profile(getenv("USK_QA_FINAL_ROOT"));
    $db = Illuminate\Support\Facades\DB::connection();
    if ($db->getDriverName() !== "sqlite" || realpath($db->getDatabaseName()) !== $expected["database"]
        || config("app.url") !== getenv("USK_SITE_URL") || config("mail.default") !== "log") {
        fwrite(STDERR, "La configuration active ne correspond pas à la démo. Vérifiez les variables du serveur.\n"); exit(1);
    }
    $credentials = json_decode(file_get_contents(getenv("USK_QA_FINAL_ROOT")."/final-qa.json"),true,512,JSON_THROW_ON_ERROR);
    $hash = $db->table("users")->where("email","rectorat@usk.test")->value("password");
    if (!is_string($hash) || !password_verify($credentials["password"],$hash)) exit(1);
'
php artisan app:preflight --database --assets --runtime
touch "$state/termine"
printf '\nDémo installée. Ouvrez %s/app/login et utilisez les identifiants du guide.\n' "$site"
