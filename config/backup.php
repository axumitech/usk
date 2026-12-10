<?php

$production = env('APP_ENV') === 'production';

/*
 * Sauvegardes (lot D). La clé publique seule est sur le serveur : il chiffre sans pouvoir relire.
 * La clé secrète (usk:backup-keygen) est conservée hors ligne par au moins deux responsables.
 */
return [
    'directory' => env('BACKUP_DIRECTORY', storage_path('app/backups')),
    'public_key' => env('BACKUP_PUBLIC_KEY'),
    // En production, aucune sauvegarde en clair n'est conservée : sans clé publique, usk:backup échoue et alerte.
    'require_encryption' => (bool) env('BACKUP_REQUIRE_ENCRYPTION', $production),
    // Au-delà, usk:backup-check alerte l'équipe de sécurité (sauvegarde quotidienne + marge).
    'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),
    'pg_dump' => env('BACKUP_PG_DUMP', 'pg_dump'),
    'pg_restore' => env('BACKUP_PG_RESTORE', 'pg_restore'),
];
