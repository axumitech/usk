<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\InstitutionContext;
use App\Modules\Platform\Application\PlatformActivity;
use App\Modules\Platform\Application\PlatformHealth;
use App\Modules\Platform\Application\TechnicalLog;
use Inertia\Inertia;

/** Vue d'ensemble de la console : santé, modules, dernières erreurs et activité récente. */
final class PlatformOverviewController
{
    public function __invoke(PlatformHealth $health, PlatformActivity $activity, TechnicalLog $log)
    {
        return Inertia::render('dashboard/platform/Index', [
            'institution' => InstitutionContext::query()->first(['code', 'name', 'acronym', 'revision']),
            'health' => $health->snapshot(),
            'modules' => $activity->modules(),
            'logs' => $log->latest('error', 5),
            'activity' => $activity->recent(),
        ]);
    }
}
