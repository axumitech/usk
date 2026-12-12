<?php

return [
    /*
     * Paramètres globaux (PR 10). PLATFORM_SETTINGS_OVERRIDES=false ignore les valeurs enregistrées depuis la console
     * et revient à celles de config/* et du .env, sans déploiement ni perte des valeurs enregistrées.
     */
    'settings_overrides' => (bool) env('PLATFORM_SETTINGS_OVERRIDES', true),

    /*
     * Accès d'assistance (PR 11). Désactivé tant que la procédure n'est pas validée par l'université
     * (docs/platform/ACCES-ASSISTANCE.md). Le passer à false rend aussitôt inopérantes toutes les autorisations.
     */
    'support_access' => [
        'enabled' => (bool) env('SUPPORT_ACCESS_ENABLED', false),
        // Durées proposées au demandeur, en minutes (4 heures au plus).
        'durations' => [60, 120, 240],
        // Une demande non traitée dans ce délai ne peut plus être approuvée.
        'pending_hours' => 24,
    ],
];
