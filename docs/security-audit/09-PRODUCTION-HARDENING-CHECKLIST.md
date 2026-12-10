# Checklist de durcissement de la production

Chaque ligne se vérifie sur le serveur de production. **Les éléments marqués « preflight » sont déjà bloquants dans le déploiement** (`php artisan app:preflight --production --database --assets --runtime --http`).

## Application (`shared/.env`)

- [ ] `APP_ENV=production` — preflight
- [ ] `APP_DEBUG=false` — preflight
- [ ] `APP_URL=https://<domaine officiel>` — preflight (HTTPS)
- [ ] `APP_KEY` présente, sauvegardée hors ligne séparément des sauvegardes de données — preflight (présence)
- [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` — preflight
- [ ] `SESSION_ENCRYPT` non forcé à `false` (vrai par défaut en production ; `app:preflight` avertit sinon) (SEC-V12)
- [ ] `SESSION_LIFETIME` adapté (120 min par défaut ; 30–60 min recommandé pour le personnel)
- [ ] `LOG_LEVEL=warning` (pas `debug`)
- [ ] `MAIL_MAILER` réel — preflight
- [ ] `QUEUE_CONNECTION=database` + worker PM2 — preflight (avertissement)
- [ ] `USK_DEMO_DATA=false`, `DEMO_ACCOUNTS_PASSWORD` vide, aucun compte `@usk.test` — preflight
- [ ] Aucun compte du personnel avec un mot de passe public connu — preflight
- [ ] `FINANCE_DUAL_CONTROL=true` (SEC-V04, **recommandé**, décision métier)
- [ ] `SECURITY_PIN_ROOT_URL` non défini ou `true` (vrai par défaut en production, SEC-V02)
- [ ] `SECURITY_TRUSTED_HOSTS` : uniquement les domaines additionnels réellement servis
- [ ] `SECURITY_CSP=enforce` ; en cas de doute après une mise à jour, `report-only` temporairement, jamais `off`
- [ ] `SECURITY_HSTS=true` une fois HTTPS stable sur le domaine et tous ses sous-domaines (`includeSubDomains`)
- [ ] `REVERB_SERVER_HOST=127.0.0.1`
- [ ] `php artisan config:cache`, `route:cache`, `view:cache` après chaque changement de `.env`

## Serveur web

- [ ] Serveur par défaut renvoyant 444/400 pour tout hôte inconnu (SEC-V02, 1re barrière)
- [ ] Redirection HTTP → HTTPS ; TLS ≥ 1.2 ; certificat renouvelé automatiquement
- [ ] Racine = `current/public` ; `.env`, `.git`, `storage`, `vendor` non servis
- [ ] Pas d'exécution PHP sous `public/storage` ni dans les répertoires de téléversement
- [ ] `client_max_body_size` cohérent avec `upload_max_filesize`
- [ ] Proxy WebSocket vers `127.0.0.1:8080` pour Reverb
- [ ] `server_tokens off`
- [ ] Si un CDN ou un équilibreur précède nginx : `trustProxies` limité à ses adresses

## PHP

- [ ] `expose_php=Off`, `display_errors=Off`, `log_errors=On`
- [ ] `allow_url_include=Off`
- [ ] Extensions GD et ZIP présentes — preflight
- [ ] OPcache actif, `opcache.validate_timestamps` adapté au déploiement par liens

## Base de données (PostgreSQL)

- [ ] Écoute locale uniquement ; port 5432 fermé au pare-feu
- [ ] Rôle applicatif non superutilisateur, sans `CREATEROLE`/`CREATEDB`
- [ ] `pg_hba.conf` : `scram-sha-256`
- [ ] Sauvegarde `pg_dump -Fc` quotidienne + avant migration, chiffrée, hors site
- [ ] Restauration testée (date du dernier test : ____)

## Système

- [ ] SSH : clé uniquement, `PermitRootLogin no`, `PasswordAuthentication no`
- [ ] Pare-feu : 80, 443, 22 (restreint) ; 8080 et 5432 fermés
- [ ] fail2ban (SSH et, si souhaité, `/app/login`)
- [ ] Mises à jour de sécurité automatiques
- [ ] `shared/.env` en `600`, propriétaire = utilisateur de déploiement
- [ ] PM2 sous l'utilisateur de déploiement, `pm2 startup` configuré
- [ ] Rotation des journaux (`storage/logs`, nginx, PM2)
- [ ] Horloge synchronisée (NTP) : nécessaire aux liens signés et à l'audit

## GitHub

- [x] Actions tierces épinglées par SHA (SEC-V14, lot F)
- [ ] `fingerprint` de la clé d'hôte SSH dans `scp-action` et `ssh-action` (SEC-V14)
- [ ] `permissions: contents: read` dans les workflows
- [ ] Protection de `main` : revue obligatoire, tests verts requis
- [ ] Environnement `production` avec approbation manuelle si souhaité
- [ ] Alertes Dependabot et secret scanning activées
- [ ] Clé SSH de déploiement dédiée, sans phrase de passe partagée ailleurs, droits limités sur le VPS

## Comptes et organisation

- [ ] MFA activée par le super-admin et les administrateurs (journal : `two_factor_enabled`)
- [ ] `SECURITY_MFA_ENFORCE` non forcé à `false` (vrai par défaut en production) ; `SECURITY_MFA_REQUIRED_ROLES` revu (enseignants ?) (SEC-V06)
- [ ] **Avant le premier déploiement de ce code** : `BACKUP_PUBLIC_KEY` dans `shared/.env` (sinon `usk:backup` échoue et le déploiement s'arrête avant les migrations) (SEC-V17)
- [ ] Clés de sauvegarde générées hors du serveur (`usk:backup-keygen`) ; `BACKUP_PUBLIC_KEY` renseignée ; clé secrète en deux exemplaires hors ligne (SEC-V17)
- [ ] Rôle PostgreSQL de sauvegarde en lecture seule ; `pg_dump`/`pg_restore` installés à la version du serveur (SEC-V17)
- [ ] `php artisan usk:backup` puis `usk:backup-check` réussis ; machine distante exécutant `deploy/backup-pull.sh` quotidiennement (clé SSH `rrsync -ro`) ; stockage objet verrouillé (SEC-V17)
- [ ] Premier test de restauration consigné (`usk:backup-open --verify-restore` + `pg_restore` complet) (SEC-V17)
- [ ] `SECURITY_ALERT_EMAILS` renseigné (équipe de sécurité) ; recevoir une alerte de test (SEC-V16)
- [ ] `storage/logs/security-*.log` copié en continu hors du serveur ; fail2ban branché sur ce journal (SEC-V16)
- [ ] `SECURITY_AUDIT_ANCHOR_EMAILS` renseigné (au moins deux responsables, boîtes hors du serveur) ; ancres conservées (SEC-V15)
- [ ] Après la migration : `php artisan usk:audit-verify` → « Journal d’audit intègre » (SEC-V15)
- [ ] Rôle PostgreSQL de l'application **non propriétaire** de `academic_audits` (il ne doit pas pouvoir supprimer les déclencheurs) (SEC-V15)
- [ ] Procédure de perte du téléphone connue de l'exploitation (`usk:two-factor-reset`)
- [ ] Revue trimestrielle des rôles et rattachements facultaires
- [ ] Départs : désactivation le jour même
- [ ] Plan de réponse aux incidents validé, rôles nommés ([08](08-INCIDENT-RESPONSE-PLAN.md))

## Vérification rapide après déploiement

```bash
curl -sI https://<domaine>/ | grep -iE "content-security-policy|strict-transport|permissions-policy|x-powered-by|server"
```

```bash
curl -s -o /dev/null -w "%{http_code}\n" -H "Host: attaquant.example" https://<domaine>/app/login
```

Attendu : CSP avec `nonce-`, HSTS présent, pas de `X-Powered-By` ; la seconde commande renvoie 400 ou 444 (ou une erreur TLS), jamais 200.

## Lot F : outils et antivirus

- [ ] Installer `clamav-daemon` sur le serveur, `freshclam` actif, puis `SECURITY_CLAMAV_SOCKET=unix:///var/run/clamav/clamd.ctl` ; vérifier avec un fichier EICAR qu'un dépôt est refusé (SEC-V18)
- [ ] Vérifier `curl -I https://<domaine>/build/assets/<fichier>.js` : `X-Content-Type-Options: nosniff` présent (SEC-V19) ; sinon l'ajouter dans nginx
- [ ] Rendre obligatoire le workflow `security` avant fusion (protection de branche GitHub)
- [ ] Traiter progressivement la ligne de base Larastan (`phpstan-baseline.neon`) plutôt que l'agrandir
