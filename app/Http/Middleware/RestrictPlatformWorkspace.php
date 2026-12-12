<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Application\Support\SupportAccess;
use Closure;
use Illuminate\Http\Request;

final class RestrictPlatformWorkspace
{
    public function __construct(private readonly SupportAccess $support) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user?->hasRole('super-admin')) {
            $user->leaveSupportReading(); // chaque requête repart de l'isolement complet
            $route = (string) $request->route()?->getName();
            // Accès d'assistance approuvé par l'université (PR 11) : lecture seule des écrans d'administration.
            $reading = $request->isMethodSafe() && ($grant = $this->support->active($user))
                && (SupportAccess::readable($route) || ($route === 'dashboard.index' && $request->query('espace') === 'administration'));
            if ($reading) {
                $this->support->enter($user, $grant, $route);
            } else {
                abort_unless($request->routeIs('dashboard.index', 'dashboard.platform.*', 'dashboard.account', 'dashboard.account.*', 'dashboard.guide'), 403);
            }
        }

        return $next($request);
    }
}
