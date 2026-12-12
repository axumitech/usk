<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\Monitoring\MonitoringBoard;
use App\Modules\Platform\Application\Monitoring\PlatformAlerts;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Écran Monitoring : système, application, base, files, planificateur et règles d'alerte. Lecture seule. */
final class PlatformMonitoringController
{
    public function __invoke(Request $request, MonitoringBoard $board, PlatformAlerts $alerts)
    {
        // Filet si le planificateur est arrêté : l'ouverture de l'écran évalue aussi les règles (au plus une fois par minute).
        $alerts->evaluateThrottled();

        return Inertia::render('dashboard/platform/Monitoring', $board->page($board->period($request->query('period'))));
    }
}
