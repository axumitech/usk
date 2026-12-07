<?php

namespace App\Http\Middleware;

use App\Support\PlatformModules;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Ferme un module mis en pause par le super administrateur (réparation en cours). */
final class BlockPausedModules
{
    public function handle(Request $request, Closure $next): Response
    {
        $module = PlatformModules::forPath($request->path());
        if ($module === null) {
            return $next($request);
        }
        $pause = PlatformModules::paused()[$module] ?? null;
        if ($pause === null || $request->user()?->hasRole('super-admin')) {
            return $next($request);
        }
        $name = PlatformModules::MODULES[$module][0];
        if (! $request->isMethodSafe()) {
            return back(303)->withErrors(['module' => "« {$name} » est en maintenance. Votre action n’a pas été enregistrée ; réessayez plus tard."]);
        }

        return Inertia::render('dashboard/platform/Paused', ['module' => $name, 'reason' => $pause['reason']])->toResponse($request)->setStatusCode(503);
    }
}
