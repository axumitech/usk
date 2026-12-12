<?php

namespace App\Console\Commands;

use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\Operations\BackupLedger;
use App\Support\DatabaseBackups;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'usk:backup {--to= : Dossier recevant les sauvegardes (BACKUP_DIRECTORY, storage/app/backups par défaut)}
        {--trigger=cli : Origine inscrite au registre (schedule, console, cli, deploy)}
        {--run= : Demande de la console à reprendre (usk:backup-requests)}';

    private ?int $run = null;

    private ?BackupLedger $ledger = null;

    protected $description = 'Sauvegarder à chaud la base (SQLite ou PostgreSQL) et les fichiers, contrôler leur intégrité et les chiffrer.';

    public function handle(DatabaseBackups $backups, SecurityMonitor $monitor, BackupLedger $ledger): int
    {
        // Registre des sauvegardes (PR 7) : il observe la commande sans changer ce qu'elle produit.
        $this->ledger = $ledger;
        $this->run = $ledger->start(BackupLedger::BACKUP, (string) $this->option('trigger'), $this->option('run') ? (int) $this->option('run') : null);
        $key = (string) config('backup.public_key');
        if ($key === '' && config('backup.require_encryption')) {
            return $this->failed($monitor, 'BACKUP_PUBLIC_KEY absente : aucune sauvegarde en clair n’est conservée en production (php artisan usk:backup-keygen).');
        }
        try {
            $result = $backups->create($this->option('to') ?: config('backup.directory'));
            $location = $key !== '' ? $backups->seal($result['directory'], $key) : $result['directory'];
        } catch (\Throwable $exception) {
            return $this->failed($monitor, $exception->getMessage());
        }
        $ledger->finish($this->run, true, [
            'file' => basename($location), 'size_bytes' => is_file($location) ? (int) filesize($location) : null,
            'sha256' => is_file($location.'.sha256') ? strtok((string) file_get_contents($location.'.sha256'), ' ') : null,
            'engine' => $result['engine'], 'tables' => $result['tables'], 'files' => $result['files'], 'encrypted' => $key !== '',
        ]);
        $monitor->record('backup_completed', SecurityMonitor::INFO, context: ['file' => basename($location), 'engine' => $result['engine'], 'encrypted' => $key !== '']);
        $this->info('Sauvegarde vérifiée'.($key !== '' ? ' et chiffrée' : '').' : '.$location);
        $this->line($result['tables'].' tables ('.$result['engine'].'), '.$result['files'].' fichiers.');
        if ($key === '') {
            $this->warn('Sauvegarde NON chiffrée (BACKUP_PUBLIC_KEY absente) : acceptable en développement seulement.');
        }

        return self::SUCCESS;
    }

    private function failed(SecurityMonitor $monitor, string $message): int
    {
        $this->ledger?->finish($this->run, false, ['message' => $message]);
        $monitor->record('backup_failed', SecurityMonitor::CRITICAL, context: ['message' => $message]);
        $this->error('Sauvegarde non conservée : '.$message);

        return self::FAILURE;
    }
}
