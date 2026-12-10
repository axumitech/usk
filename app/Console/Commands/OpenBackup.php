<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackups;
use App\Support\SqliteBackups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * À exécuter sur une machine isolée qui détient la clé secrète : déchiffre, contrôle le manifeste et, avec
 * --verify-restore, prouve que la base se restaure (SQLite : restauration complète ; PostgreSQL : lecture du dump).
 */
final class OpenBackup extends Command
{
    protected $signature = 'usk:backup-open {file : Sauvegarde chiffrée (.tar.uskbk)} {target : Dossier neuf}
        {--key-file= : Fichier de la clé secrète}
        {--verify-restore : Tester la restauration après déchiffrement}';

    protected $description = 'Déchiffrer une sauvegarde dans un dossier neuf, vérifier son intégrité et tester sa restauration.';

    public function handle(DatabaseBackups $backups, SqliteBackups $sqlite): int
    {
        $keyFile = (string) $this->option('key-file');
        if ($keyFile === '' || ! is_readable($keyFile)) {
            $this->error('Indiquez le fichier de la clé secrète avec --key-file.');

            return self::FAILURE;
        }
        try {
            $opened = $backups->open($this->argument('file'), $this->argument('target'), (string) file_get_contents($keyFile));
            $this->info('Sauvegarde déchiffrée et intègre ('.$opened['engine'].', '.$opened['files'].' fichiers) : '.$opened['directory']);
            if ($this->option('verify-restore')) {
                if ($opened['engine'] === 'pgsql') {
                    $tables = $backups->inspectDump($opened['directory'].'/database.pgdump');
                    $this->info("Dump PostgreSQL lisible : {$tables} tables de données.");
                    $this->line('Restauration complète, dans une base vide : pg_restore --no-owner --exit-on-error -d <base_de_test> '.$opened['directory'].'/database.pgdump');
                } else {
                    $restored = $sqlite->restore($opened['directory'], $opened['directory'].'-restauration');
                    File::deleteDirectory($opened['directory'].'-restauration');
                    $this->info('Restauration SQLite vérifiée : '.$restored['tables'].' tables, '.$restored['rows'].' lignes.');
                }
            }
        } catch (\Throwable $exception) {
            $this->error('Ouverture refusée : '.$exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
