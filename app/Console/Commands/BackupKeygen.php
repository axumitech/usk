<?php

namespace App\Console\Commands;

use App\Support\BackupVault;
use Illuminate\Console\Command;

/** Crée la paire de clés des sauvegardes : la publique va dans BACKUP_PUBLIC_KEY, la secrète part hors ligne. */
final class BackupKeygen extends Command
{
    protected $signature = 'usk:backup-keygen {secret-file : Fichier NEUF recevant la clé secrète (support amovible, coffre), jamais sur le serveur}';

    protected $description = 'Générer la paire de clés de chiffrement des sauvegardes.';

    public function handle(): int
    {
        $file = (string) $this->argument('secret-file');
        if (file_exists($file)) {
            $this->error('Ce fichier existe déjà : aucune clé n’est jamais remplacée.');

            return self::FAILURE;
        }
        $keys = BackupVault::keypair();
        if (@file_put_contents($file, $keys['secret']."\n", LOCK_EX) === false) {
            $this->error('Écriture impossible : '.$file);

            return self::FAILURE;
        }
        chmod($file, 0600);
        $this->info('Clé secrète écrite dans '.$file.' (droits 600).');
        $this->line('Mettez cette ligne dans le .env du serveur :');
        $this->line('BACKUP_PUBLIC_KEY='.$keys['public']);
        $this->warn('Conservez la clé secrète HORS du serveur, en deux exemplaires. Sans elle, aucune sauvegarde ne peut être relue.');

        return self::SUCCESS;
    }
}
