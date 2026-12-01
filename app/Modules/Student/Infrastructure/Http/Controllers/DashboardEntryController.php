<?php

namespace App\Modules\Student\Infrastructure\Http\Controllers;

use App\Modules\Student\Application\Services\AdminDashboard;
use App\Support\Workspaces;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardEntryController
{
    public function __invoke(Request $request, AdminDashboard $dashboard)
    {
        $user = $request->user();
        $space = Workspaces::for($user)[0] ?? null;
        $administration = $user->hasRole('admin') && ! $user->delegatedAreas();
        if ($administration && ($space['key'] === 'administration' || $request->query('espace') === 'administration')) {
            return Inertia::render('dashboard/index/Index', ['dashboard' => $dashboard->for($user)]);
        }

        return $space ? redirect($space['href']) : Inertia::render('dashboard/index/Index');
    }
}
