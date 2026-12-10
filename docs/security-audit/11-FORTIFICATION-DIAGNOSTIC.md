# Diagnostic de fortification (niveau « plateforme bancaire »)

Date : 10/12/2026. Diagnostic **sans modification du code** : chaque constat renvoie à ce qui a été lu ou exécuté. Les remédiations sont proposées, pas appliquées.

Objectif fixé par l'établissement : **zéro vulnérabilité critique ou élevée connue et vérifiée**, avec des mécanismes capables de **détecter et contenir** une compromission.

## Synthèse

| # | Protection exigée | État constaté | Écart | Priorité |
| --- | --- | --- | --- | --- |
| 1 | MFA obligatoire pour les administrateurs | MFA TOTP implémentée et testée ; obligation **désactivée par défaut** | L'obligation n'est pas encore en vigueur ; pas de revalidation avant les opérations sensibles | **P1** |
| 2 | Surveillance et détection d'intrusion | Dernière connexion (date, IP) conservée ; journal d'audit métier ; log HTTP limité aux 5xx et requêtes lentes | Échecs de connexion, 403, verrouillages et changements de rôle **non signalés** ; **aucune alerte** | **P1** |
| 3 | Protection des données | Stockage privé servi sous contrôle, liens signés, secret MFA chiffré, CSP/HSTS | Sessions non chiffrées ; pièces justificatives non chiffrées au repos ; TLS et chiffrement disque non vérifiables depuis le dépôt | P2 |
| 4 | Journal d'audit inviolable | 142 types d'actions tracées (notes, paiements, inscriptions, comptes, règles) ; aucune modification ni suppression par le code ; pas d'écran d'édition | **Inviolable par convention seulement** : un accès base ou serveur peut modifier ou effacer sans trace ; pas d'IP | **P1** |
| 5 | Sauvegardes et restauration | `usk:backup` : SQLite uniquement, intégrité SHA-256, stockée sur le même serveur, non chiffrée, non planifiée | **Rien pour PostgreSQL** (la production) ; pas de copie hors site ni immuable ; pas de test de restauration | **P1** |

## 1. MFA obligatoire

**Constat** : voir [03-AUTHENTICATION-AND-RBAC.md](03-AUTHENTICATION-AND-RBAC.md#mfa). Activer l'obligation **ne bloque personne** : un administrateur sans MFA se connecte avec son mot de passe et n'accède qu'à « Mon compte » jusqu'à l'enrôlement.

**Remédiation proposée**

- R1.1 `SECURITY_MFA_ENFORCE` **vrai par défaut en production** (comme `SECURITY_PIN_ROOT_URL`), désactivable explicitement. Conséquence : enrôlement forcé de chaque rôle privilégié à sa prochaine connexion.
- R1.2 **Revalidation** (code TOTP de moins de 10 min) avant : délégations et rôles, remboursements, barèmes, publication de résultats, réinitialisation MFA.
- R1.3 Option : clé FIDO2/WebAuthn pour le super-admin (résiste à l'hameçonnage en temps réel).

## 2. Surveillance et détection

**Constat**

- `TrackUserLogin` conserve `last_login_at` / `last_login_ip` ; aucune comparaison avec l'historique.
- Les échecs de connexion incrémentent un limiteur mais **ne sont pas journalisés** ; les refus d'accès (403) non plus : un balayage IDOR serait invisible.
- `ObserveHttp` journalise seulement les 5xx et les requêtes lentes.
- Le journal d'audit enregistre les changements de rôles et de comptes, mais **personne n'est alerté**.

**Remédiation proposée**

- R2.1 Canal `security` dédié (JSON, quotidien, 90 jours) : connexion réussie/échouée, échec MFA, verrouillage, 403/404 sur `/admin` et ressources nominatives, changement de rôle/délégation, désactivation, réinitialisation de mot de passe/MFA, export financier.
- R2.2 Règles de détection et alertes (email au titulaire et au responsable sécurité) : connexion d'un compte privilégié depuis une nouvelle IP/un nouvel appareil ; ≥ N échecs par IP ou par compte ; rafale de 403 par un même compte ; attribution d'un rôle privilégié ; opérations financières hors heures ouvrées ou volumes inhabituels.
- R2.3 Rapport quotidien `usk:security-digest` ; page « Journal de sécurité » réservée au super-admin, en lecture seule.
- R2.4 Côté serveur : fail2ban alimenté par le canal `security`, supervision externe (disponibilité, certificat, battement du planificateur).

## 3. Protection des données

**Constat** : fichiers privés sous `storage/app/private`, servis par contrôleur ou URL signée (traversée de chemin refusée, vérifié) ; `SESSION_ENCRYPT=false` ; justificatifs et documents stockés en clair sur disque ; `APP_KEY` dans `shared/.env`.

**Remédiation proposée**

- R3.1 `SESSION_ENCRYPT=true` (configuration).
- R3.2 Chiffrement applicatif des pièces sensibles (preuves de paiement, pièces d'identité) au dépôt, déchiffrement au téléchargement autorisé. Coût : performances et migration des fichiers existants (sans suppression).
- R3.3 Hébergement : chiffrement disque (LUKS) du VPS et des volumes de sauvegarde ; TLS 1.2+ ; rôle PostgreSQL minimal.
- R3.4 Gestion des clés : `APP_KEY` et clé privée des sauvegardes **hors du serveur** (coffre ou support hors ligne), procédure de rotation (§ 4 de [08](08-INCIDENT-RESPONSE-PLAN.md)).

## 4. Journal d'audit inviolable

**Constat**

- Table `academic_audits` (acteur, action, entité, motif, données, horodatage) : le code ne fait qu'insérer et lire ; aucune interface d'édition. Un administrateur **applicatif** compromis ne peut donc pas l'altérer.
- En revanche, quiconque obtient les identifiants de la base (fichier `.env`, accès serveur) peut `UPDATE`/`DELETE` des lignes **sans laisser de trace**. Pas d'adresse IP.
- Couverture vérifiée : résultats et corrections (`academic_unit_result_saved`, `assessment_correction_saved`, délibérations), paiements, remboursements, barèmes, ajustements, inscriptions, progression, comptes et accès institutionnels, règles d'accès, MFA.

**Remédiation proposée**

- R4.1 **Chaînage cryptographique** : chaque ligne porte `hash = SHA-256(ligne + hash précédent)`, calculé sous verrou à l'insertion. Commande `usk:audit-verify` : toute modification, suppression ou insertion rétroactive casse la chaîne et est détectée.
- R4.2 **Ancrage externe quotidien** : dernier hash et nombre de lignes envoyés hors du serveur (email au responsable sécurité ou stockage immuable). Un attaquant qui réécrirait toute la chaîne serait détecté par comparaison.
- R4.3 PostgreSQL : déclencheur refusant `UPDATE`/`DELETE`/`TRUNCATE` sur `academic_audits`, avec un rôle propriétaire distinct du rôle applicatif (l'application ne peut pas désactiver le déclencheur).
- R4.4 Colonnes `ip` et `user_agent`.
- R4.5 Copie en continu du canal `security` vers un collecteur externe (syslog distant).

## 5. Sauvegardes et restauration

**Constat** : `usk:backup` / `usk:restore` gèrent SQLite avec manifeste SHA-256, dans `storage/app/backups` (même disque), non chiffrées, non planifiées. **Aucune sauvegarde PostgreSQL** n'est prévue par le dépôt.

**Remédiation proposée**

- R5.1 `usk:backup` étendu à PostgreSQL (`pg_dump -Fc`) + fichiers privés, **chiffrés par clé publique** (age ou GPG) : le serveur peut chiffrer mais **pas déchiffrer** ; la clé privée reste hors ligne.
- R5.2 Copie hors site sur un stockage avec **verrouillage d'objet** (immuabilité, rétention 30–90 j) chez un autre fournisseur, idéalement **tirée** par une machine tierce plutôt que poussée (un serveur compromis ne peut pas effacer les sauvegardes).
- R5.3 Planification quotidienne + avant chaque migration ; alerte si la dernière sauvegarde a plus de 26 h.
- R5.4 Test de restauration mensuel automatisé sur une machine isolée (`usk:restore` + contrôle du manifeste + comparaison des compteurs), consigné.

## 6. Outils demandés : exécution (lot F, 10/12/2026)

Installation : binaires officiels avec empreinte SHA-256 vérifiée (Gitleaks 8.30.1, Trivy 0.77.0, ZAP 2.17.1 à partir de deux sources concordantes, ClamAV 1.5.5 signé et notarié par Apple), Semgrep 1.136.0 dans un environnement Python isolé, Larastan 3.16 en dépendance de développement Composer. Tout est hors du dépôt (dossier temporaire), sauf Larastan ; rien n'est installé dans le système.

| Outil | Périmètre | Résultat brut | Après tri |
| --- | --- | --- | --- |
| Gitleaks | Historique complet (192 commits, toutes branches) et fichiers versionnés | 2 correspondances dans l'historique, 9 dans les fichiers versionnés (hors `vendor/`, caches) | **Aucun secret réel** : clés d'idempotence, mots de passe factices et vecteur TOTP public dans `tests/`. Exception limitée à `tests/` dans `.gitleaks.toml` ; contrôle relancé : 0 |
| Trivy | Dépendances, secrets, configurations des fichiers versionnés | 2 MEDIUM `nesbot/carbon` 3.15.1 | Corrigé (3.15.2, seul paquet mis à jour). Relance : 0 |
| composer audit / npm audit | Lockfiles | Carbon (idem) ; npm : 1 LOW `minimatch` (outillage) | Carbon corrigé ; `minimatch` accepté (développement, gravité faible) |
| Semgrep | `p/owasp-top-ten`, `p/php`, `p/react`, `p/typescript`, `p/secrets` sur `app`, `routes`, `config`, `bootstrap`, `database`, `resources`, `deploy`, `.github` | 13 actions GitHub épinglées par étiquette ; 1 « hash bcrypt » | Actions épinglées par SHA (SEC-V14). Le hash est un **faux positif** : hash fictif public qui égalise le temps de réponse d'une connexion à un compte inexistant (protection contre l'énumération), annoté. Relance en mode bloquant : 0. 9 fichiers mal analysés par Semgrep (syntaxe PHP/TSX récente) : couverture partielle de ces fichiers |
| Larastan niveau 5 | `app`, `config`, `routes` | 2 147 signalements | ~1 800 relèvent des propriétés et relations dynamiques d'Eloquent (non typées). Vérifiés : les 19 `match` sans branche par défaut reçoivent tous une valeur déjà validée (`in:`) ; les classes absentes et appels erronés étaient dans du **code mort non routé**, depuis supprimé (SEC-V09) ; `header()` sur une réponse Inertia : faux positif. Aucun défaut exploitable. Existant figé dans `phpstan-baseline.neon` (1 434 entrées après suppression du code mort) : la CI échoue sur **tout nouveau** signalement |
| OWASP ZAP | Exploration puis scan actif, **serveur local isolé uniquement** (127.0.0.1:8765, base de test) | 0 élevé ; 3 moyens (CSP) ; 3 faibles | `form-action` absent : **corrigé** (SEC-V19). `style-src 'unsafe-inline'` : accepté (styles en ligne de React, sans exécution de script ; `script-src` reste à nonce). `img-src https:` : accepté (images externes des contenus). Cookie `XSRF-TOKEN` sans HttpOnly : voulu (lu par le client pour la protection CSRF ; le cookie de session est HttpOnly). `nosniff` absent sur `/build` : servi sans PHP par le serveur local, corrigé pour Apache/LiteSpeed, à vérifier en production. « Big redirect » : faux positif (page de redirection standard) |
| ClamAV | `public/`, `storage/app`, base de test (1 635 fichiers) | 0 fichier infecté | Intégration aux téléversements : voir ci-dessous (SEC-V18) |

## 7. Cycle recommandé

Le cycle proposé par l'établissement est approprié : audit → correction → fortification → **tests indépendants sur staging** → recette de sécurité → mise en production contrôlée. Cet audit couvre les deux premières étapes et prépare la troisième. Il **ne remplace pas** un audit externe indépendant, que nous recommandons également avant l'ouverture officielle, avec pour référentiel **OWASP ASVS niveau 2** (niveau 3 pour l'authentification, les finances et le journal d'audit).

## 8. Proposition d'ordre de remédiation

| Lot | Contenu | Nature | Effet sur l'existant |
| --- | --- | --- | --- |
| A | R1.1 MFA obligatoire par défaut en production, R3.1 sessions chiffrées | Configuration + 1 test | Enrôlement forcé des responsables |
| B | R4.1–R4.4 journal d'audit chaîné, vérifiable, ancré, avec IP | Migration additive + service + commande | Aucune donnée existante modifiée (la chaîne démarre à la migration, les lignes antérieures sont scellées en bloc) |
| C | R2.1–R2.3 canal sécurité, détection, alertes, digest | Code + configuration email | Emails d'alerte au personnel concerné |
| D | R5.1–R5.4 sauvegardes PostgreSQL chiffrées, hors site, testées | Commande + procédure serveur | Nécessite un stockage externe et une paire de clés |
| E | R1.2 revalidation avant opérations sensibles | Code | Un code supplémentaire demandé avant certaines actions |
| F | Outils : Larastan, Semgrep, Gitleaks, Trivy, ZAP (local), puis ClamAV (production) | Installation + CI | Dépendances de développement ajoutées |

## 9. Avancement

| Lot | État | Preuve |
| --- | --- | --- |
| A | **Fait** (10/12/2026). MFA obligatoire et sessions chiffrées **par défaut en production**, désactivables explicitement ; `app:preflight` avertit si l'une est désactivée. Développement local inchangé. | `TwoFactorAuthenticationTest::test_production_defaults_enforce_mfa_and_encrypt_sessions` |
| B | **Fait** (10/12/2026), SEC-V15. Voir ci-dessous. | `AuditChainTest` (13 tests) |
| C | **Fait** (10/12/2026), SEC-V16. Voir ci-dessous. | `IntrusionDetectionTest` (9 tests) |
| D | **Fait côté code** (10/12/2026), SEC-V17. Voir ci-dessous. | `EncryptedBackupTest` (7 tests) |
| E | **Fait** (10/12/2026). Voir ci-dessous. | `StepUpAuthenticationTest` (7 tests) + parcours navigateur |
| F | **Fait** (10/12/2026) côté code et CI. Voir le § 6 et ci-dessous. Mise en place de `clamav-daemon` sur le serveur à faire. | `UploadAntivirusTest` (5 tests, rejoués contre un vrai ClamAV), `SecurityHeadersTest` (`form-action`), workflow `security.yml`, relances à 0 de Gitleaks, Trivy, Semgrep, Larastan |

### Lot B : fonctionnement

- **Scellement** : chaque insertion (par `Audit::record` ou `AcademicAudit::create`) reçoit, dans la même transaction et sous verrou de la tête de chaîne, un numéro d'ordre, l'empreinte de la ligne précédente et sa propre empreinte HMAC-SHA256. La clé est dérivée d'`APP_KEY` et **n'est pas en base** : un intrus limité à la base ne peut pas resceller une ligne falsifiée. Les anciennes clés (`APP_PREVIOUS_KEYS`) restent acceptées à la vérification.
- **Ajout seul** : le modèle refuse modification et suppression ; la base aussi (déclencheurs SQLite et PostgreSQL, y compris `TRUNCATE`). Seule exception : sceller une ligne non scellée sans toucher à son contenu.
- **Contexte** : `ip` et `user_agent` des requêtes HTTP, jamais exposés dans les écrans (attributs masqués).
- **Lignes existantes** : la migration les scelle dans l'ordre, **sans modifier leur contenu**. Elles attestent l'état du journal au jour de la migration, pas les éventuelles altérations antérieures.
- **Vérification** : `php artisan usk:audit-verify [--anchor=séquence:empreinte]` détecte contenu modifié, ligne supprimée (au milieu ou en fin), insertion hors application, chaîne réécrite (grâce à l'ancre). Anomalie → sortie en erreur et `Log::critical`.
- **Ancre quotidienne** : `usk:audit-anchor`, planifiée à 06:00 (Kinshasa), envoie la tête de chaîne à `SECURITY_AUDIT_ANCHOR_EMAILS`, avec objet `[ALERTE]` si la vérification échoue.
- **Mutation** : neutraliser le contrôle des empreintes fait échouer 3 des 13 tests ; restauré, ils repassent.

### Limites du lot B

- Un intrus disposant **à la fois** d'`APP_KEY` et d'un accès propriétaire à la base peut supprimer les déclencheurs et réécrire toute la chaîne : seule l'**ancre reçue hors du serveur** le trahit. D'où l'importance des destinataires et d'un rôle PostgreSQL applicatif **non propriétaire** de la table (R4.3, côté hébergement).
- Le déclencheur PostgreSQL n'a **pas été exécuté** sur ce poste (pas de PostgreSQL local) : la logique est identique à celle de SQLite, testée, mais doit être validée en staging (migration + `AuditChainTest` sous `DB_CONNECTION=pgsql`) avant la production.
- Une écriture d'audit hors transaction applicative concurrente est sérialisée par le verrou de la tête : sur PostgreSQL, les audits sont donc écrits l'un après l'autre (coût négligeable au volume observé).

### Lot C : fonctionnement

- **Registre** : table `security_events` (événement, gravité, compte, identifiant saisi, IP, navigateur, méthode, chemin, contexte) et journal `storage/logs/security-AAAA-MM-JJ.log` en JSON, conservé 90 jours (`SECURITY_LOG_DAYS`), prêt pour fail2ban ou un collecteur externe.
- **Événements** : connexion réussie (tous les modes : mot de passe + MFA, Google, Facebook, inscription), mot de passe accepté en attente du second facteur, échec de connexion (compte inconnu ou mauvais mot de passe), compte verrouillé, tentative sur compte désactivé, échec et verrouillage MFA, réinitialisation de mot de passe, **tout refus d'accès (403)**, changements de droits et opérations administratives sensibles (repris du journal d'audit, **après validation** de la transaction).
- **Alertes immédiates** (courriel à `SECURITY_ALERT_EMAILS`, une seule par règle et par fenêtre) :

| Règle | Seuil par défaut |
| --- | --- |
| Échecs de connexion depuis une même adresse | 10 en 15 min |
| Échecs sur un compte privilégié | 5 en 15 min |
| Compte verrouillé (mot de passe ou MFA) | dès le verrouillage |
| Rafale de refus d'accès par un même compte ou visiteur | 10 en 10 min |
| Connexion d'un compte privilégié depuis une adresse jamais vue en 180 jours | immédiate, **aussi au titulaire** (`SECURITY_NOTIFY_NEW_IP`) |
| Changement de droits ou de protection (délégation admin, comptes institutionnels, règles d'accès, MFA désactivée/réinitialisée/code de secours utilisé, modules suspendus, scellement manuel du journal, comptes étudiants) | immédiate |
| Réinitialisation du mot de passe d'un compte privilégié | immédiate |

- **Rapport quotidien** `usk:security-digest` (07:00, Kinshasa) : événements par type, adresses aux échecs les plus nombreux, connexions depuis une nouvelle adresse, changements et opérations sensibles (barèmes, remboursements, MFA activée…).
- **Robustesse** : une panne de la surveillance (table absente, courrier injoignable) est journalisée mais ne bloque jamais l'opération surveillée (testé).
- **Mutation** : retirer l'appel aux règles de détection fait échouer 6 des 9 tests ; restauré, ils repassent.

### Limites du lot C

- Les règles tournent dans l'application : un intrus qui contrôle le serveur peut les neutraliser. Le canal JSON doit donc être **copié en continu hors du serveur** (syslog distant ou collecteur), et fail2ban alimenté par ce fichier (R2.4, côté hébergement, non réalisé).
- Les 429 renvoyés par le limiteur par IP (`throttle:login-ip`, 60/min) ne sont pas enregistrés ; les échecs qui les précèdent le sont.
- Pas de purge automatique de `security_events` : la durée de conservation est une décision de l'établissement (données personnelles : IP, identifiants saisis).
- Le premier login connu d'un compte privilégié ne déclenche pas d'alerte « nouvelle adresse » (aucune référence).

### Lot D : fonctionnement

- **Chiffrement** (`BackupVault`, libsodium, aucun outil externe) : clé de session aléatoire scellée par la clé publique (`crypto_box_seal`), contenu en flux XChaCha20-Poly1305 par blocs de 1 Mio avec bloc final marqué. Toute altération, troncature, ajout ou mauvaise clé est refusé, sans sortie partielle. Le serveur ne détient que `BACKUP_PUBLIC_KEY` : un intrus qui le contrôle ne peut pas lire les sauvegardes.
- **Contenu** : SQLite (instantané existant) ou PostgreSQL (`pg_dump -Fc --no-owner`, mot de passe par variable d'environnement, jamais en argument), plus `storage/app/private` et `public`, manifeste SHA-256, archive `.tar.uskbk` en droits 600 et empreinte `.sha256`. Aucune copie en clair n'est conservée.
- **Production** : sans clé publique, `usk:backup` refuse, journalise `backup_failed` et alerte (`BACKUP_REQUIRE_ENCRYPTION`, vrai par défaut en production).
- **Surveillance** : `usk:backup` à 02:00, `usk:backup-check` à 08:00. Alerte `[Sécurité]` si aucune archive, archive de plus de 26 h ou empreinte incorrecte.
- **Hors site, anti-rançongiciel** : `deploy/backup-pull.sh` est **tiré** depuis une autre machine (clé SSH en lecture seule) ; il ne remplace ni ne supprime jamais une copie, vérifie chaque empreinte et peut pousser vers un stockage objet verrouillé. Une archive chiffrée par le rançongiciel sur le serveur ne remplace pas la bonne copie (testé).
- **Restauration** : `usk:backup-open … --verify-restore` sur machine isolée.
- **Mutations** : neutraliser le contrôle du bloc final, ou retirer `--ignore-existing` du script, fait échouer le test correspondant.

### Limites du lot D

- Le chemin PostgreSQL est testé avec des **simulateurs** de `pg_dump`/`pg_restore` (arguments, environnement, lecture du dump, chiffrement, ouverture) : une sauvegarde réelle et un `pg_restore` complet restent à faire en staging.
- Les archives locales ne sont jamais purgées (aucune suppression automatique) : rétention à décider, côté serveur et côté stockage verrouillé.
- **Décidé et fait** : `deploy.yml` lance `usk:backup` avant `migrate --force` ; un échec arrête le déploiement avant toute migration (test `test_deployment_backs_up_before_migrating_and_stops_if_the_backup_fails`). Conséquence : `BACKUP_PUBLIC_KEY` doit être configurée dans `shared/.env` **avant** le premier déploiement de ce code.
- La perte de la clé secrète rend toutes les sauvegardes illisibles : deux exemplaires hors ligne, chez deux responsables.

### Lot E : fonctionnement

- **Principe** : avant une opération sensible, un compte doté de la MFA doit avoir saisi un code depuis moins de 10 minutes (`SECURITY_MFA_STEP_UP_SECONDS`). Une session volée (poste resté ouvert, cookie dérobé) ne suffit plus pour ces opérations.
- **Opérations protégées** (32 routes, liste dans `config/security.php`, `security.mfa.step_up_routes`) : délégations et modules de la plateforme ; comptes institutionnels (création, droits, activation, identité) ; comptes enseignants et étudiants, mot de passe d'un étudiant ; règles d'accès ; remboursements, rapprochement, barèmes (création, modification, activation, montant, application), ajustements, statut des paiements ; délibérations, décisions, approbation des règles de résultats, résultats d'unités, publication, corrections de notes ; émission de documents officiels et révocation de résultats.
- **Parcours** : l'opération est refusée sans effet ; l'utilisateur arrive sur « Confirmer votre identité », saisit un code (ou un code de secours), revient à la page précédente et relance l'opération. La connexion avec second facteur et l'activation de la MFA comptent comme une confirmation. Clients JSON : 403 avec `confirm_url`.
- **Protection** : 5 codes faux ferment la session (vol de session probable), événements `two_factor_failed`, `two_factor_locked` (alerte) et `step_up_confirmed` dans le registre de sécurité.
- **Comptes sans MFA** : aucune revalidation (cas du développement). En production, la MFA est obligatoire pour les rôles privilégiés (lot A), qui sont donc tous concernés.
- **Vérifié** : tests automatisés (y compris : chaque route listée existe, est une écriture et porte le middleware), mutation (neutraliser le contrôle fait échouer 3 tests sur 7), et **parcours réel dans le navigateur** (agent financier, base de test, fenêtre réduite à 30 s) : opération autorisée juste après la connexion, interceptée après expiration sans effet, code faux refusé, bon code, retour à la page, opération relancée avec succès, aucune erreur console.

### Limites du lot E

- Le formulaire saisi avant l'interception n'est pas conservé : l'utilisateur doit le ressaisir. Une confirmation dans une fenêtre modale, sans quitter la page, serait plus confortable (évolution frontend).
- Au retour sur la page, le message « Identité confirmée » n'est pas affiché par les pages qui ne montrent les messages qu'après leurs propres actions (constaté sur les barèmes).
- La liste des opérations protégées est un choix : les opérations fréquentes (saisie des paiements, notes courantes, inscriptions) ne sont pas incluses pour ne pas freiner le travail quotidien. À revoir avec l'établissement.

### Lot F : fonctionnement

- **CI** (`.github/workflows/security.yml`, à chaque push ou PR vers `develop`/`main`, et chaque lundi pour les CVE nouvelles) : Gitleaks sur tout l'historique ; `composer audit`, `npm audit` (gravité haute), Trivy (MEDIUM et plus) ; Semgrep (mêmes règles) et Larastan avec sa ligne de base. Chaque binaire est téléchargé à version fixe et son empreinte vérifiée. Toutes les actions GitHub des workflows sont épinglées par SHA.
- **Antivirus** : le middleware `ScanUploadedFiles`, ajouté aux groupes `web` et `api`, transmet chaque fichier téléversé au service `clamd` local (protocole INSTREAM, rien ne quitte le serveur) avant le contrôleur. Fichier infecté : refusé, effacé, événement `malware_blocked` et alerte. ClamAV injoignable : dépôt refusé avec un message clair, événement `antivirus_unavailable` et alerte (`SECURITY_CLAMAV_FAIL_CLOSED=false` pour accepter malgré tout). Les formulaires futurs sont couverts d'office.
- **Vérifié** : tests avec un clamd simulé puis **contre un vrai ClamAV 1.5.5** avec les signatures officielles (`USK_TEST_CLAMD_SOCKET`) : fichier sain accepté, fichier de test EICAR refusé et alerté, antivirus absent bloquant, sans configuration comportement inchangé, toutes les routes `web`/`api` portent le middleware. Mutation : neutraliser l'analyse fait échouer 2 tests sur 5. Chaque outil a été relancé après correction : 0 signalement.

### Limites du lot F

- L'antivirus n'agit qu'une fois `clamav-daemon` installé sur le serveur et `SECURITY_CLAMAV_SOCKET` renseigné (checklist 09). ClamAV détecte les menaces connues : il ne remplace pas le contrôle des types et tailles de fichiers déjà en place.
- La ligne de base Larastan (≈ 2 100 signalements regroupés en 1 434 entrées, surtout le typage Eloquent) masque l'existant : elle garantit l'absence de régression, pas la qualité du code actuel. Le code mort (SEC-V09) a été supprimé depuis, avec votre accord.
- ZAP n'a exploré que les pages publiques et les redirections vers la connexion : un **scan authentifié** (par rôle) reste à faire sur le staging. Semgrep n'analyse que partiellement 9 fichiers à la syntaxe récente.
- Le correctif `nosniff` de `public/.htaccess` n'a pas pu être vérifié localement.
- Semgrep 1.136.0 (dernière version compatible avec le Python 3.9 du poste) ; la CI utilise la même version pour des résultats identiques.
