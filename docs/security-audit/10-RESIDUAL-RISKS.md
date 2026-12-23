# Risques résiduels et limites de l'audit

Une suite de tests verte et un audit sans constat critique **ne prouvent pas** que l'application est sûre. Ce document liste ce qui reste ouvert et ce que l'audit n'a pas pu couvrir.

## 1. Risques ouverts

| ID | Gravité | Risque | Pourquoi il reste ouvert | Action proposée | Décideur |
| --- | --- | --- | --- | --- | --- |
| SEC-V06 | LOW | MFA obligatoire par défaut en production (lot A) et redemandée avant 32 opérations sensibles (lot E). Reste : TOTP non résistant à l'hameçonnage en temps réel | Évolution fonctionnelle | Clés FIDO2/WebAuthn pour le super-admin | Direction |
| SEC-V04 | MEDIUM | Un agent financier seul peut enregistrer, confirmer et rembourser | Activer le contrôle bloque les facultés à un seul agent | `FINANCE_DUAL_CONTROL=true` en production après vérification des effectifs | Direction financière |
| SEC-V02 | HIGH → résiduel LOW | Si le serveur web transmet un `Host` arbitraire | Corrigé dans l'application ; la configuration nginx n'a pas été vue | Serveur par défaut 444 (checklist) | Exploitation |
| SEC-V05 | LOW | Radiation newsletter sans preuve de possession de l'adresse | Le frontend n'utilise pas ces routes ; la limitation réduit l'abus | Lien de désinscription signé, ou retrait des routes si inutilisées | Communication |
| SEC-V07 | LOW | Blocage ciblé d'une connexion (verrou par email, 15–30 min) | Contrepartie de la protection contre le bourrage d'identifiants | Surveiller ; MFA réduirait le besoin de verrou agressif | — |
| SEC-V08 | LOW | Énumération des adresses à l'inscription et à la connexion | Messages explicites utiles aux utilisateurs ; limitation en place | Accepté | — |
| SEC-V11 | INFO | Certaines routes valident avant d'autoriser (422 au lieu de 403) | Aucune fuite ; autorisation garantie par les services | Autoriser en premier lors des prochaines évolutions | Équipe technique |
| SEC-V12 | INFO | Pas de durée absolue de session (chiffrement activé par défaut en production, lot A) | Configuration d'environnement | Durée réduite pour le personnel | Exploitation |
| SEC-V13 | INFO | Mots de passe : 8 caractères minimum, pas de contrôle des mots de passe compromis | Changement visible par les utilisateurs | 12 caractères pour les comptes privilégiés, `Password::uncompromised()` | Direction |
| SEC-V14 | INFO | Pas d'empreinte de clé d'hôte SSH dans le déploiement (actions désormais épinglées par SHA) | Valeur connue du seul exploitant | Renseigner `fingerprint` | Exploitation |
| SEC-V17 | LOW | Sauvegardes chiffrées et récupérables hors site (lot D), mais : chemin PostgreSQL testé avec des simulateurs de `pg_dump`/`pg_restore` (pas de PostgreSQL sur le poste) ; machine de récupération, stockage verrouillé et clés pas encore en place ; pas de purge des archives locales | Hébergement et décision | Valider en staging (sauvegarde réelle + `pg_restore` complet) ; mettre en place `backup-pull.sh` et la rétention | Exploitation |
| SEC-V16 | LOW | Détection applicative (lot C) neutralisable par un intrus maître du serveur ; journal non encore exporté ; pas de fail2ban ; conservation de `security_events` à décider | Hébergement et décision | Syslog distant, fail2ban sur `security.log`, supervision externe ; fixer la durée de conservation | Exploitation |
| SEC-V15 | LOW | Journal d'audit scellé (lot B). Reste : un intrus disposant d'`APP_KEY` **et** d'un accès propriétaire à la base peut réécrire la chaîne ; seule l'ancre reçue hors du serveur le révèle. Le déclencheur PostgreSQL n'a pas été exécuté localement (pas de PostgreSQL sur le poste d'audit) | Architecture | Destinataires d'ancre configurés et conservés hors serveur ; rôle PostgreSQL applicatif non propriétaire de la table ; exécuter `AuditChainTest` et la migration sur PostgreSQL en staging | Exploitation |
| — | LOW | `style-src 'unsafe-inline'` dans la CSP | Requis par les styles en ligne React/graphiques | Acceptable : les scripts restent strictement à nonce | — |

## 2. Limites de l'audit

Ce qui **n'a pas** été fait ou vérifié, et ne doit donc pas être considéré comme sûr :

1. **Production non inspectée** : nginx, PHP-FPM, PostgreSQL, pare-feu, SSH, droits fichiers, certificats, sauvegardes réelles. Les recommandations du [05](05-INFRASTRUCTURE-SECURITY.md) et de la [checklist](09-PRODUCTION-HARDENING-CHECKLIST.md) restent à valider sur place.
2. **Base de test SQLite**, alors que la production est sur PostgreSQL. Les contrôles d'accès et la logique métier sont identiques, mais les comportements de verrouillage concurrent (`lockForUpdate`) n'ont pas été éprouvés sous charge réelle PostgreSQL.
3. **Pas de test de charge ni de déni de service** (interdit par la mission).
4. **Balayages dynamiques bornés** : 55 routes GET × 8 comptes, 105 routes d'écriture × 7 comptes, ~70 sondes IDOR entre étudiants, sur les deux facultés de démonstration. Les routes non couvertes ont été revues statiquement seulement. Un nouveau type d'objet ou de rôle ajouté après l'audit n'est pas couvert.
5. **Revue statique non exhaustive ligne par ligne** : priorité aux contrôleurs, politiques, services financiers, téléversements, authentification et requêtes brutes. Les composants React ont été revus pour les puits XSS (`dangerouslySetInnerHTML`, URL dynamiques), pas intégralement.
6. **Dépendances** : `composer audit` et `npm audit` reflètent les bases d'avis au 10/12/2026 seulement.
7. **Facteur humain** (hameçonnage, partage de mots de passe, postes de travail du personnel) hors périmètre technique.
8. **Messagerie** : SPF, DKIM, DMARC du domaine d'envoi non vérifiés ; ils conditionnent la crédibilité des emails de réinitialisation et la lutte contre l'usurpation.

## 3. Recommandations de suivi

- Rejouer les tests de `tests/Feature/Security/` dans la CI (c'est déjà le cas puisqu'ils sont dans `tests/Feature`).
- Pour toute nouvelle route d'administration : un test « agent d'une autre faculté → 403 » sur le modèle de `AccessRuleFacultyScopeTest`.
- Nouvel audit ciblé après l'activation de l'obligation MFA et avant toute ouverture à de nouvelles facultés.
- Test d'intrusion externe sur l'environnement de production réel (avec autorisation écrite), qui couvrira la configuration serveur que cet audit n'a pas pu voir.
