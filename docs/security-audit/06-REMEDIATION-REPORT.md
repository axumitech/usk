# Rapport de remédiation

Toutes les modifications sont dans l'arbre de travail de la branche `fix/register-selects`. **Rien n'a été commité ni poussé** (règles 6 et 7). Aucune donnée n'a été supprimée, aucune protection existante désactivée, aucune règle métier modifiée.

## Synthèse

| ID | Gravité | État | Preuve de correction |
| --- | --- | --- | --- |
| SEC-V01 | HIGH | **Corrigé** | `AccessRuleFacultyScopeTest` (4/4 ; 3/4 échouent sans correctif) + rejeu dynamique : 403, base inchangée |
| SEC-V02 | HIGH (conditionnel) | **Corrigé côté application** ; configuration serveur à vérifier | `HostHeaderPoisoningTest` (3/3 ; liens empoisonnés sans correctif) |
| SEC-V03 | MEDIUM | **Corrigé** | `SecurityHeadersTest` + contrôle navigateur (script injecté bloqué, 0 violation CSP) |
| SEC-V04 | MEDIUM | **Rendu configurable** ; activation = décision métier | `SecurityHeadersTest::test_four_eyes_control_follows_the_environment` |
| SEC-V05 | LOW | **Atténué** (limitation de débit) | `SecurityHeadersTest::test_public_newsletter_endpoints_are_rate_limited` |
| SEC-V06 | HIGH (structurel) | **Implémenté** ; obligation désactivée par défaut (décision) | `TwoFactorAuthenticationTest` (12 ; 6 échouent sans correctif) + parcours navigateur |
| SEC-V07 à V14 | LOW / INFO | Acceptés ou recommandations | Voir [10-RESIDUAL-RISKS.md](10-RESIDUAL-RISKS.md) |

## SEC-V01 — Périmètre facultaire des règles d'accès académiques

**Risque corrigé** : un agent d'une faculté pouvait créer, désactiver et lire les règles d'accès (masquage des résultats, des documents, des inscriptions…) d'une autre faculté ou de toute l'université.

**Fichiers**

- `app/Modules/Student/Application/Services/AcademicRuleService.php`
  - `save()` : `abort_unless(self::governs($actor, $levelId), 403)` avant toute écriture.
  - `deactivate(User $actor, int $ruleId, string $reason)` (nouveau) : transaction, `lockForUpdate`, contrôle `governs`, désactivation, `Audit::record('academic_access_rule_disabled', …)`.
  - `visibleTo(User $actor)` (nouveau) : un agent rattaché voit les règles de ses niveaux et les règles universelles (en lecture) ; un agent institutionnel voit tout.
  - `governs(User $actor, ?int $levelId)` (nouveau) : agent sans rattachement facultaire → vrai ; règle universelle (`level_id` nul) → faux pour un agent rattaché ; sinon `TeachingScope::allows` sur la faculté du niveau.
- `app/Modules/Student/Infrastructure/Http/Controllers/AcademicAdministrationController.php`
  - `deactivateRule` délègue au service (le contrôle et la journalisation ne sont plus contournables).
  - `index` : la liste `rules` passe par `visibleTo()`.
  - Import `AccessRule` retiré (plus utilisé dans le contrôleur).

**Conséquence métier** : un appariteur ou secrétaire de faculté ne peut plus créer de règle universelle ; seul un administrateur institutionnel le peut. C'est l'intention du modèle RBAC (périmètre facultaire), aucun test existant ne dépendait de l'ancien comportement.

## SEC-V02 — Liens d'email empoisonnables par l'en-tête Host

**Fichiers**

- `app/Http/Middleware/PinApplicationUrl.php` (nouveau, préfixé globalement) : `URL::forceRootUrl(APP_URL)` et `URL::forceScheme()` quand `security.pin_root_url` est vrai.
- `config/security.php` (nouveau) : `pin_root_url` vrai par défaut si `APP_ENV=production`, `trusted_hosts` depuis `SECURITY_TRUSTED_HOSTS`.
- `bootstrap/app.php` : `trustHosts(at: fn () => config('security.trusted_hosts'))`. Laravel ignore ce contrôle en local et en tests unitaires ; il accepte toujours le domaine d'`APP_URL` et ses sous-domaines.

**Conséquence** : un domaine secondaire (alias, ancien domaine) doit être déclaré dans `SECURITY_TRUSTED_HOSTS`, sinon il reçoit 400. Vérifier la liste des domaines réellement servis avant mise en production.

## SEC-V03 — En-têtes de sécurité

**Fichiers**

- `app/Http/Middleware/SecurityHeaders.php` (nouveau, ajouté en fin de pile) : CSP à nonce, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, HSTS (HTTPS hors local), retrait de `X-Powered-By`. Une CSP déjà posée par la réponse (aperçus de fichiers en `sandbox`) n'est jamais remplacée.
- `resources/views/app.blade.php` : `@routes(nonce: Vite::cspNonce())`.
- `resources/views/pwa-head.blade.php` : nonce sur le script de thème/lancement.
- `config/security.php` : `SECURITY_CSP` = `enforce` (défaut) | `report-only` | `off`, sources supplémentaires `SECURITY_CSP_IMG_SRC`, `SECURITY_CSP_CONNECT_SRC`, liste `frame-src` pour les vidéos intégrées (YouTube, Vimeo, Google Maps), origine Reverb calculée automatiquement.

**Conséquence** : `style-src` garde `'unsafe-inline'` (styles en ligne de React et des bibliothèques de graphiques) ; les **scripts** n'ont ni `unsafe-inline` ni `unsafe-eval`. En cas de régression d'affichage en production, passer temporairement `SECURITY_CSP=report-only` plutôt que `off`.

## SEC-V04 — Contrôle à quatre yeux

- `config/finance.php` : `'dual_control' => (bool) env('FINANCE_DUAL_CONTROL', false)`.
- `.env.example` : `FINANCE_DUAL_CONTROL=false` avec la recommandation `true`.

Le défaut reste `false` : l'activer empêcherait un agent seul de confirmer ses propres versements, ce qui bloquerait une faculté n'ayant qu'un agent financier. **Décision à prendre par l'établissement.**

## SEC-V05 — Newsletter

- `app/Modules/Newsletter/Infrastructure/Http/Routes/api.php` : `throttle:10,1` sur le groupe.

## SEC-V06 — Vérification en deux étapes

**Fichiers créés**

- `database/migrations/2026_12_10_120000_add_two_factor_to_users.php` (ajout de 4 colonnes nullables, aucune donnée modifiée)
- `app/Modules/Identity/Application/Services/Totp.php`, `TwoFactorAuthentication.php`, `TwoFactorLogin.php`
- `app/Modules/Identity/Infrastructure/Http/Controllers/TwoFactorChallengeController.php`
- `app/Http/Controllers/Account/TwoFactorSettingsController.php`
- `app/Http/Middleware/RequireTwoFactorEnrollment.php`
- `app/Console/Commands/ResetTwoFactor.php` (`usk:two-factor-reset`)
- `resources/js/pages/dashboard/auth/TwoFactorChallenge.tsx`, `resources/js/components/account/TwoFactorPanel.tsx`

**Fichiers modifiés**

- `AuthController::login` et `SocialAuthController::login` : interception avant `Auth::loginUsingId`.
- `routes/application.php` : écran du code (invité, `throttle:10,1`), routes « Mon compte », middleware d'obligation sur `/app/dashboard`.
- `app/Models/User.php` : casts (`encrypted`, `array`) et champs masqués.
- `AccountController::show` et `resources/js/pages/dashboard/account/Show.tsx` : état MFA, avertissement d'obligation.
- `config/security.php` (`mfa.*`), `.env.example`, `resources/css/dashboard/harmony.css`.

**Défaut trouvé et corrigé pendant la vérification navigateur** : les pages privées envoient `Referrer-Policy: no-referrer`, donc `back()` renvoyait un code faux vers la page de connexion. Les contrôleurs MFA redirigent désormais explicitement ; les tests vérifient la cible de chaque redirection. Le même motif (`back()` après une requête Inertia) existe ailleurs dans l'application, hors du périmètre de cette correction.

**Conséquence** : aucune pour les utilisateurs tant que personne n'active la MFA et que l'obligation est désactivée.

## Fichiers de test ajoutés

- `tests/Feature/Security/AccessRuleFacultyScopeTest.php`
- `tests/Feature/Security/HostHeaderPoisoningTest.php`
- `tests/Feature/Security/SecurityHeadersTest.php`
- `tests/Feature/Security/TwoFactorAuthenticationTest.php`

## Test existant adapté

- `tests/Frontend/pwa-offline.test.mjs` : l'extraction du script de lancement accepte désormais une balise `<script>` avec attributs (nonce CSP). Assertions inchangées.

## Fichier d'outillage local

- `.claude/launch.json` : lance un serveur de test isolé (`127.0.0.1:8765`, base SQLite jetable hors du dépôt) utilisé pour les tests dynamiques. Il ne touche ni `.env` ni `database/`. Peut être supprimé ou ignoré par git.

## Ce qui n'a volontairement pas été modifié

- Code mort (SEC-V09) : **supprimé avec votre accord** (44 fichiers, voir le registre) ; `EnrollmentPolicy` conservée car active.
- Activation de l'obligation MFA (SEC-V06), durcissement de la politique de mot de passe (SEC-V13), chiffrement des sessions (SEC-V12) : décisions ou configuration d'environnement.
- Workflows GitHub (SEC-V14) : actions épinglées par SHA (lot F) ; l'empreinte SSH demande une valeur que seul l'exploitant peut confirmer.
- `npm audit fix` (dépendance de développement LOW) : le lockfile n'a pas été touché.

## Lots A et B (fortification, 10/12/2026)

Décidés par l'établissement à la suite du [diagnostic de fortification](11-FORTIFICATION-DIAGNOSTIC.md).

| Lot | Fichiers | Risque traité | Conséquence |
| --- | --- | --- | --- |
| A | `config/security.php`, `config/session.php`, `.env.example`, `ApplicationPreflight.php` | Compte privilégié protégé par le seul mot de passe (SEC-V06) ; sessions lisibles en base (SEC-V12) | En production, chaque rôle privilégié est conduit à activer la MFA à sa prochaine connexion. Les sessions ouvertes avant le déploiement sont invalidées (non chiffrées), les utilisateurs se reconnectent une fois |
| B | `AuditChain.php`, `AcademicAudit.php`, migration `2026_12_10_130000_seal_academic_audits.php`, `usk:audit-verify`, `usk:audit-anchor`, `routes/console.php` | Journal d'audit modifiable ou effaçable sans trace par un accès direct à la base (SEC-V15) | Aucune ligne existante modifiée dans son contenu ; écriture et suppression directes refusées par la base ; un courriel quotidien aux destinataires configurés |
| C | `SecurityMonitor.php`, migration `2026_12_10_140000_create_security_events_table.php`, `usk:security-digest`, `config/logging.php` (canal `security`), `config/security.php`, `AuthController`, `TwoFactorChallengeController`, `AppServiceProvider`, `bootstrap/app.php`, `AcademicAudit.php` | Compromission invisible : ni trace des échecs et refus, ni alerte (SEC-V16) | Une ligne par connexion et par refus d'accès ; courriels d'alerte à l'équipe de sécurité et, pour une nouvelle adresse, au titulaire du compte privilégié. Aucun comportement métier modifié |
| D | `BackupVault.php`, `DatabaseBackups.php`, `config/backup.php`, `usk:backup` (étendu), `usk:backup-keygen`, `usk:backup-open`, `usk:backup-check`, `deploy/backup-pull.sh`, `routes/console.php`, `SecurityMonitor.php`, `.github/workflows/deploy.yml` (sauvegarde avant migration) | Aucune sauvegarde de la base de production ; sauvegardes en clair sur le serveur (SEC-V17) | `usk:backup` chiffre désormais dès que `BACKUP_PUBLIC_KEY` existe ; en production, il échoue sans clé. Le comportement SQLite existant (`usk:restore`, test d'origine) est inchangé |
| E | `RequireRecentTwoFactor.php`, `TwoFactorConfirmController.php`, `TwoFactorConfirm.tsx`, `config/security.php` (`step_up_seconds`, `step_up_routes`), `routes/application.php`, `TwoFactorChallengeController.php`, `TwoFactorSettingsController.php` | Session volée suffisant pour déléguer des droits, rembourser, changer un barème ou publier des résultats (SEC-V06, complément) | Un code est redemandé au plus toutes les 10 minutes avant 32 opérations sensibles ; le formulaire interrompu doit être relancé |
| F | `.github/workflows/security.yml` (nouveau), `.github/workflows/*.yml` (actions épinglées par SHA), `.gitleaks.toml`, `phpstan.neon`, `phpstan-baseline.neon`, `composer.json/.lock` (Larastan en développement, Carbon 3.15.2), `Antivirus.php`, `ScanUploadedFiles.php`, `bootstrap/app.php`, `config/security.php` (`antivirus`), `SecurityMonitor.php`, `SecurityHeaders.php` (`form-action`), `public/.htaccess` (`nosniff`), `LoginUser.php` (annotation) | Dépendance vulnérable (SEC-V10) ; actions CI modifiables par leur auteur (SEC-V14) ; fichiers téléversés non analysés (SEC-V18) ; CSP incomplète (SEC-V19) ; régressions non détectées faute d'analyse automatique | Chaque push et chaque semaine : secrets, dépendances, analyse statique. Antivirus inactif tant que `SECURITY_CLAMAV_SOCKET` est vide ; une fois actif, un dépôt est refusé si ClamAV ne répond pas |
