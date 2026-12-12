# Observabilité et alertes

`OPERATIONS_HTTP_LOG=true` active un identifiant de réponse `X-Request-ID`. Une réponse 5xx ou une durée supérieure à `OPERATIONS_HTTP_SLOW_MS` produit un événement `http.request.threshold` avec le nom de route, le statut et la durée. La durée ne couvre pas le transfert d’un flux après retour du middleware. Les logs d’erreur Laravel existants ont leur propre politique de collecte et doivent être expurgés avant export.

| Signal | Seuil initial à confirmer | Réaction |
| --- | --- | --- |
| HTTP | Échec répété de `/up`, hausse des 5xx, p95 hors SLO | Vérifier la release, le proxy et les dépendances. |
| SQL et Redis | Connexions proches de la limite, verrous ou erreurs de lecture | Distinguer saturation, transaction longue et indisponibilité. |
| Queue | Âge du job le plus ancien, échecs ou absence de worker | Vérifier la supervision et l’idempotence avant reprise. |
| Stockage | Espace faible, erreur de lecture ou écriture | Protéger les archives et suspendre les écritures touchées. |
| Sauvegarde | Dernière sauvegarde ou restauration hors objectif | Escalader à l’exploitation et tester la copie indépendante. |

La collecte et les destinataires d’alertes de production restent à configurer. Éviter les UUID documentaires, chemins et corps dans les métriques ou les logs du proxy.

## Monitoring de la console plateforme

L'écran **Monitoring** (`/app/dashboard/platform/monitoring`, super administrateur) s'appuie sur une collecte maison, sans service externe :

- chaque requête ajoute une ligne (statut, durée, nom de route) à `storage/framework/metrics/http-<minute>.log`, sans requête en base ; chaque exception rapportée est comptée par type ;
- `usk:metrics-collect` (chaque minute) agrège les minutes closes dans `metric_samples` et relève la charge, la mémoire (`/proc/meminfo`), le disque, la base (latence, taille ; connexions et verrous sur PostgreSQL), les files et les sessions ; puis il évalue les règles d'alerte ;
- `usk:metrics-aggregate` (chaque heure à h+5) calcule les agrégats horaires et purge : 48 h à la minute, 90 jours à l'heure ;
- une règle en alerte (base inaccessible, planificateur silencieux, file bloquée, tâche en échec, sauvegarde ancienne, taux de 5xx, disque, mémoire) ouvre un incident dans le Centre de sécurité et envoie une alerte, puis le résout seule au retour à la normale ; les seuils sont les variables `OPERATIONS_ALERT_*` ;
- `OPERATIONS_METRICS=false` coupe toute la collecte sans déploiement (après `php artisan config:cache`).

Recette sur le VPS : comparer la charge, la mémoire et le disque affichés avec `uptime`, `free -m` et `df -h` ; vérifier que `collector.ms` reste sous 200 ms.
