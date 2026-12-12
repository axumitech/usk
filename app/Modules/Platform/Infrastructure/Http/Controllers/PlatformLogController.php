<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\TechnicalLog;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Journal technique (`storage/logs/laravel.log`), en lecture seule. */
final class PlatformLogController
{
    public function __invoke(Request $request, TechnicalLog $log)
    {
        $level = in_array($request->query('level'), TechnicalLog::LEVELS, true) ? $request->query('level') : 'all';

        return Inertia::render('dashboard/platform/Logs', ['logs' => $log->latest($level), 'logLevel' => $level]);
    }
}
