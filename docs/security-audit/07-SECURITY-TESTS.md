# Tests de sécurité

## 1. Référence avant modifications

Suite complète exécutée avant toute correction (`php -d memory_limit=2G vendor/bin/phpunit`) : **OK, 731 tests, 165 859 assertions** (4 min). `php artisan test` échoue par manque de mémoire avec la limite par défaut de 128 Mo ; ce n'est pas un défaut de l'application.

## 2. Tests automatisés ajoutés (`tests/Feature/Security/`)

| Fichier | Test | Ce qu'il prouve |
| --- | --- | --- |
| `AccessRuleFacultyScopeTest` | `test_faculty_officer_cannot_create_a_rule_for_another_faculty_or_the_whole_university` | Création d'une règle sur un niveau d'une autre faculté ou universelle → 403, aucune ligne créée (SEC-V01) |
| | `test_faculty_officer_cannot_deactivate_a_rule_outside_its_faculty` | Désactivation hors périmètre → 403, règle toujours active ; désactivation dans le périmètre → OK et auditée |
| | `test_faculty_officer_only_lists_its_rules_and_university_wide_ones` | La page ne divulgue pas les règles des autres facultés |
| | `test_institution_wide_administrator_keeps_university_wide_rules` | Non-régression : l'administrateur institutionnel garde la gestion des règles universelles |
| `HostHeaderPoisoningTest` | `test_password_reset_link_ignores_a_forged_host_header` | Lien de réinitialisation construit sur `APP_URL` malgré `Host: attaquant.example` (SEC-V02) |
| | `test_email_verification_link_ignores_a_forged_host_header` | Idem pour le lien signé de vérification |
| | `test_production_configuration_pins_the_root_url_by_default` | La protection est active par défaut en production |
| `SecurityHeadersTest` | `test_pages_carry_a_nonce_based_content_security_policy` | CSP à nonce, sans `unsafe-inline`/`unsafe-eval` pour les scripts, `object-src 'none'`, `frame-ancestors`, Permissions-Policy, pas de `X-Powered-By` (SEC-V03) |
| | `test_every_inline_script_of_the_pwa_shell_is_nonced` | Chaque `<script>` en ligne de la page porte le nonce de la réponse |
| | `test_hsts_is_sent_only_over_https` | HSTS uniquement en HTTPS |
| | `test_report_only_and_off_modes` | Modes de déploiement progressif |
| | `test_realtime_server_is_allowed_for_websocket_connections` | Reverb autorisé dans `connect-src` (pas de régression temps réel) |
| | `test_sandboxed_file_previews_keep_their_own_policy` | Les aperçus de fichiers conservent leur CSP `sandbox` |
| | `test_public_newsletter_endpoints_are_rate_limited` | 11e requête/minute → 429 (SEC-V05) |
| | `test_four_eyes_control_follows_the_environment` | `FINANCE_DUAL_CONTROL` pilote le contrôle à quatre yeux (SEC-V04) |
| `TwoFactorAuthenticationTest` (SEC-V06) | `test_totp_matches_the_rfc_6238_reference_vectors` | Algorithme conforme aux vecteurs officiels de la RFC 6238 |
| | `test_a_code_cannot_be_replayed_and_old_codes_are_refused` | Anti-rejeu et fenêtre de validité |
| | `test_password_alone_does_not_open_a_session_for_a_protected_account` | Mot de passe seul → aucune session ; code faux → retour sur l'écran du code ; bon code → connecté |
| | `test_an_accepted_code_is_refused_on_the_next_sign_in` | Un code intercepté ne sert pas deux fois |
| | `test_recovery_codes_work_once_and_are_audited` | Code de secours à usage unique, journalisé |
| | `test_repeated_wrong_codes_lock_the_challenge` | 5 codes faux → blocage, non réinitialisé en repassant le mot de passe |
| | `test_challenge_requires_a_recent_password_step` | Écran du code inaccessible sans mot de passe récent (expiration 5 min) |
| | `test_social_sign_in_also_requires_the_second_factor` | Pas de contournement par Google/Facebook |
| | `test_enrolment_needs_the_password_and_a_valid_code` | Enrôlement sous mot de passe, secret chiffré en base, jamais sérialisé |
| | `test_disabling_needs_the_password_and_a_code` | Désactivation sous mot de passe et code, journalisée |
| | `test_enforcement_sends_privileged_roles_to_enrolment_only_when_enabled` | Obligation par rôle, inactive par défaut ; étudiants non concernés |
| | `test_operator_reset_requires_a_reason_and_is_audited` | Réinitialisation par l'exploitation : motif obligatoire, journal |

**Résultat** : 27 tests, tous verts. **MFA** : en neutralisant l'interception de connexion et l'anti-rejeu, 6 des 12 tests échouent. Parcours vérifié dans le navigateur (enrôlement par QR code, code calculé par une implémentation Python indépendante, code faux refusé, connexion). **Preuve que les tests détectent la faille** : en retirant temporairement le correctif SEC-V01, 3 des 4 tests `AccessRuleFacultyScopeTest` échouent ; sans `PinApplicationUrl`, les emails contiennent `http://attaquant.example/…`.

## 3. Tests dynamiques (pentest contrôlé)

Environnement : copie isolée (`php artisan serve` sur `127.0.0.1:8765`, base SQLite jetable hors du dépôt, stockage séparé), données du seeder de démonstration (2 facultés : Droit et Santé publique, 51 comptes de test). Aucun service tiers, aucune donnée réelle, aucune opération destructive hors de cette base jetable.

| Campagne | Volume | Résultat |
| --- | --- | --- |
| Lecture inter-facultés (IDOR/BOLA) | 55 routes GET paramétrées × 8 comptes de Droit visant des ressources de Santé publique | **0 fuite** (403/404). Contrôle positif : les comptes de Santé publique y accèdent (200). |
| Écriture inter-facultés | 105 routes POST/PUT/PATCH/DELETE × 7 comptes, avec `Accept: application/json` pour distinguer 403 et 422 | **1 faille : SEC-V01** (création et désactivation de règles d'accès). Rejouée après correctif : 403, base inchangée. Quelques 422 avant 403 (SEC-V11, sans effet). |
| IDOR entre étudiants | ~70 sondes (dossiers, documents, reçus, paiements, soumissions, fichiers, demandes) d'un étudiant vers un autre | Tous 403/404 |
| Élévation verticale | 46 routes GET `/app/dashboard/admin/*` non paramétrées × 3 comptes (étudiant, professeur, candidat) | **138/138 → 403** |
| Fichiers servis | `/storage/*` sans signature, signature altérée, traversée `../` | 403 / 404 |
| Host header | `POST /app/forgot-password` avec `Host` forgé | Avant : lien empoisonné ; après : `APP_URL` (prouvé en test automatisé, le serveur de test n'envoyant pas de courrier) |
| CSP (navigateur) | ~30 pages publiques, étudiant, admin, enseignant ; injection d'un `<script>` dans le DOM | Script injecté **bloqué** ; **0 violation** sur les pages légitimes ; temps réel opérationnel |

Scripts utilisés (hors dépôt, dans le répertoire de travail temporaire de l'audit) : client authentifié avec gestion XSRF, balayages GET et écriture, sondes IDOR étudiant, rejeu SEC-V01 et SEC-V02.

## 4. Non-régression finale

| Contrôle | Commande | Résultat |
| --- | --- | --- |
| Suite PHP complète | `php -d memory_limit=2G vendor/bin/phpunit` | **OK, 801 tests, 166 806 assertions** après les lots A à F (731 existants + 70 nouveaux ; aucun test existant supprimé ni affaibli) |
| Rejeu après dernières retouches (import inutilisé, mise en forme) | `tests/Feature/Security` + les 26 fichiers touchant l'administration académique | **OK, 335 tests, 9 603 assertions** |
| Tests frontend | `npm run test:frontend` | **212/212** |
| Types | `npm run types` | OK |
| Lint | `npm run lint:check` | OK (0 avertissement) |
| Style PHP des fichiers créés | `vendor/bin/pint --test` | OK (les écarts de style de `AcademicAdministrationController.php` et `bootstrap/app.php` existaient avant l'audit et n'ont pas été reformatés pour garder un diff lisible) |
| Build de production | `npm run build` | OK (vérification uniquement : `public/build` est versionné, les fichiers produits ont été retirés pour laisser le dossier identique à HEAD ; le workflow de déploiement reconstruit les assets) |

**Seul test existant adapté** : `tests/Frontend/pwa-offline.test.mjs` extrayait le script de lancement PWA en cherchant la chaîne exacte `<script>`. La balise porte désormais un nonce CSP (`<script nonce="…">`). Seule l'extraction a été rendue tolérante aux attributs ; les assertions sont inchangées et repassent (comportement hors connexion vérifié).

## 5. Rejouer

```bash
php -d memory_limit=2G vendor/bin/phpunit tests/Feature/Security
```

```bash
php -d memory_limit=2G vendor/bin/phpunit
```

## 5. Lots A et B

| Test | Prouve |
| --- | --- |
| `TwoFactorAuthenticationTest::test_production_defaults_enforce_mfa_and_encrypt_sessions` | MFA obligatoire et sessions chiffrées par défaut en production, inchangées en local (indépendant du `.env` du poste) |
| `AuditChainTest` (13 tests) | Chaînage ; IP et navigateur enregistrés mais masqués ; refus applicatif et **refus en base** de modification/suppression ; détection d'une ligne modifiée, supprimée au milieu ou en fin, falsifiée avec une autre clé, d'une chaîne entièrement réécrite (ancre) ; lignes insérées hors application signalées puis scellées sur demande (et journalisées) ; scellement refusé si la chaîne est rompue ; rotation d'`APP_KEY` ; ancre envoyée par courriel, objet `[ALERTE]` en cas d'anomalie |

Mutation : neutraliser la vérification des empreintes fait échouer 3 tests sur 13. Les tests d'altération suppriment d'abord les déclencheurs SQLite pour simuler un intrus disposant d'un accès complet à la base. **Non exécuté** : le déclencheur PostgreSQL (pas de PostgreSQL sur le poste), à valider en staging.

## 6. Lot C

| Test (`IntrusionDetectionTest`) | Prouve |
| --- | --- |
| `test_failed_logins_are_recorded_with_their_origin` | Échec enregistré avec IP, navigateur, chemin, identifiant normalisé et motif ; pas d'alerte sous le seuil |
| `test_repeated_failures_from_one_address_raise_a_single_alert` | Seuil par adresse ; une seule alerte par fenêtre |
| `test_failures_on_a_privileged_account_alert_and_lockout_is_reported` | Seuil par compte privilégié uniquement ; verrouillage enregistré et signalé |
| `test_a_privileged_login_from_a_new_address_alerts_the_holder_and_the_security_team` | Pas d'alerte pour la première adresse, une adresse connue ou un compte non privilégié ; alerte au titulaire et à l'équipe sinon |
| `test_a_burst_of_access_denials_is_detected` | Chaque 403 enregistré avec son chemin ; rafale signalée |
| `test_privilege_changes_raise_an_immediate_alert_but_cancelled_ones_do_not` | Délégation admin signalée ; opération annulée sans alerte ; barème au rapport seulement |
| `test_second_factor_failures_and_privileged_password_resets_are_recorded` | Réinitialisation du mot de passe d'un compte privilégié signalée |
| `test_monitoring_failures_never_block_a_login` | La connexion aboutit même si la surveillance est en panne |
| `test_daily_digest_summarises_the_period_and_is_mailed` | Contenu et envoi du rapport quotidien |

## 7. Lot D

| Test (`EncryptedBackupTest`) | Prouve |
| --- | --- |
| `test_the_vault_round_trips_and_detects_any_alteration` | Chiffrement/déchiffrement sur plusieurs blocs ; refus d'une mauvaise clé, d'une archive altérée, tronquée ou complétée, sans sortie partielle ; jamais d'écrasement |
| `test_backup_is_encrypted_leaves_no_plaintext_and_restores_on_an_isolated_machine` | Archive chiffrée sans copie en clair ; pièce privée illisible dans l'archive ; ouverture et restauration vérifiées ; base en service intacte ; empreinte altérée refusée |
| `test_production_refuses_an_unencrypted_backup_and_alerts` | Sans clé publique : refus, événement `backup_failed`, alerte |
| `test_postgresql_is_dumped_without_exposing_the_password_and_checked_with_pg_restore` | Arguments de `pg_dump` sans mot de passe, environnement `PGPASSWORD`/`PGSSLMODE`, lecture du dump (simulateurs) |
| `test_a_missing_stale_or_altered_backup_raises_an_alert` | Alerte si aucune archive, archive trop ancienne ou empreinte incorrecte |
| `test_keygen_writes_the_secret_offline_and_never_replaces_a_key` | Clé secrète en droits 600, jamais remplacée |
| `test_deployment_backs_up_before_migrating_and_stops_if_the_backup_fails` | Le déploiement sauvegarde avant de migrer, sous `set -e` (retirer la ligne fait échouer le test) |
| `test_the_offsite_pull_never_overwrites_and_rejects_altered_archives` | Le script hors site ne remplace pas une bonne copie par une archive corrompue sur le serveur et signale une copie altérée |

## 8. Lot E

| Test (`StepUpAuthenticationTest`) | Prouve |
| --- | --- |
| `test_a_stolen_session_cannot_perform_a_sensitive_operation_without_a_fresh_code` | Délégation refusée sans effet, page de confirmation, code faux refusé et journalisé, bon code, retour à la page, opération réussie |
| `test_the_confirmation_expires` | Confirmation périmée après 10 minutes |
| `test_logging_in_with_the_second_factor_counts_as_a_fresh_confirmation` | Pas de double saisie juste après la connexion |
| `test_api_clients_get_a_clear_refusal` | 403 JSON avec `confirm_url` |
| `test_repeated_wrong_codes_close_the_session` | 5 échecs : session fermée, verrouillage journalisé |
| `test_ordinary_operations_and_accounts_without_mfa_are_unchanged` | Opérations ordinaires et comptes sans MFA inchangés (aucun test existant modifié) |
| `test_every_protected_operation_exists_and_is_a_write_route` | Chaque route listée existe, est une écriture et porte le middleware |

Parcours navigateur : voir [11](11-FORTIFICATION-DIAGNOSTIC.md#lot-e--fonctionnement). Base de test : la migration du lot B a scellé 1 787 lignes d'audit existantes et `usk:audit-verify` les déclare intègres.

## 9. Lot F

| Test (`UploadAntivirusTest`) | Prouve |
| --- | --- |
| `test_a_clean_file_reaches_the_controller` | Un fichier sain passe l'analyse et atteint le contrôleur |
| `test_an_infected_file_is_refused_recorded_and_alerted` | Fichier de test EICAR refusé (erreur sur le champ), événement `malware_blocked` avec la signature, courriel d'alerte |
| `test_an_unreachable_antivirus_refuses_uploads_by_default` | ClamAV injoignable : dépôt refusé et alerte ; accepté seulement si `fail_closed` est désactivé |
| `test_without_configuration_uploads_are_unchanged` | Sans `SECURITY_CLAMAV_SOCKET`, comportement identique à l'existant |
| `test_every_real_upload_route_goes_through_the_antivirus` | Toutes les routes des groupes `web` et `api` portent le middleware |

Par défaut, un clamd simulé répond comme ClamAV. Rejouer contre un vrai service : `USK_TEST_CLAMD_SOCKET=unix:///chemin/clamd.sock php vendor/bin/phpunit tests/Feature/Security/UploadAntivirusTest.php` (fait le 10/12/2026 avec ClamAV 1.5.5 et les signatures officielles : 5/5, détection consignée par clamd). Mutation : analyse neutralisée, 2 tests sur 5 échouent.

`SecurityHeadersTest` vérifie aussi `form-action 'self'` (retirer la directive fait échouer le test).

Analyses outillées, relancées après correction (détail dans [11](11-FORTIFICATION-DIAGNOSTIC.md#6-outils-demandés--exécution-lot-f-10122026)) : Gitleaks 0, Trivy 0, Semgrep 0 en mode bloquant, Larastan 0 hors ligne de base, `composer audit` 0, `npm audit --audit-level=high` 0. ZAP (serveur local seulement) : 0 alerte élevée.
