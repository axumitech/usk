# Accès d'assistance — procédure

**État : à valider par l'université.** La fonctionnalité est livrée désactivée (`SUPPORT_ACCESS_ENABLED=false`). Elle ne
s'active qu'après accord écrit de l'université sur cette procédure.

## Principe

Le super administrateur de la plateforme n'a aucun accès aux données de l'université : la console ne montre que des
comptes, des journaux techniques et des indicateurs. Pour diagnostiquer un problème signalé par l'université (inscription
bloquée, écran en erreur, donnée incohérente), il peut **demander** à consulter l'espace d'administration. C'est
l'université qui décide.

| Règle | Valeur |
| --- | --- |
| Portée | Lecture seule des écrans d'administration |
| Toujours exclus | Toute modification, les pièces justificatives et photos, les fichiers, les exports, les documents générés (PDF, procès-verbaux, reçus) et l'écran d'approbation lui-même |
| Approbation | Un administrateur de l'université (rôle complet, portée sur tout l'établissement), jamais le demandeur |
| Durée | 1, 2 ou 4 heures, choisie à la demande ; l'accès se ferme seul à l'échéance |
| Demande non traitée | Ne peut plus être approuvée après 24 heures |
| Révocation | À tout moment par l'université ; le demandeur peut aussi y mettre fin |

## Déroulement

1. **Demande** (console, « Accès d'assistance ») : motif d'au moins 8 caractères, durée, mot de passe et double
   authentification récente. Les administrateurs de l'université reçoivent un courriel.
2. **Décision** (administration, « Administration système › Accès d'assistance ») : approuver (commentaire facultatif)
   ou refuser (motif obligatoire). Double authentification récente exigée.
3. **Accès** : un bandeau avec compte à rebours reste affiché chez le demandeur, et chez les administrateurs de
   l'université tant que l'accès dure. Toute tentative d'écriture est refusée par le serveur ; à l'écran, les
   commandes de modification (créer, modifier, supprimer, valider, exporter…) sont masquées, et une tentative
   restante est arrêtée avec le message « Lecture seule ».
4. **Fin** : expiration automatique, révocation par l'université, ou fin anticipée par le demandeur.

## Journalisation

- Journal d'audit scellé : demande, approbation, refus, révocation, fin anticipée, avec leurs motifs.
- Événements de sécurité : chaque écran consulté pendant l'accès (`support_access_used`, avec le nom de l'écran).
- Alertes de sécurité immédiates : demande, approbation et révocation. Le refus et la fin anticipée vont dans le
  rapport quotidien.

## Retour arrière

1. Révoquer toutes les autorisations en attente ou en cours :
   `php artisan usk:support-access-revoke-all --reason="Motif de la désactivation"`
2. Passer `SUPPORT_ACCESS_ENABLED=false` dans le `.env`, puis `php artisan config:cache`.

Même sans l'étape 1, la bascule rend aussitôt toutes les autorisations inopérantes ; la révocation garde la trace de
leur fin dans le journal d'audit.

## Points à valider par l'université

- La liste des écrans consultables (tous les écrans d'administration, hors fichiers et exports).
- Les approbateurs : administrateurs de l'université uniquement.
- Les durées proposées (1, 2 ou 4 heures).
- L'information des personnes concernées, si l'université le juge nécessaire.
