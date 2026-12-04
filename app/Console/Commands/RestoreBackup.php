<?php

namespace App\Console\Commands;

use App\Support\SqliteBackups;
use Illuminate\Console\Command;

class RestoreBackup extends Command
{
    protected $signature = 'usk:restore {backup : Dossier de la sauvegarde} {target : Dossier neuf de restauration}';

    protected $description = 'Vérifier une sauvegarde SQLite et la restaurer dans un dossier neuf, sans toucher à la base en service.';

    public function handle(SqliteBackups $backups): int
    {
        try {
            $result = $backups->restore($this->argument('backup'), $this->argument('target'));
        } catch (\Throwable $exception) {
            $this->error('Restauration refusée : '.$exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Restauration vérifiée : '.$result['tables'].' tables, '.$result['rows'].' lignes.');
        $this->line('Base : '.$result['database']);
        $this->line('Fichiers : '.$result['files']);
        $this->line('Pour la mettre en service : arrêtez l’application, pointez DB_DATABASE vers cette base, replacez les fichiers dans storage/app, puis php artisan config:clear.');

        return self::SUCCESS;
    }
}
