# Sécurité de l'infrastructure

Périmètre inspecté : ce que contient le dépôt (workflows GitHub Actions, `deploy/ecosystem.config.cjs`, `config/*.php`, `.env.example`, commande `app:preflight`, commandes de sauvegarde). **Le serveur de production n'a pas été consulté ni modifié** (règle 4) : nginx/Apache, PHP-FPM, PostgreSQL, pare-feu et SSH sont traités comme des exigences à vérifier sur place, pas comme des constats.

## 1. Chaîne de déploiement (`.github/workflows/deploy.yml`)

| Point | Constat | Appréciation |
| --- | --- | --- |
| Déclenchement | Le job de déploiement dépend de `tests.yml` (suite complète) | Bon : pas de mise en production sur tests rouges. |
| Secrets | Hôte, port, utilisateur, clé SSH et chemin dans `secrets.*` ; aucun secret en clair dans le dépôt | Bon. |
| `.env` | Lié depuis `shared/.env`, jamais copié dans l'artefact ; `test -f` bloque si absent | Bon. |
| Contrôles avant bascule | `app:preflight --production` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en HTTPS, cookies `Secure`/`HttpOnly`/`SameSite`, courrier réel, migrations appliquées, administrateur présent, **aucun compte `@usk.test`**, **aucun compte du personnel avec le mot de passe `password`** | Très bon : la plupart des erreurs de configuration classiques bloquent le déploiement. |
| Bascule | Lien symbolique atomique `current`, retour automatique à la release précédente si le contrôle HTTP échoue | Bon. |
| Migrations | `migrate --force` **avant** la bascule, **précédé de `usk:backup`** (lot D, `set -e`) | Une sauvegarde en échec arrête le déploiement avant toute migration : `BACKUP_PUBLIC_KEY` doit être dans `shared/.env` avant le premier déploiement. |
| Actions tierces | `appleboy/scp-action@v0.1.7`, `appleboy/ssh-action@v1.1.0`, `shivammathur/setup-php@v2` épinglées par **étiquette** | SEC-V14 : une étiquette peut être déplacée par le mainteneur ; ces actions reçoivent la clé SSH de production. Épingler par SHA de commit. |
| Clé d'hôte SSH | Pas de paramètre `fingerprint` | SEC-V14 : sans empreinte, une interception DNS/réseau pourrait recevoir la release. Renseigner `fingerprint`. |
| Permissions du `GITHUB_TOKEN` | À vérifier : déclarer `permissions: contents: read` au niveau du workflow | Recommandation. |

## 2. Processus permanents (PM2)

- `usk-queue` : `queue:work --tries=3 --timeout=120`, journaux dans `storage/logs`.
- `usk-reverb` : `reverb:start --host=127.0.0.1 --port=8080` — **lié à la boucle locale**, exposé uniquement par le proxy inverse en `wss://`. Bon. Le défaut de `config/reverb.php` est `0.0.0.0` : en dehors de PM2, garder `REVERB_SERVER_HOST=127.0.0.1` (c'est la valeur de `.env.example`).
- Le planificateur (`schedule:run`) a un battement de cœur (`usk:scheduler-heartbeat`) contrôlé par le preflight `--runtime`.
- Les processus tournent sous l'utilisateur de déploiement ; ne jamais les lancer en `root`.

Depuis l'incident traité dans `38cff562`, un Reverb injoignable ne bloque plus les opérations métier (la diffusion échoue silencieusement et est journalisée). C'est le comportement souhaité du point de vue disponibilité.

## 3. Application (corrections livrées)

| Mesure | Fichier | Effet en production |
| --- | --- | --- |
| Racine d'URL forcée | `app/Http/Middleware/PinApplicationUrl.php`, `config/security.php` (`pin_root_url`, vrai par défaut si `APP_ENV=production`) | Tous les liens absolus (réinitialisation, vérification, invitations, QR) utilisent `APP_URL`, quel que soit l'en-tête `Host`. |
| Hôtes de confiance | `bootstrap/app.php` → `trustHosts()` | Hors local/tests, une requête dont l'hôte n'est pas `APP_URL` (ou un sous-domaine, ou `SECURITY_TRUSTED_HOSTS`) reçoit 400. |
| En-têtes | `app/Http/Middleware/SecurityHeaders.php` | CSP à nonce, HSTS (HTTPS uniquement), Permissions-Policy, COOP, suppression de `X-Powered-By`. |

Le middleware `trustHosts` est une deuxième barrière : **la première doit être le serveur web** (§4).

## 4. Exigences serveur à vérifier sur place

Non vérifiables depuis le dépôt ; chacune est reprise dans la [checklist](09-PRODUCTION-HARDENING-CHECKLIST.md).

1. **Serveur web** : un `server` par défaut qui répond 444/400 aux hôtes inconnus ; le vhost USK ne répond qu'au domaine officiel. Redirection HTTP → HTTPS. TLS 1.2 minimum.
2. **Racine web** = `current/public` uniquement ; `.env`, `storage/`, `vendor/`, `.git` inaccessibles. Refuser l'exécution PHP hors de `public/index.php` (notamment sous `public/storage`).
3. **PHP** : `expose_php=Off`, `display_errors=Off`, `allow_url_include=Off`, `upload_max_filesize`/`post_max_size` cohérents avec les limites de l'application, `open_basedir` si possible, OPcache actif.
4. **Proxy Reverb** : `location /app` et `/apps` vers `127.0.0.1:8080` avec en-têtes `Upgrade` ; le port 8080 fermé au pare-feu.
5. **PostgreSQL** : écoute sur `127.0.0.1` ou socket ; rôle applicatif propriétaire de sa base seulement, **pas superutilisateur**, pas de `CREATEROLE` ; `pg_hba.conf` en `scram-sha-256` ; port 5432 fermé.
6. **Système** : SSH par clé uniquement (`PasswordAuthentication no`, `PermitRootLogin no`), fail2ban ou équivalent, pare-feu n'ouvrant que 22 (restreint si possible), 80 et 443 ; mises à jour de sécurité automatiques.
7. **Droits fichiers** : `shared/.env` en `600` (propriétaire = utilisateur de déploiement) ; `storage` et `bootstrap/cache` en écriture pour PHP-FPM, le reste du code en lecture seule.
8. **Proxys de confiance** : si un CDN ou un équilibreur précède nginx, configurer `trustProxies` avec ses seules adresses ; sinon l'IP vue par la limitation de débit et les journaux serait celle du proxy.

## 5. Sauvegardes

- **Depuis le lot D** : `usk:backup` sauvegarde SQLite **et PostgreSQL** (`pg_dump -Fc`, mot de passe passé par l'environnement, dump relu par `pg_restore --list`) avec `storage/app/private` et `storage/app/public`, sous manifeste SHA-256, puis **chiffre** l'ensemble avec la clé publique `BACKUP_PUBLIC_KEY` (libsodium). Le serveur ne peut pas relire ses sauvegardes ; en production, sans clé, la sauvegarde échoue et alerte. Planifiée à 02:00 ; `usk:backup-check` (08:00) alerte si la dernière a plus de 26 h ou une empreinte incorrecte.
- **Hors site** : `deploy/backup-pull.sh`, exécuté depuis une **autre machine** avec une clé SSH en lecture seule (`rrsync -ro`), récupère les archives sans jamais remplacer ni supprimer une copie, vérifie les empreintes, puis copie facultativement vers un stockage objet **verrouillé** (`rclone`, object lock). Un serveur compromis ne peut pas effacer ces copies.
- **Restauration** : sur machine isolée, `usk:backup-open <archive> <dossier neuf> --key-file=<clé secrète> --verify-restore` (SQLite : restauration complète vérifiée ; PostgreSQL : dump lu, puis `pg_restore` dans une base vide).
- Reste à faire côté hébergement : générer les clés (`usk:backup-keygen`), installer la machine de récupération, choisir le stockage verrouillé et sa rétention, et consigner un test de restauration **mensuel**.
  - La clé `APP_KEY` est nécessaire pour relire les champs chiffrés et valider les signatures : la conserver hors ligne, séparément des sauvegardes.

## 6. Journalisation et supervision

- Journal d'audit applicatif (`Audit::record`) pour les opérations sensibles (finances, rôles, règles académiques, comptes) ; conserver et ne jamais purger sans politique écrite.
- `LOG_LEVEL=debug` dans `.env.example` : en production, `warning` ou `error` pour éviter de journaliser des données personnelles.
- `academic_audits` ne stocke pas l'adresse IP : conserver les journaux nginx assez longtemps (90 jours recommandé) pour retrouver l'origine d'une action.
- `ObserveHttp` est le premier middleware de la pile. Centraliser `storage/logs` (rotation `daily`, 14 jours minimum) et alerter sur les 5xx, les 429 en rafale et les échecs du preflight.

## 7. Dépendances

- `composer audit` : `nesbot/carbon` mis à jour en 3.15.2 (SEC-V10), plus aucun avis. Analyses automatiques (Gitleaks, Trivy, Semgrep, Larastan, audits de dépendances) dans `.github/workflows/security.yml` : voir le document 11, lot F.
- `npm audit --omit=dev` (10/12/2026) : **0 vulnérabilité** dans les dépendances livrées. `npm audit` complet : 1 LOW dans `minimatch` 11.0.x, dépendance de développement de `@typescript-eslint` (outil de lint, jamais déployé). `npm audit fix` la corrige ; non appliqué ici pour ne pas modifier le lockfile pendant l'audit.
- `dompdf/dompdf 3.1.6` : l'option `isRemoteEnabled` n'est activée nulle part (pas de chargement de ressources distantes lors de la génération des PDF).
