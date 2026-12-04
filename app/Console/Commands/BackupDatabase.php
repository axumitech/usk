<?php

namespace App\Console\Commands;

use App\Support\SqliteBackups;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'usk:backup {--to= : Dossier recevant les sauvegardes (storage/app/backups par défaut)}';

    protected $description = 'Sauvegarder à chaud la base SQLite et les fichiers, avec contrôle d’intégrité.';

    public function handle(SqliteBackups $backups): int
    {
        try {
            $result = $backups->create($this->option('to') ?: storage_path('app/backups'));
        } catch (\Throwable $exception) {
            $this->error('Sauvegarde non conservée : '.$exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Sauvegarde vérifiée : '.$result['directory']);
        $this->line($result['tables'].' tables, '.$result['rows'].' lignes, '.$result['files'].' fichiers.');

        return self::SUCCESS;
    }
}
