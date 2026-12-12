<?php

return [
    'http_log' => (bool) env('OPERATIONS_HTTP_LOG', false),
    'http_slow_ms' => (int) env('OPERATIONS_HTTP_SLOW_MS', 500),

    /*
     * Monitoring maison (PR 6). OPERATIONS_METRICS=false coupe la collecte sans déploiement : plus aucune écriture par
     * requête ni par minute, l'écran affiche alors « Indisponible ».
     */
    'metrics' => [
        'enabled' => (bool) env('OPERATIONS_METRICS', true),
        'minute_retention_hours' => (int) env('OPERATIONS_METRICS_MINUTE_HOURS', 48),
        'hour_retention_days' => (int) env('OPERATIONS_METRICS_HOUR_DAYS', 90),
        // Au-delà, un échantillon est signalé comme ancien (la collecte ne tourne plus).
        'stale_minutes' => 5,
    ],

    /* Seuils des alertes de santé : chacune ouvre un incident, puis le résout automatiquement au retour à la normale. */
    'alerts' => [
        'disk_percent' => (int) env('OPERATIONS_ALERT_DISK_PERCENT', 85),
        'memory_percent' => (int) env('OPERATIONS_ALERT_MEMORY_PERCENT', 90),
        'error_rate_percent' => (float) env('OPERATIONS_ALERT_5XX_PERCENT', 5),
        'error_rate_min_requests' => (int) env('OPERATIONS_ALERT_5XX_MIN_REQUESTS', 20),
        'error_rate_minutes' => 5,
        'scheduler_silence_minutes' => (int) env('OPERATIONS_ALERT_SCHEDULER_MINUTES', 5),
        'queue_stuck_minutes' => (int) env('OPERATIONS_ALERT_QUEUE_MINUTES', 10),
    ],
];
