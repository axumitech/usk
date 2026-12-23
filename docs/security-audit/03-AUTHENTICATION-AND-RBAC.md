# Authentification, sessions et contrôle d'accès

## Authentification

| Contrôle | Constat (code inspecté) | Évaluation |
| --- | --- | --- |
| Force brute | `CacheLoginRateLimiter` : 5 échecs → 15 min, +3 → 30 min, clé = email normalisé ; `throttle:login-ip` 60/min/IP. Verrou de cache atomique. | Conforme. Voir SEC-V07 (blocage ciblé possible). |
| Bourrage d'identifiants | Limite par IP + par compte ; hachage factice pour un compte inexistant (temps constant). | Conforme ; pas de détection inter-comptes depuis une même IP au-delà de 60/min. |
| Énumération | Connexion : messages distincts « adresse introuvable » / « mot de passe incorrect » (choix produit du 23/12/2026). Mot de passe oublié : message identique. Inscription : message distinct (SEC-V08). | Risque accepté ; limitation en place. |
| Politique de mot de passe | `Password::min(8)->letters()->numbers()` ; anciens comptes conservés. | Minimum acceptable ; renforcer pour les privilégiés (SEC-V13). |
| Réinitialisation | Broker Laravel, jeton expirant, révocation de toutes les sessions et jetons, `email_verified_at` posé. **Lien désormais construit sur APP_URL** (SEC-V02). | Conforme après correctif. |
| Connexion Google/Facebook | Email exigé vérifié par le fournisseur (Facebook refusé) ; un compte existant non vérifié n'est pas relié ; état OAuth contrôlé. | Conforme. |
| Comptes de démonstration | Affichés sur la page de connexion **uniquement** si la base porte le marqueur `university_demo_installed` ; refusés en production sans mot de passe ≥ 12 caractères. | Conforme. Vérifier l'absence du marqueur en production. |
| Désactivation | `EnsureAccountActive` ferme la session existante immédiatement. | Conforme. |
| Changement d'email | Exige le mot de passe courant, remet la vérification à zéro. | Conforme. |
| Changement de mot de passe | Mot de passe courant exigé, autres sessions révoquées, audit. | Conforme. |

## Sessions et cookies

- Régénération de l'identifiant à la connexion, invalidation + nouveau jeton CSRF à la déconnexion (test existant `PhaseOneSecurityTest`).
- `AuthenticateSession` invalide les sessions après changement de mot de passe.
- Cookies : `HttpOnly`, `SameSite=Lax` ; `Secure` exigé par `app:preflight --production` (refus de déploiement sinon).
- Historique Inertia chiffré sous `/app/*` ; `Cache-Control: private, no-store` sur l'espace connecté.
- Recommandations : `SESSION_ENCRYPT=true`, `SESSION_LIFETIME=60` pour les postes partagés, `SESSION_EXPIRE_ON_CLOSE=true` à étudier.

## Modèle de rôles

| Rôle | Familles de routes (`ADMIN_AREAS`) | Portée |
| --- | --- | --- |
| super-admin | plateforme uniquement (`RestrictPlatformWorkspace`) ; permissions filtrées à 4 | Aucune donnée académique ou financière |
| admin | toutes | Institutionnelle si aucune faculté rattachée |
| academic-secretary | inscriptions, scolarité, documents, progression, années, structure | Institutionnelle |
| dean / vice-dean / registrar / admissions-officer / finance-officer | sous-ensembles dédiés | **Rattachés à une ou plusieurs facultés** (`academic_staff_faculties`) |
| professor | espace enseignant | Offres affectées |
| student / candidate | portail personnel | Leurs propres dossiers |
| rector, department-head, promotion-representative | lecture d'indicateurs / communication de promotion | Délégations limitées |

Points forts : permissions du super-admin bornées dans `User::hasPermissionTo`, un compte mixte super-admin n'opère que comme plateforme, `hasRole('admin')` exige un rattachement facultaire pour le personnel facultaire.

## Résultats RBAC / IDOR

- **Lecture inter-facultés** : 55 routes × 8 comptes → 0 accès.
- **Écriture inter-facultés** : 105 routes × 7 comptes → 1 faille (SEC-V01), corrigée. Les identifiants passés dans le corps (offre, niveau, groupe, barème, obligations, enseignant) ont été contrôlés dans les services (`TeachingScope`, `StudentFinanceService::authorize`, `Gate::authorize('manage')`, `findOrFail` sous la relation de l'inscription).
- **Étudiant → étudiant** : ~70 tentatives → 0 accès.
- Règle **deny by default** : chaque famille `/admin/*` exige une délégation explicite ; une route sans aire déclarée est refusée par `EnsureUniversityDelegation` pour les rôles délégués.

## MFA

**État (SEC-V06)** : vérification en deux étapes TOTP (RFC 6238) **implémentée et testée** ; **obligatoire par défaut en production** (lot A, décision de l'établissement du 10/12/2026 ; `SECURITY_MFA_ENFORCE=false` pour la désactiver explicitement).

### Fonctionnement

| Élément | Mise en œuvre |
| --- | --- |
| Algorithme | TOTP SHA-1, 6 chiffres, pas de 30 s, tolérance ±1 pas (`App\Modules\Identity\Application\Services\Totp`), sans dépendance nouvelle. Vérifié contre les vecteurs de la RFC 6238 et contre une implémentation Python indépendante. |
| Stockage | `users.two_factor_secret` chiffré (cast `encrypted`, clé `APP_KEY`) ; 8 codes de secours conservés en **empreinte HMAC-SHA256** ; `two_factor_last_step` interdit de rejouer un code déjà accepté ; colonnes masquées à la sérialisation. Migration additive `2026_12_10_120000_add_two_factor_to_users`. |
| Connexion | Après un mot de passe valide **ou une connexion Google/Facebook**, un compte protégé **n'est pas connecté** : seul un état « en attente » (identifiant + expiration 5 min) est placé dans une session régénérée. Aucune route authentifiée, ni canal temps réel, n'est accessible avant le second facteur (`TwoFactorLogin`, `TwoFactorChallengeController`). |
| Limitation | 5 codes faux → second facteur bloqué 15 min pour ce compte, indépendamment du mot de passe (repasser le mot de passe ne remet pas le compteur à zéro) ; 10 requêtes/min/IP ; chaque échec est journalisé. |
| Enrôlement | « Mon compte » : mot de passe exigé → QR code (SVG en data URI, compatible CSP) et clé manuelle → confirmation par un premier code → codes de secours affichés **une seule fois** ; les autres sessions du compte sont fermées. |
| Gestion | Régénération des codes de secours (mot de passe), désactivation (mot de passe **et** code). Une session volée ne suffit donc ni à enrôler un autre téléphone ni à retirer la protection. |
| Obligation | `RequireTwoFactorEnrollment` sur le groupe `/app/dashboard` : si `SECURITY_MFA_ENFORCE=true`, les rôles de `SECURITY_MFA_REQUIRED_ROLES` (défaut : super-admin, admin, rector, academic-secretary, dean, vice-dean, registrar, admissions-officer, finance-officer) n'accèdent qu'à « Mon compte » tant que la MFA n'est pas active (403 en JSON). |
| Perte du téléphone | `php artisan usk:two-factor-reset <email> --reason="…"` : motif obligatoire, confirmation, journal d'audit (`two_factor_reset`), fermeture de toutes les sessions. Réservé à l'exploitation (accès serveur), après vérification d'identité hors ligne. |
| Audit | `two_factor_enabled`, `two_factor_disabled`, `two_factor_reset`, `two_factor_recovery_code_used`, `two_factor_recovery_codes_regenerated`, `two_factor_challenge_failed` (avec IP). |

### Limites connues

- Disponible depuis « Mon compte » du **personnel** ; le portail étudiant ne propose pas encore la MFA (non prioritaire : périmètre limité au compte de l'étudiant).
- Les **enseignants** ne sont pas dans la liste obligatoire par défaut (saisie des notes) : à ajouter à `SECURITY_MFA_REQUIRED_ROLES` si l'établissement le souhaite.
- Pas encore de **revalidation** (code TOTP) avant les opérations les plus sensibles (délégation, remboursements, barèmes) : recommandé dans une seconde étape.
- TOTP reste vulnérable à l'hameçonnage en temps réel (proxy) ; seules les clés FIDO2/WebAuthn y résistent. Évolution possible pour le super-admin.
- Une rotation d'`APP_KEY` invalide les codes de secours (empreintes HMAC) ; le secret TOTP reste lisible si l'ancienne clé est placée dans `APP_PREVIOUS_KEYS`.

### Revalidation avant les opérations sensibles (lot E)

Un compte doté de la MFA ressaisit un code avant 32 opérations sensibles si sa dernière vérification date de plus de 10 minutes (`RequireRecentTwoFactor`, `security.mfa.step_up_routes`). Détail et limites : [11-FORTIFICATION-DIAGNOSTIC.md](11-FORTIFICATION-DIAGNOSTIC.md#lot-e--fonctionnement).

### Déploiement recommandé

1. Communiquer aux responsables avant le déploiement : à leur connexion suivante, ils seront conduits sur « Mon compte » pour activer la MFA (aucun blocage, aucune perte d'accès au compte).
2. Déployer (migration additive ; obligation active par défaut en production). Pour un report : `SECURITY_MFA_ENFORCE=false`, puis `php artisan config:cache`.
3. Suivre l'enrôlement dans le journal (`two_factor_enabled`).
4. Former l'exploitation à la procédure de perte du téléphone ([08](08-INCIDENT-RESPONSE-PLAN.md)).
