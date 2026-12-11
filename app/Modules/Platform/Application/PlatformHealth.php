<?php

namespace App\Modules\Platform\Application;

use Illuminate\Support\Facades\DB;

/** État technique en un coup d'œil, lu à l'ouverture de la page (aucune valeur n'est estimée). */
final class PlatformHealth
{
    /** @return list<array{label: string, value: string, tone: string}> */
    public function snapshot(): array
    {
        $log = storage_path('logs/laravel.log');
        $database = rescue(fn () => DB::select('select 1') ? 'Disponible' : 'Indisponible', 'Indisponible', false);
        $failed = rescue(fn () => DB::table('failed_jobs')->count(), 0, false);

        return [
            ['label' => 'Base de données', 'value' => $database, 'tone' => $database === 'Disponible' ? 'success' : 'danger'],
            ['label' => 'Environnement', 'value' => app()->environment().(config('app.debug') ? ' · mode débogage' : ''), 'tone' => config('app.debug') && app()->isProduction() ? 'danger' : 'neutral'],
            ['label' => 'Tâches en attente', 'value' => (string) rescue(fn () => DB::table('jobs')->count(), 0, false), 'tone' => 'neutral'],
            ['label' => 'Tâches en échec', 'value' => (string) $failed, 'tone' => $failed ? 'warning' : 'success'],
            ['label' => 'Envoi des e-mails', 'value' => (string) config('mail.default'), 'tone' => 'neutral'],
            ['label' => 'File de traitement', 'value' => (string) config('queue.default'), 'tone' => 'neutral'],
            ['label' => 'Journal', 'value' => is_file($log) ? number_format(filesize($log) / 1048576, 1, ',', ' ').' Mo' : 'Vide', 'tone' => 'neutral'],
            ['label' => 'Versions', 'value' => 'Laravel '.app()->version().' · PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, 'tone' => 'neutral'],
        ];
    }
}
