<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Inscrit un déploiement (appelé par deploy.yml après la bascule, ou à la main). */
final class RecordDeployment extends Command
{
    protected $signature = 'usk:deployment-record {commit : Empreinte git (7 à 40 caractères hexadécimaux)}
        {--source=manual : ci ou manual} {--status=succeeded : succeeded ou rolled_back} {--actor= : Auteur (compte GitHub)} {--notes= : Remarque}';

    protected $description = 'Inscrire un déploiement dans l’historique de la console plateforme.';

    public function handle(): int
    {
        $commit = strtolower((string) $this->argument('commit'));
        $source = (string) $this->option('source');
        $status = (string) $this->option('status');
        if (! preg_match('/^[0-9a-f]{7,40}$/', $commit) || ! in_array($source, ['ci', 'manual'], true) || ! in_array($status, ['succeeded', 'rolled_back'], true)) {
            $this->error('Empreinte, source (ci, manual) ou statut (succeeded, rolled_back) invalide.');

            return self::FAILURE;
        }
        DB::table('deployments')->insert([
            'commit' => $commit, 'source' => $source, 'status' => $status,
            'actor' => $this->option('actor') ? mb_substr((string) $this->option('actor'), 0, 64) : null,
            'notes' => $this->option('notes') ? mb_substr((string) $this->option('notes'), 0, 1000) : null,
            'deployed_at' => now(),
        ]);
        $this->info('Déploiement '.substr($commit, 0, 12).' inscrit ('.$status.').');

        return self::SUCCESS;
    }
}
