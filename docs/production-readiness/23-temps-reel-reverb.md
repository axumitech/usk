# Temps réel avec Laravel Reverb

Quand une donnée change pour un utilisateur, sa page ouverte se met à jour sans qu’il la recharge. Exemples :

- l’étudiant dépose un justificatif → la file de l’agent financier se met à jour ;
- l’agent valide le versement → le solde de l’étudiant change sous ses yeux ;
- les résultats, les documents, les annonces, les admissions… suivent le même chemin.

## Comment ça marche

1. Chaque action métier enregistre déjà une **notification** pour les bonnes personnes (`app/Notifications`).
2. À chaque notification enregistrée, `AppServiceProvider::broadcastDataChanges()` émet `App\Events\UserDataChanged`
   sur le canal privé `App.Models.User.{id}` de son destinataire.
3. Le navigateur (`resources/js/components/system/RealtimeSync.tsx`) écoute ce canal et recharge la page ouverte,
   en conservant le défilement et les formulaires en cours.

Le signal ne contient **aucune donnée métier**, seulement le type de notification. La page relit ses informations
par une requête authentifiée ordinaire, avec les contrôles d’accès habituels. Un utilisateur ne peut écouter que
son propre canal (`routes/channels.php`).

Le signal part **par la file d’attente, après validation de la transaction**. Si Reverb est arrêté, l’opération
d’origine (paiement, note…) n’est ni bloquée ni annulée : seul l’affichage instantané manque, et le rafraîchissement
toutes les 30 secondes déjà en place prend le relais.

Une nouvelle fonctionnalité qui notifie ses utilisateurs devient temps réel sans code supplémentaire.

## Mise en service sur le VPS

### 1. Variables d’environnement

Deux adresses différentes :

- **Laravel → Reverb** (publication des événements) : en interne, sans passer par Internet.
- **Navigateur → Reverb** : par Nginx en HTTPS, adresse intégrée au JavaScript au moment du build.

Dans `shared/.env` du serveur :

```dotenv
BROADCAST_CONNECTION=reverb
QUEUE_CONNECTION=database   # ou redis ; un worker doit tourner (déjà requis)

REVERB_APP_ID=<aléatoire>
REVERB_APP_KEY=<aléatoire>
REVERB_APP_SECRET=<aléatoire, secret>
# Publication côté serveur : directement vers le processus Reverb.
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=usk.axumindustries.com
```

Générer les identifiants, par exemple : `openssl rand -hex 16`.

Pour le navigateur, le workflow de déploiement lit les **variables** de l’environnement GitHub `production`
(pas des secrets : ces valeurs sont publiques) et les passe à `npm run build` :

| Variable | Valeur |
|---|---|
| `VITE_REVERB_APP_KEY` | même valeur que `REVERB_APP_KEY` |
| `VITE_REVERB_HOST` | `usk.axumindustries.com` |
| `VITE_REVERB_PORT` | `443` |
| `VITE_REVERB_SCHEME` | `https` |

Sans `VITE_REVERB_APP_KEY` au moment du build, le navigateur n’ouvre aucune connexion.

Puis `php artisan config:cache`.

### 2. Processus permanents (PM2)

La file d’attente et Reverb sont décrits dans [`deploy/ecosystem.config.cjs`](../../deploy/ecosystem.config.cjs).
Une fois, avec l’utilisateur de déploiement :

```bash
pm2 start /srv/usk/current/deploy/ecosystem.config.cjs
pm2 save
pm2 startup systemd   # puis exécuter la commande sudo affichée
```

Le workflow de déploiement lance `queue:restart` et `reverb:restart` : les deux processus s’arrêtent proprement
et PM2 les relance sur la nouvelle release. Suivi : `pm2 status`, `pm2 logs usk-reverb`.
Prévoir une limite de descripteurs suffisante pour Reverb (`LimitNOFILE=10000` dans l’unité systemd de PM2).

### 3. Nginx : relayer la connexion WebSocket en HTTPS

**Attention : les pages de l’application sont aussi sous `/app/…`** (`/app/login`, `/app/dashboard`).
Un bloc `location /app` enverrait tout le site vers Reverb. Relayer uniquement le chemin exact de la connexion,
qui contient la clé Reverb (32 caractères aléatoires) :

```nginx
location = /app/<REVERB_APP_KEY> {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Scheme $scheme;
    proxy_set_header SERVER_PORT $server_port;
    proxy_set_header REMOTE_ADDR $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_read_timeout 120s;
    proxy_pass http://127.0.0.1:8080;
}
```

Le port 8080 reste fermé vers l’extérieur : seul Nginx y accède. Si la clé change, mettre à jour ce bloc,
la variable GitHub `VITE_REVERB_APP_KEY`, puis redéployer.

### 4. Vérifier

1. Ouvrir l’espace d’un étudiant dans un navigateur, l’espace finances dans un autre.
2. Déposer un justificatif côté étudiant : la file de l’agent se met à jour en une à trois secondes.
3. Valider le justificatif : le solde de l’étudiant change sans recharger.
4. Dans les outils du navigateur (onglet Réseau, filtre WS), une connexion `wss://<domaine>/app/…` est ouverte.

Le délai dépend surtout du worker de file d’attente ; avec Redis il devient quasi instantané.

## Dépannage

| Symptôme | Cause probable |
|---|---|
| Aucune connexion WS dans le navigateur | Variable GitHub `VITE_REVERB_APP_KEY` vide au moment du build |
| Connexion refusée / erreur 502 | Reverb arrêté, ou bloc Nginx `/app/<clé>` absent ou avec une autre clé |
| Connexion ouverte mais rien ne bouge | Worker de file d’attente arrêté, ou `BROADCAST_CONNECTION` différent de `reverb` |
| Erreur 403 sur `/broadcasting/auth` | Session expirée : se reconnecter |
