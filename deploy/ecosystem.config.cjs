/* global module, process */
/**
 * Processus permanents de l'application, gérés par PM2 sur le VPS.
 *
 * Installation (une fois, en tant qu'utilisateur de déploiement) :
 *   pm2 start /srv/usk/current/deploy/ecosystem.config.cjs
 *   pm2 save
 *   pm2 startup systemd    # puis exécuter la commande sudo qu'il affiche
 *
 * Les chemins passent par le lien `current` : à chaque déploiement, `queue:restart`
 * et `reverb:restart` arrêtent proprement les processus, et PM2 les relance sur la nouvelle release.
 */
const APP = process.env.USK_APP_PATH || '/srv/usk/current';
const PHP = process.env.USK_PHP || '/usr/bin/php';

module.exports = {
    apps: [
        {
            name: 'usk-queue',
            script: `${APP}/artisan`,
            // Traite aussi la file `push` en secours, si le worker dédié est arrêté.
            args: 'queue:work --queue=default,push --tries=3 --timeout=120 --sleep=1',
            interpreter: PHP,
            cwd: APP,
            instances: 1,
            autorestart: true,
            max_restarts: 50,
            restart_delay: 2000,
            kill_timeout: 130000, // laisse un job en cours se terminer (timeout 120 s)
            out_file: `${APP}/storage/logs/pm2-queue.log`,
            error_file: `${APP}/storage/logs/pm2-queue-error.log`,
        },
        {
            // Notifications push (Whasend) : file dédiée, pour qu'une tâche longue (sauvegarde, PDF)
            // ne retarde jamais une notification. Les jobs fixent eux-mêmes leurs essais et délais.
            name: 'usk-queue-push',
            script: `${APP}/artisan`,
            args: 'queue:work --queue=push --tries=4 --timeout=30 --sleep=1',
            interpreter: PHP,
            cwd: APP,
            instances: 1,
            autorestart: true,
            max_restarts: 50,
            restart_delay: 2000,
            kill_timeout: 40000, // laisse un envoi en cours se terminer (timeout 30 s)
            out_file: `${APP}/storage/logs/pm2-queue-push.log`,
            error_file: `${APP}/storage/logs/pm2-queue-push-error.log`,
        },
        {
            name: 'usk-reverb',
            script: `${APP}/artisan`,
            args: 'reverb:start --host=127.0.0.1 --port=8080',
            interpreter: PHP,
            cwd: APP,
            instances: 1,
            autorestart: true,
            max_restarts: 50,
            restart_delay: 2000,
            kill_timeout: 10000,
            out_file: `${APP}/storage/logs/pm2-reverb.log`,
            error_file: `${APP}/storage/logs/pm2-reverb-error.log`,
        },
    ],
};
