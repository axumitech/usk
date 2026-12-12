<?php

namespace App\Modules\Platform\Application\Monitoring;

use Illuminate\Support\Facades\ParallelTesting;
use Throwable;

/**
 * Enregistrement au fil de l'eau, au coût le plus bas possible : une ligne ajoutée à un fichier par minute
 * (aucune requête en base, quel que soit le pilote de cache). La collecte minute lit puis supprime ces fichiers.
 */
final class MetricsRecorder
{
    public function enabled(): bool
    {
        return (bool) config('operations.metrics.enabled');
    }

    public static function directory(): string
    {
        // Tests en parallèle : un dossier par processus, sinon les requêtes des autres tests s'y mêlent.
        $token = ParallelTesting::token();

        return storage_path('framework/metrics'.($token ? '-'.$token : ''));
    }

    public function request(int $status, float $milliseconds, ?string $route): void
    {
        $this->append('http', $status."\t".round($milliseconds, 1)."\t".preg_replace('/\s+/', ' ', $route ?? '-'));
    }

    public function exception(Throwable $exception): void
    {
        $this->append('exceptions', $exception::class);
    }

    private function append(string $kind, string $line): void
    {
        if (! $this->enabled()) {
            return;
        }
        try {
            $directory = self::directory();
            if (! is_dir($directory)) {
                @mkdir($directory, 0750, true);
            }
            @file_put_contents($directory.'/'.$kind.'-'.now('UTC')->format('YmdHi').'.log', $line."\n", FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // La mesure ne doit jamais changer le résultat d'une requête.
        }
    }
}
