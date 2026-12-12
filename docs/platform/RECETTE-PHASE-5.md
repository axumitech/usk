# Recette globale — console plateforme (phase 5, PR 12)

Recette du 12/12/2026 sur `main` après fusion des PR 0 à 11 (dernier commit `a44ec032`), dans le navigateur intégré, avec une copie locale de la base de démonstration. L'accès d'assistance y était activé (`SUPPORT_ACCESS_ENABLED=true`) pour être testé ; il reste désactivé par défaut.

## Comptes utilisés

| Rôle | Compte de démonstration |
| --- | --- |
| Super administrateur | `plateforme@usk.test` |
| Administrateur de l'université | `admin@usk.test` |
| Doyen | `dean.dr@usk.test` |
| Enseignant | `professeur.dpu@usk.test` |
| Étudiant | `etudiant.paye@usk.test` |

## Résultat

**Recette validée après trois corrections**, toutes livrées dans cette PR, avec leurs tests.

| Point vérifié | Résultat |
| --- | --- |
| Les 13 écrans de la console s'ouvrent (vue d'ensemble, établissement, identité visuelle, modules, sécurité, comptes et fiche compte, monitoring, journal, administrateurs, opérations, accès d'assistance, paramètres) | OK |
| Navigation entre sections (panneau « Console plateforme »), sur ordinateur et sur mobile | OK |
| Isolation du super administrateur : aucune page métier sans accès approuvé (403), aucune notification ni donnée scolaire dans les props partagées, fiche d'un compte étudiant sans donnée scolaire ni financière | OK |
| Administrateur : 43 pages d'administration ouvertes, console refusée (403) | OK |
| Doyen : 30 pages ouvertes, dont la structure universitaire ; console et accès d'assistance refusés | OK |
| Enseignant : 16 pages ouvertes ; console, accès d'assistance et structure refusés | OK |
| Étudiant : 18 pages ouvertes ; console et accès d'assistance refusés | OK |
| Accès d'assistance : demande, bandeau « en attente » chez l'administrateur, approbation, compte à rebours des deux côtés | OK |
| Pendant l'accès : 42 écrans d'administration lisibles, modifications refusées (403), page « Accès d'assistance » de l'université refusée au demandeur | OK |
| Révocation par l'université avec motif : accès fermé immédiatement | OK |
| Expiration : retour automatique à la console à l'échéance, accès refusé ensuite | OK après correction 3 |
| Traçabilité : 3 entrées d'audit (demande, approbation, révocation), 3 alertes de sécurité, 73 consultations journalisées | OK |
| Mobile (375 px) et thème sombre : console et espace étudiant lisibles, menu mobile fonctionnel | OK |
| Erreurs JavaScript dans la console du navigateur ; erreurs serveur | Aucune |

## Corrections apportées

1. **Structure universitaire hors des gardes du tableau de bord.** Les 11 routes de `routes/academic-structure.php` (dont 9 écritures) étaient déclarées hors du groupe `dashboard` : elles échappaient à la double authentification obligatoire et récente, et à la restriction de l'espace plateforme. Elles reçoivent désormais les mêmes gardes que le reste du tableau de bord. Un test de couverture échoue maintenant pour toute route `/app/dashboard` qui en serait privée.
2. **Menus d'administration absents pendant un accès d'assistance.** Les props partagées (`auth`) étaient calculées avant l'ouverture de la lecture : le super administrateur ne voyait que « Plateforme » dans la barre latérale. Elles sont maintenant évaluées au rendu, et le bandeau propose un lien « Console plateforme » pour revenir à la console.
3. **Écran d'administration encore affiché après l'expiration.** À l'échéance, la page était rechargée : le serveur refusait bien l'accès, mais le contenu déjà chargé restait visible derrière le message d'erreur. Le demandeur est désormais renvoyé directement vers la console.

## Points relevés, sans correction

- **Titre des alertes sensibles** : il reprenait la clé technique de l'action (« Changement de droits ou de protection : support_access_approved »). Corrigé après la recette : le titre du courriel et de l'incident affiche un libellé lisible (« … : accès d'assistance approuvé par l'université ») ; la clé reste dans le message. Les incidents déjà ouverts gardent leur ancien titre.
- **Boutons d'écriture visibles pendant l'accès d'assistance** : corrigé après la recette. Sur les écrans d'administration, les commandes de modification sont masquées pendant l'accès, et toute tentative restante est arrêtée avant l'envoi avec le message « Lecture seule » (le serveur la refusait déjà). Terminer l'accès depuis un écran d'administration ramène maintenant à la console au lieu d'afficher une erreur.

## Hors du périmètre de cette recette

Ces points demandent le serveur de production et restent à faire par l'équipe :

- vérifier l'état des secrets dans l'écran Paramètres ;
- créer le second compte de secours (la console signale « Compte de secours manquant ») ;
- premier test de restauration sur la machine distante et premier enregistrement de déploiement ;
- comparer le monitoring avec `top` et `df` sur le VPS ;
- faire valider par l'université la procédure `docs/platform/ACCES-ASSISTANCE.md` avant d'activer l'accès d'assistance.
