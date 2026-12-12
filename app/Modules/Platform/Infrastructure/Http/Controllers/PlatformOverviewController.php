<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\InstitutionContext;
use App\Modules\Platform\Application\PlatformActivity;
use App\Modules\Platform\Application\PlatformHealth;
use App\Modules\Platform\Application\PlatformOverview;
use App\Modules\Platform\Application\TechnicalLog;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Vue d'ensemble de la console : indicateurs sourcés, courbes de la période, alertes consolidées, activité récente. */
final class PlatformOverviewController
{
    public function __invoke(Request $request, PlatformOverview $overview, PlatformHealth $health, PlatformActivity $activity, TechnicalLog $log)
    {
        return Inertia::render('dashboard/platform/Index', [
            'institution' => InstitutionContext::query()->first(['code', 'name', 'acronym', 'revision']),
            'overview' => $overview->page($overview->period($request->query('period'))),
            'health' => $health->snapshot(),
            'logs' => $log->latest('error', 5),
            'activity' => $activity->recent(15),
        ]);
    }
}
