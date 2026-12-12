<?php

return [
    /*
     * Paramètres globaux (PR 10). PLATFORM_SETTINGS_OVERRIDES=false ignore les valeurs enregistrées depuis la console
     * et revient à celles de config/* et du .env, sans déploiement ni perte des valeurs enregistrées.
     */
    'settings_overrides' => (bool) env('PLATFORM_SETTINGS_OVERRIDES', true),
];
