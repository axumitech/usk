# Récupération de l'accès super administrateur

Procédure à suivre quand plus aucun super administrateur ne peut entrer dans la console plateforme. À relire et faire valider par la direction ; les noms ci-dessous sont à compléter (arbitrage 5).

## 1. Règle de secours

La plateforme garde **au moins deux super administrateurs actifs**. La console refuse de suspendre un super administrateur si cette suspension en laisserait moins de deux, et personne ne peut suspendre son propre compte. L'écran « Comptes et sessions » signale en permanence s'il y a moins de deux comptes actifs, ou si l'un d'eux n'a pas la double authentification.

| Compte de secours | Titulaire (désigné le 12/12/2026) | Double authentification | Codes de secours hors ligne (lieu) |
| --- | --- | --- | --- |
| Super administrateur 1 | Espoir Mulela | Téléphone personnel | À consigner par le titulaire (lieu seulement, jamais les codes) |
| Super administrateur 2 | Jean-Michel Losembe | Téléphone personnel | À consigner par le titulaire (lieu seulement, jamais les codes) |

Avant la mise en production : chaque titulaire a son propre compte (adresse personnelle, pas de compte partagé), active la double authentification et imprime ses codes de secours.

Les comptes se créent sur le serveur, un par titulaire (la console ne peut pas créer de super administrateur) :

```
php artisan usk:platform-admin-add adresse@exemple.org --first-name="Prénom" --last-name="Nom" --reason="Compte de secours décidé par la direction" --show-links
```

La commande demande confirmation, envoie une invitation (le titulaire choisit lui-même son mot de passe), s'inscrit dans le journal d'audit et déclenche une alerte. Le super administrateur de démonstration (`plateforme@usk.test`), s'il existe, est désactivé au premier compte créé. La vue d'ensemble et l'écran « Comptes et sessions » affichent « Compte de secours manquant » tant que ces deux comptes ne sont pas actifs avec double authentification.

Les deux titulaires sont deux personnes distinctes. Chacune garde ses codes de secours imprimés dans un lieu sûr, séparé de son téléphone.

## 2. Situations et marche à suivre

Toutes les commandes se lancent sur le serveur, dans le dossier de l'application, par une personne qui y a un accès SSH. Chacune demande un motif et une confirmation, et chaque exécution est inscrite dans le journal d'audit scellé et signalée en alerte.

| Situation | Marche à suivre |
| --- | --- |
| Un super administrateur a perdu son téléphone | Il se connecte avec un code de secours, puis reconfigure son téléphone depuis « Mon compte ». Sans code de secours : l'autre super administrateur vérifie son identité hors ligne, puis l'exploitation lance `php artisan usk:two-factor-reset <email> --reason="qui a vérifié, comment, quand"`. |
| Un super administrateur a été suspendu par erreur | L'autre super administrateur le réactive depuis « Comptes et sessions ». |
| Les deux super administrateurs sont bloqués (suspendus, ou téléphones et codes perdus) | 1. Vérifier l'identité de la personne hors ligne (présence physique ou rappel sur un numéro connu). 2. `php artisan usk:platform-recover <email> --reason="…"` si le compte est suspendu. 3. `php artisan usk:two-factor-reset <email> --reason="…"` si la double authentification est perdue. 4. La personne se connecte, reconfigure son téléphone, puis vérifie le journal d'audit et le Centre de sécurité. |
| Un compte super administrateur est compromis | L'autre super administrateur le suspend depuis la console (sessions, jetons et « se souvenir de moi » fermés immédiatement). S'il ne reste plus qu'un compte, appliquer le plan de réponse aux incidents (`08-INCIDENT-RESPONSE-PLAN.md`) et désigner un nouveau second compte. |

## 3. Après une récupération

- Relire dans le Centre de sécurité les actions `platform_account_recovered` et `two_factor_reset`, et les connexions qui les suivent.
- Vérifier que deux super administrateurs actifs, avec double authentification, sont de nouveau en place.
- Consigner l'événement (qui, quand, pourquoi) dans le registre des incidents.
