<?php

namespace App\Console\Commands;

use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Support\DatabaseBackups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Alerte si la dernière sauvegarde chiffrée est trop ancienne, absente ou altérée (lot D). */
final class CheckBackups extends Command
{
    protected $signature = 'usk:backup-check';

    protected $description = 'Vérifier la fraîcheur et l’empreinte de la dernière sauvegarde chiffrée.';

    public function handle(SecurityMonitor $monitor): int
    {
        $directory = (string) config('backup.directory');
        $files = collect(is_dir($directory) ? File::glob($directory.'/*'.DatabaseBackups::EXTENSION) : [])->sortBy(fn ($file) => filemtime($file));
        $latest = $files->last();
        $maxHours = (int) config('backup.max_age_hours');
        $problem = match (true) {
            $latest === null => 'Aucune sauvegarde chiffrée dans '.$directory.'.',
            filemtime($latest) < now()->subHours($maxHours)->getTimestamp() => 'Dernière sauvegarde chiffrée trop ancienne ('.date('Y-m-d H:i', filemtime($latest)).', limite '.$maxHours.' h).',
            ! is_file($latest.'.sha256') || ! hash_equals(strtok((string) file_get_contents($latest.'.sha256'), ' '), hash_file('sha256', $latest)) => 'Empreinte absente ou incorrecte : '.basename($latest).'.',
            default => null,
        };
        if ($problem !== null) {
            $monitor->record('backup_stale', SecurityMonitor::CRITICAL, context: ['message' => $problem]);
            $this->error($problem);

            return self::FAILURE;
        }
        $this->info('Dernière sauvegarde chiffrée : '.basename($latest).' ('.date('Y-m-d H:i', filemtime($latest)).'), empreinte conforme.');

        return self::SUCCESS;
    }
}
