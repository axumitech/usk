# Cartographie de l'architecture et des surfaces d'attaque

## Pile et organisation

| Couche | Composant | Remarques de sécurité |
| --- | --- | --- |
| Backend | Laravel 12 (PHP 8.2+, testé en 8.4), ~600 fichiers PHP, ~46 000 lignes | Architecture modulaire `app/Modules/*` (Domain / Application / Infrastructure). Anciens contrôleurs non routés `app/Http/Controllers/{Faculty,Level,Professor,Enrollment}Controller` **supprimés** (SEC-V09). |
| Frontend | React 19 + TypeScript, Inertia 2, Vite 6, ~340 fichiers | Aucune donnée sensible en `localStorage` (seulement le thème). Un seul `dangerouslySetInnerHTML` (libellés de pagination générés par Laravel). |
| Autorisation | spatie/laravel-permission + surcharges dans `App\Models\User` | `hasRole('admin')` inclut le secrétariat académique et le personnel facultaire rattaché à une faculté. Délégation par familles de routes (`UniversityRoles::ADMIN_AREAS`). |
| Données | SQLite (dev/tests), PostgreSQL 16 (CI, cible) | Sessions, cache et files en base par défaut. |
| Temps réel | Laravel Reverb (WebSocket), canal privé par utilisateur | `channels.php` : un utilisateur n'écoute que `App.Models.User.{son id}`. |
| Exploitation | VPS Hostinger, PM2 (queue + Reverb), GitHub Actions manuel | Voir [05-INFRASTRUCTURE-SECURITY.md](05-INFRASTRUCTURE-SECURITY.md). |

## Chaîne de middlewares (ordre effectif)

1. Global : `ObserveHttp` → `EnsureApplicationKey` → **`PinApplicationUrl`** (ajout) → … → `TrustHosts` (ajout, hors local/tests) → **`SecurityHeaders`** (ajout).
2. Groupe `web` : `StartNavigationSession`, CSRF, `AuthenticateSession` (révocation des sessions), `EnsureAccountActive` (désactivation immédiate), `SeoResponse` (nosniff, Referrer-Policy, X-Frame-Options, Cache-Control privé), `HandleInertiaRequests` (chiffrement de l'historique Inertia sous `/app/*`), `BlockPausedModules`.
3. Routes : `auth`, `verified`, `RestrictPlatformWorkspace` (le super-admin est cantonné à la plateforme), `EnsureUniversityDelegation` (famille de routes autorisée selon le rôle), `EnsureAcademicStaffScope` (paramètres `academic`, `payment`, `adjustment`, `ticket`, `submission` → policy `view` avec périmètre facultaire), `AuthorizeLevelManagement`, `EnsureInstitutionWideScope` (contenus publics réservés aux administrateurs sans faculté), `can:*`, `role:*`, `throttle:*`.
4. Services : `TeachingScope::authorize`, `StudentFinanceService::authorize`, `ResultsAccess`, `Gate::authorize('manage'|'view', …)`, verrous `lockForUpdate`.

## Inventaire des routes (415)

| Famille | Exemples | Protection |
| --- | --- | --- |
| Public (≈40) | `/`, `/courses`, `/blog/{id}`, `/sitemap.xml`, `/verifier/document/{reference}`, `/finance/receipts/{payment}/verify` | Lecture seule ; vérifications documentaires limitées (`throttle:30,1`) ; reçus sous **URL signée**. |
| API sans session | `POST /api/newsletter/subscribe|unsubscribe`, `GET /api/site` | **`throttle:10,1` ajouté** (SEC-V05). `POST/PUT /api/site` exigent `web`, `auth`, `role:admin`, portée institutionnelle. |
| Authentification | `/app/login`, `/app/register`, `/app/forgot-password`, `/app/reset-password`, `/auth/{provider}/callback`, invitations enseignant | Verrou progressif par email (5 → 15 min, +3 → 30 min), `login-ip` 60/min, inscription 30/min/IP + 6/10 min/email, réinitialisation idem, invitations `throttle:10,1` et jeton 64 caractères. |
| Espace étudiant `/app/dashboard/student/*` | reçus, justificatifs, copies, demandes, documents officiels | Contexte toujours dérivé du **profil de l'utilisateur connecté** (`StudentPortalController::context`). |
| Candidatures `/app/dashboard/enrollments/*` | brouillon, pièces, soumission | `EnrollmentPolicy` (propriétaire ou réviseur dans le périmètre). |
| Enseignant `/app/dashboard/teacher/*` | supports, évaluations, appel | `role:professor`, photo exigée, accès par affectation (`LearningAccess`). |
| Administration `/app/dashboard/admin/*` (≈250) | finances, scolarité, résultats, documents officiels, structure | Délégation + permission + périmètre facultaire. |
| Plateforme `/app/dashboard/platform/*` | délégation, pause de modules, cache des permissions | `role:super-admin` + permissions dédiées + mot de passe courant pour la délégation. |
| Stockage | `GET/PUT /storage/{path}` (disque local `serve`) | URL temporaire signée obligatoire (403 sinon, vérifié). |

## Surfaces d'attaque prioritaires

1. **Frontière facultaire** : tout identifiant (route ou corps) désignant une inscription, une offre, un niveau, une règle, un barème. → Balayage dynamique complet, une faille trouvée (SEC-V01).
2. **Opérations financières** : versements, affectations, remboursements, rapprochement bancaire, barèmes. → Verrous, clés d'opération, journal d'audit vérifiés ; contrôle à quatre yeux désactivé (SEC-V04).
3. **Liens envoyés hors de l'application** : emails, PDF, QR. → SEC-V02.
4. **Fichiers déposés** : pièces de candidature, justificatifs, copies, supports, photos. → Contrôle MIME réel (`finfo`), aperçu limité aux PDF/images, `nosniff`, CSP `sandbox` sur les aperçus de supports.
5. **Comptes privilégiés** : MFA TOTP disponible ; obligation à activer (SEC-V06).
6. **Navigateur** : XSS → aucune injection HTML brute trouvée ; CSP à nonce ajoutée (SEC-V03).
