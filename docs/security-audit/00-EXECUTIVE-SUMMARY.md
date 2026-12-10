# Audit de sécurité USK — Résumé exécutif

**Date :** 10 décembre 2026 · **Branche :** `fix/register-selects` (base `40a0830d`) · **Périmètre :** code applicatif Laravel 12 / React / Inertia, configuration et chaîne de déploiement présentes dans le dépôt. Les serveurs de production n'ont pas été touchés.

## Verdict

La plateforme présente un **niveau de sécurité applicative élevé pour un système de cette taille** : contrôle d'accès centralisé et testé, périmètre facultaire appliqué dans la quasi-totalité des services, opérations financières verrouillées, idempotentes et journalisées, fichiers privés servis sous contrôle. L'audit a néanmoins **confirmé deux vulnérabilités de gravité HIGH**, corrigées et couvertes par des tests, et une absence structurante : **l'authentification multifacteur pour les comptes privilégiés**, qui relève d'une décision de l'établissement.

Tous les tests passent ne signifie pas que l'application est « sûre » : les limites de l'audit sont décrites dans [10-RESIDUAL-RISKS.md](10-RESIDUAL-RISKS.md).

## Vulnérabilités confirmées

| ID | Gravité | Constat | État |
| --- | --- | --- | --- |
| SEC-V01 | **HIGH** | Un agent rattaché à une faculté (appariteur, doyen…) pouvait créer, désactiver et lister les **règles d'accès académiques d'une autre faculté**, ou des règles valables pour toute l'université (ex. masquer les résultats de tous les étudiants). Prouvé sur données de test. | **Corrigé**, testé |
| SEC-V02 | **HIGH** (conditionnel à l'hébergement) | **Empoisonnement des liens de réinitialisation du mot de passe et de vérification d'email** par l'en-tête `Host` : le jeton est envoyé à un domaine contrôlé par l'attaquant → prise de contrôle de compte. Prouvé par test automatisé. | **Corrigé**, testé |
| SEC-V03 | MEDIUM | Aucune Content-Security-Policy, ni HSTS, ni Permissions-Policy ; version PHP divulguée. | **Corrigé**, validé navigateur |
| SEC-V04 | MEDIUM | Contrôle à quatre yeux financier désactivé et non configurable : un même agent peut enregistrer puis confirmer un versement, demander puis autoriser un remboursement. | **Rendu configurable** ; activation = décision métier |
| SEC-V05 | LOW | API publique newsletter sans limitation de débit. | **Corrigé**, testé |
| SEC-V06 | HIGH (structurel) | Pas d'authentification multifacteur pour les comptes privilégiés. | **Implémenté et testé** ; obligation à activer (décision) |

Le registre complet (14 entrées, dont observations LOW/INFO) est dans [02-VULNERABILITY-REGISTER.md](02-VULNERABILITY-REGISTER.md).

Le diagnostic des protections exigées par l'établissement (MFA obligatoire, détection d'intrusion, données, journal inviolable, sauvegardes) et des outils d'analyse est dans [11-FORTIFICATION-DIAGNOSTIC.md](11-FORTIFICATION-DIAGNOSTIC.md).

## Ce qui a été vérifié dynamiquement

Sur une base SQLite isolée peuplée par le seeder de démonstration (2 facultés, 51 comptes, tous rôles), avec un serveur local :

- **55 routes GET paramétrées × 8 comptes** (doyen, vice-doyen, appariteur, admissions, finances, enseignant de Droit, étudiant, candidat) contre des ressources de la faculté de Santé publique : **0 fuite**. Contrôle positif : les comptes SP y accèdent.
- **105 routes d'écriture × 7 comptes** inter-facultés : seules les règles d'accès (SEC-V01) étaient exploitables. Les autres refusent (403/404) ou valident d'abord la saisie puis refusent l'action ; l'autorisation a été vérifiée dans le code des services concernés.
- **~70 tentatives IDOR étudiant → étudiant** (reçus, justificatifs, copies, absences, documents officiels, relevés, candidatures, pièces) : **toutes refusées** (403/404).
- Stockage privé `/storage/*` : signature exigée, traversée de chemin refusée.
- CSP : injection de script en ligne **bloquée** ; aucune violation sur les espaces public, étudiant, administration et enseignant.

## Décisions attendues de l'établissement

1. ~~Rendre la MFA obligatoire~~ : **décidé et appliqué (lot A)**, obligatoire par défaut en production ; journal d'audit scellé (lot B, SEC-V15). Configurer `SECURITY_AUDIT_ANCHOR_EMAILS`.
2. **Activer `FINANCE_DUAL_CONTROL=true`** en production (SEC-V04) : nécessite au moins deux agents financiers par faculté.
3. ~~Supprimer le code mort~~ : **fait** (SEC-V09, 44 fichiers non chargés supprimés ; `EnrollmentPolicy`, active, conservée).
4. Confirmer la configuration du serveur web (hôte par défaut qui rejette les `Host` inconnus) — défense complémentaire à SEC-V02.

## Résultats de non-régression

Voir [07-SECURITY-TESTS.md](07-SECURITY-TESTS.md). Base avant audit : 731 tests / 165 859 assertions, tous verts. Après corrections, MFA et lots A–F : **801 tests / 166 806 assertions, tous verts** ; Gitleaks, Trivy, Semgrep, Larastan, `composer audit` et `npm audit` relancés à 0 (document 11, § 6), 212/212 tests frontend, types, lint et build de production OK.
