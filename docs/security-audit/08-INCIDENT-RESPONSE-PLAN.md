# Plan de réponse aux incidents

À adapter et faire valider par la direction de l'université : les noms, numéros et délais ci-dessous sont des emplacements à compléter, pas des engagements.

## 1. Rôles

| Rôle | Responsabilité | Titulaire (à compléter) |
| --- | --- | --- |
| Responsable d'incident | Décide, coordonne, tient la chronologie | |
| Technicien d'astreinte | Accès VPS, GitHub, base ; exécute les mesures | |
| Référent finances | Évalue l'impact sur les versements et remboursements | |
| Référent académique | Évalue l'impact sur notes, résultats, inscriptions | |
| Communication | Messages aux étudiants, au personnel, aux autorités | |
| Délégué à la protection des données | Qualifie la violation de données personnelles, notifications | |

## 2. Gravité

| Niveau | Exemples | Délai de prise en charge |
| --- | --- | --- |
| P1 | Compte super-admin ou financier compromis, fuite de données étudiantes, modification frauduleuse de notes ou de paiements, serveur compromis | Immédiat |
| P2 | Compte du personnel compromis sans usage constaté, vulnérabilité exploitable signalée, indisponibilité prolongée | < 4 h |
| P3 | Compte étudiant compromis, tentative bloquée, vulnérabilité non exploitable | < 2 jours ouvrés |

## 3. Déroulé

### 3.1 Détection

Sources : **alertes `[Sécurité]`** et rapport quotidien, table `security_events` et `storage/logs/security-*.log` (connexions, échecs, refus, nouvelles adresses), journal d'audit applicatif, `storage/logs/laravel-*.log`, journaux nginx, alertes de supervision (5xx, 429 en rafale, échec du preflight), signalement d'un utilisateur, notification GitHub (secret ou dépendance).

### 3.2 Confinement (sans détruire de preuve)

**Avant toute action : copier les journaux et faire un `pg_dump` horodaté**, conservés hors du serveur.

| Situation | Mesure dans l'application | Mesure système |
| --- | --- | --- |
| Compte compromis | Désactiver le compte (`EnsureAccountActive` déconnecte les sessions ouvertes à la requête suivante) ; réinitialiser son mot de passe ; retirer temporairement ses rôles ; si l'attaquant a pu enrôler son propre téléphone, `php artisan usk:two-factor-reset <email> --reason="…"` | — |
| Perte du téléphone (MFA) | Vérifier l'identité hors ligne (présence physique ou rappel sur un numéro connu), puis `php artisan usk:two-factor-reset <email> --reason="qui, comment, quand"` ; la personne reconfigure son téléphone à la connexion suivante | — |
| Échecs répétés du second facteur | Consulter `two_factor_challenge_failed` (IP) : le mot de passe du compte est connu de l'attaquant → le faire changer immédiatement | — |
| Plusieurs comptes privilégiés | Désactiver les comptes concernés ; si nécessaire, vider la table `sessions` (déconnecte tout le monde, aucune donnée métier perdue) | — |
| Fraude financière | Geler les opérations : activer `FINANCE_DUAL_CONTROL=true`, puis `php artisan config:cache` ; identifier les opérations dans le journal d'audit (clé d'opération, auteur, horodatage) | — |
| `APP_KEY` divulguée | Voir §4 | Rotation |
| Serveur compromis | Mode maintenance (`php artisan down`) | Isoler la machine (pare-feu), **ne pas l'éteindre** avant copie, révoquer la clé SSH de déploiement dans GitHub |
| Secret GitHub divulgué | — | Révoquer et régénérer la clé SSH, mettre à jour `VPS_SSH_KEY` |

### 3.3 Investigation

- **D'abord** : `php artisan usk:audit-verify --anchor=<dernière ancre reçue par courriel>`. Une sortie en erreur (contenu modifié, séquence rompue, tête de chaîne incohérente, ancre non retrouvée) prouve une altération du journal : traiter alors le journal comme une preuve compromise et s'appuyer sur les ancres et les sauvegardes.
- Chronologie à partir de la table `academic_audits` (acteur, action, entité, motif, données, horodatage ; **IP et navigateur** pour les lignes écrites depuis le lot B) recoupée avec les journaux nginx et applicatifs.
- Ne jamais lancer `usk:audit-verify --seal-pending` pendant une investigation : il scelle les lignes non scellées et les rendrait indiscernables des écritures légitimes (la commande refuse si la chaîne est déjà rompue, mais pas si seules des lignes non scellées existent).
- Pour une modification de notes ou de paiements : comparer avec la dernière sauvegarde, sans restaurer par-dessus la base vivante.
- Conserver toutes les preuves en lecture seule ; consigner qui a eu accès à quoi.

### 3.4 Éradication et rétablissement

- Corriger la cause (code : branche dédiée, test qui reproduit, revue, déploiement normal via le workflow ; jamais de correctif direct sur le serveur).
- Corriger les données **par les écrans métier** (annulation, contre-passation, remboursement) pour que chaque correction soit elle-même tracée. Une restauration de base n'est envisagée que sur décision du responsable d'incident.
- Lever le mode maintenance, surveiller 48 h.

### 3.5 Notification

- Violation de données personnelles : qualification par le délégué à la protection des données, notification à l'autorité compétente et aux personnes concernées selon la réglementation applicable, dans les délais légaux.
- Étudiants ou personnel affectés : message factuel (ce qui s'est passé, ce qui est fait, ce qu'ils doivent faire).

### 3.6 Retour d'expérience

Dans les 10 jours : chronologie, cause, ce qui a bien ou mal fonctionné, actions préventives avec responsable et échéance. Mettre à jour ce plan et le registre [02](02-VULNERABILITY-REGISTER.md).

## 4. Rotation de `APP_KEY`

La clé chiffre les cookies et certains champs, et signe les URL (vérification d'email, fichiers). La changer brutalement rend illisibles les données chiffrées existantes.

1. Ajouter l'ancienne clé dans `APP_PREVIOUS_KEYS`, générer la nouvelle dans `APP_KEY` (`shared/.env`).
2. `php artisan config:cache`, redémarrer PHP-FPM, `queue:restart`, `reverb:restart`.
3. Les sessions et liens signés existants deviennent invalides (comportement attendu).
4. Re-chiffrer progressivement les données si nécessaire, puis retirer l'ancienne clé.
5. **MFA** : les secrets TOTP restent lisibles grâce à `APP_PREVIOUS_KEYS`, mais les **codes de secours sont invalidés** (empreintes liées à la clé) : demander aux titulaires de régénérer leurs codes depuis « Mon compte ».
6. **Journal d'audit** : les lignes scellées avec l'ancienne clé restent vérifiables tant qu'elle figure dans `APP_PREVIOUS_KEYS`. **Ne jamais retirer** l'ancienne clé de cette liste sans conserver une copie hors ligne : sans elle, `usk:audit-verify` signalerait toutes les lignes anciennes comme modifiées.

## 5. Contacts et accès d'urgence (à compléter)

- Hébergeur (VPS) : support, accès console de secours.
- Registraire du domaine et DNS.
- Fournisseur de messagerie (MAIL_MAILER).
- Administrateurs du dépôt GitHub.

## 6. Exercice

Un exercice sur table par semestre (scénario : agent financier hameçonné), un test de restauration de sauvegarde **par mois** sur machine isolée (`usk:backup-open --verify-restore`, puis `pg_restore` complet dans une base vide et comparaison des comptages), consigné.

**Rançongiciel** : ne jamais restaurer depuis le serveur compromis. Repartir des copies hors site (`backup-pull.sh`, stockage verrouillé), les déchiffrer sur une machine saine avec la clé secrète hors ligne, vérifier le journal d'audit restauré (`usk:audit-verify --anchor=…`) avant la remise en service.
