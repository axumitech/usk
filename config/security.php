<?php

/*
| Protections HTTP transverses (audit de sécurité, docs/security-audit).
| Chaque valeur peut être ajustée par l'environnement sans modifier le code.
*/

$production = env('APP_ENV') === 'production';

return [
    // Les liens envoyés par email, PDF ou QR code sont construits sur APP_URL et jamais sur l'en-tête Host reçu (SEC-V02).
    'pin_root_url' => (bool) env('SECURITY_PIN_ROOT_URL', $production),

    // Hôtes acceptés en plus du domaine d'APP_URL et de ses sous-domaines (expressions régulières, séparées par des virgules).
    // Le filtrage n'est jamais appliqué en environnement local ni pendant les tests.
    'trusted_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_TRUSTED_HOSTS', ''))))),

    // Content-Security-Policy : enforce, report-only ou off.
    'csp' => env('SECURITY_CSP', 'enforce'),

    // Origines supplémentaires autorisées par la CSP (séparées par des espaces), par exemple un CDN d'images.
    'csp_img_src' => env('SECURITY_CSP_IMG_SRC', ''),
    'csp_frame_src' => env('SECURITY_CSP_FRAME_SRC', 'https://www.youtube-nocookie.com https://www.youtube.com https://player.vimeo.com https://www.google.com https://maps.google.com'),

    // Origines supplémentaires autorisées pour les connexions (XHR, WebSocket), séparées par des espaces.
    'csp_connect_src' => env('SECURITY_CSP_CONNECT_SRC', ''),

    // Serveur temps réel vu par le navigateur (mêmes variables que le build Vite).
    'realtime' => [
        'host' => env('VITE_REVERB_HOST'),
        'port' => env('VITE_REVERB_PORT'),
        'scheme' => env('VITE_REVERB_SCHEME'),
    ],

    // HSTS n'est émis que sur une requête HTTPS et hors environnement local.
    'hsts' => (bool) env('SECURITY_HSTS', true),
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

    /*
     * Vérification en deux étapes (SEC-V06). Disponible pour tout le personnel depuis « Mon compte ».
     * `enforce` : les rôles listés doivent l'activer avant d'accéder au tableau de bord. Vrai par défaut en production
     * (décision de l'établissement, lot A) : sans MFA, ces comptes n'ont accès qu'à « Mon compte » pour l'activer.
     */
    'mfa' => [
        'enforce' => (bool) env('SECURITY_MFA_ENFORCE', $production),
        'required_roles' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'SECURITY_MFA_REQUIRED_ROLES',
            'super-admin,admin,rector,academic-secretary,dean,vice-dean,registrar,admissions-officer,finance-officer'
        ))))),
        'challenge_ttl' => 300,
        'max_attempts' => 5,
        'lockout_seconds' => 900,
        /*
         * Revalidation (lot E) : un compte doté de la MFA ressaisit un code avant ces opérations si sa dernière
         * vérification date de plus de `step_up_seconds`. Opérations à fort impact et peu fréquentes uniquement.
         */
        'step_up_seconds' => (int) env('SECURITY_MFA_STEP_UP_SECONDS', 600),
        'step_up_routes' => [
            // Droits, comptes et plateforme
            'dashboard.platform.delegate', 'dashboard.platform.module', 'dashboard.platform.institution', 'dashboard.platform.institution.status', 'dashboard.platform.security.export', 'dashboard.platform.security.incident', 'dashboard.platform.accounts.suspend', 'dashboard.platform.accounts.reactivate', 'dashboard.platform.accounts.revoke', 'dashboard.platform.backups.request', 'dashboard.platform.backups.restore-test', 'dashboard.platform.refresh', 'dashboard.platform.branding.draft', 'dashboard.platform.branding.publish', 'dashboard.platform.branding.rollback', 'dashboard.platform.settings.update', 'dashboard.platform.support.request', 'dashboard.platform.support.end', 'dashboard.admin.support-access.approve', 'dashboard.admin.support-access.refuse', 'dashboard.admin.support-access.revoke',
            'dashboard.admin.accounts.store', 'dashboard.admin.accounts.access', 'dashboard.admin.accounts.activation', 'dashboard.admin.accounts.identity',
            'dashboard.admin.professors.account', 'dashboard.admin.student-academic.account', 'dashboard.admin.student-academic.profile.password',
            'dashboard.admin.student-academic.rules', 'dashboard.admin.student-academic.rules.deactivate',
            // Finances
            'dashboard.admin.finance.refund', 'dashboard.admin.finance.refunds.status', 'dashboard.admin.finance.reconciliation.commit',
            'dashboard.admin.finance.tariffs', 'dashboard.admin.finance.tariffs.update', 'dashboard.admin.finance.tariffs.activate',
            'dashboard.admin.finance.tariffs.amount', 'dashboard.admin.finance.tariffs.apply',
            'dashboard.admin.student-academic.adjustments', 'dashboard.admin.student-academic.adjustments.revoke',
            'dashboard.admin.student-academic.payments.status',
            // Résultats et documents officiels
            'dashboard.admin.results.transition', 'dashboard.admin.results.decision', 'dashboard.admin.results.approve-rule',
            'dashboard.admin.student-academic.unit-results.update', 'dashboard.admin.student-academic.publish',
            'dashboard.admin.assessments.correct', 'dashboard.admin.official-documents.issue', 'dashboard.admin.official-documents.revoke-result',
        ],
    ],

    /*
     * Antivirus (lot F) : service clamd local. Vide = désactivé (développement). En production :
     * unix:///var/run/clamav/clamd.ctl (Debian/Ubuntu, paquet clamav-daemon). `fail_closed` : refuser les dépôts si
     * l'antivirus ne répond pas, plutôt que d'accepter un fichier non analysé.
     */
    'antivirus' => [
        'socket' => (string) env('SECURITY_CLAMAV_SOCKET', ''),
        'fail_closed' => (bool) env('SECURITY_CLAMAV_FAIL_CLOSED', true),
        'timeout' => 15,
    ],

    /*
     * Détection d'intrusion (lot C) : destinataires des alertes immédiates et du rapport quotidien, seuils de détection.
     */
    'monitoring' => [
        'alert_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_ALERT_EMAILS', ''))))),
        'notify_account_holder' => (bool) env('SECURITY_NOTIFY_NEW_IP', true),
        'new_ip_lookback_days' => 180,
        'failed_logins_per_ip' => ['count' => 10, 'minutes' => 15],
        'failed_logins_per_account' => ['count' => 5, 'minutes' => 15],
        'access_denied_per_actor' => ['count' => 10, 'minutes' => 10],
        // Conservation des événements de sécurité (arbitrage 3). Le journal d'audit scellé n'est jamais purgé (arbitrage 2).
        'retention_months' => (int) env('SECURITY_EVENTS_RETENTION_MONTHS', 12),
    ],

    /*
     * Journal d'audit scellé (lot B) : destinataires de l'ancre quotidienne, hors du serveur (adresses séparées par des virgules).
     */
    'audit' => [
        'anchor_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_AUDIT_ANCHOR_EMAILS', ''))))),
    ],
];
