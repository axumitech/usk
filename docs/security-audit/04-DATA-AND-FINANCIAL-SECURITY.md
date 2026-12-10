# Sécurité des données et des opérations financières

## Intégrité financière (code inspecté)

| Exigence | Mise en œuvre constatée | Évaluation |
| --- | --- | --- |
| Transactions atomiques | `DB::transaction(..., 3)` sur paiements, affectations, remboursements, barèmes, rapprochement. | Conforme |
| Verrous de concurrence | `lockForUpdate` sur l'inscription, le profil, le versement et le remboursement avant toute écriture ; ordre de verrouillage documenté. Test d'intégration PostgreSQL `tests/Integration/PostgresConcurrencyTest.php`. | Conforme |
| Idempotence / rejeu | `operation_id` (versement), `operation_key` (remboursement, aide, inscription) : un rejeu renvoie l'opération existante ; une clé réutilisée avec d'autres données est refusée. | Conforme |
| Double paiement | Alerte « même montant, même type déjà confirmé » exigeant l'attestation de deux reçus distincts. | Conforme |
| Paiement confirmé immuable | Transitions bornées (`pending → confirmed|cancelled`, `confirmed → cancelled` sans remboursement en cours) ; un remboursement passe par demande → autorisation → décaissement avec référence unique. Pas de modification silencieuse du montant. | Conforme |
| Affectation | Montant ≤ disponible et ≤ reste dû, même devise, obligation de **la même inscription** (`$entry->obligations()->findOrFail`), pas de réécriture d'une affectation. | Conforme |
| Rapprochement bancaire | Aperçu stocké en session, lié à l'agent, expirant (30 min) ; chaque ligne retenue revérifie le périmètre du versement. | Conforme |
| Barèmes | Versionnés, activation tracée avec motif, périmètre facultaire vérifié (`FeeTariffService::authorize`). | Conforme |
| Traçabilité | `Audit::record` sur chaque opération (acteur, motif, avant/après). | Conforme ; journal applicatif modifiable par un DBA (voir recommandations). |
| Séparation des tâches | `dual_control` **désactivé** (SEC-V04). | **À activer** |
| Montants manipulés côté client | Montants recalculés côté serveur (`Money::cents`), barèmes appliqués côté serveur ; le frontend n'est jamais source de vérité. | Conforme |
| Exonérations / aides | `StudentFinanceService::adjust` sous autorisation de périmètre, motif obligatoire, révocation tracée. | Conforme |

### Recommandations financières

1. `FINANCE_DUAL_CONTROL=true` (au moins deux agents financiers habilités par faculté).
2. Journal d'audit **append-only** en PostgreSQL : révoquer `UPDATE`/`DELETE` sur `academic_audits` pour le rôle applicatif et exporter quotidiennement le journal vers un stockage externe en écriture seule (hachage chaîné possible).
3. Alerte quotidienne sur : remboursements exécutés, annulations de versements confirmés, aides > seuil, changements de barème.

## Données personnelles

| Donnée | Stockage | Exposition |
| --- | --- | --- |
| Identité, nationalité, email | `users`, `student_profiles` | Props Inertia limitées à l'utilisateur connecté (`HandleInertiaRequests::share`) ; listes staff filtrées par périmètre. |
| Pièces de candidature, justificatifs, copies, photos | Disque `local` privé (`storage/app/private`) | Téléchargement contrôlé (policy), `nosniff`, aperçu limité PDF/images, CSP sur aperçus. |
| Résultats officiels | Tables versionnées + documents PDF | Vérification publique par référence UUID (non devinable), limitée à 30/min. |
| Reçus | Instantané figé à la confirmation | Vérification publique sous URL **signée**. |
| Mots de passe | bcrypt (`hashed`) | Jamais sérialisés (`$hidden`). |

**Chiffrement au repos** : non applicatif. Recommandation ciblée plutôt que générale :
- chiffrer au niveau volume/disque (LUKS ou chiffrement du fournisseur) la base et `storage/app/private` ;
- cast `encrypted` pour le secret MFA (`two_factor_secret`) et, à l'avenir, les éventuels numéros d'identité ;
- **ne pas** chiffrer les colonnes de recherche (email, matricule) ni les montants, qui doivent rester indexables et agrégeables.

**En transit** : HTTPS imposé par le préflight, HSTS ajouté, WebSocket Reverb en `wss`.

## Base de données

- Requêtes : Eloquent/Query Builder ; toutes les expressions brutes (`whereRaw`, `orderByRaw`, `selectRaw`) relevées utilisent des liaisons paramétrées ou des constantes. **Aucune injection SQL trouvée.**
- Affectation de masse : modèles en `$fillable` ou `$guarded = ['id']` alimentés uniquement par des données validées ; les deux usages de `$request->all()` vers un service (`StructureController`) repassent par un `Validator` à liste blanche.
- Contraintes : unicité de l'email insensible à la casse (base), clés d'opération uniques, clés étrangères SQLite activées.
- Compte PostgreSQL : non vérifiable depuis le dépôt. Voir la checklist (rôle applicatif sans `SUPERUSER`, sans `CREATEROLE`, propriétaire distinct pour les migrations si possible).

## Exports

- `FinanceXlsx` écrit les cellules en chaînes en ligne : une valeur commençant par `=`, `+`, `-`, `@` n'est pas interprétée comme formule (**injection CSV/Excel neutralisée**).
- Exports soumis à `manage academic finance` et au périmètre facultaire.
- PDF (dompdf 3.1.6) générés à partir de vues Blade échappées ; chargement distant à vérifier désactivé (`isRemoteEnabled` par défaut `false`).
