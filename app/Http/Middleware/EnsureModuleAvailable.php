<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applique l'état des modules à chaque requête, d'après le catalogue (toute route appartient à un module).
 * Désactivé : 404 pour tous, pages, actions et téléchargements compris.
 * Maintenance : page de maintenance (503) et écritures refusées, sauf pour le super administrateur qui répare.
 */
final class EnsureModuleAvailable
{
    public function __construct(private readonly FeatureManager $features) {}

    public function handle(Request $request, Closure $next): Response
    {
        $module = ModuleCatalog::forPath($request->path());
        if (ModuleCatalog::isEssential($module)) {
            return $next($request);
        }
        if ($this->features->disabled($module)) {
            abort(404);
        }
        $pause = $this->features->maintenance($module);
        if ($pause === null || $request->user()?->hasRole('super-admin')) {
            return $next($request);
        }
        $name = ModuleCatalog::MODULES[$module]['name'];
        if (! $request->isMethodSafe()) {
            return back(303)->withErrors(['module' => "« {$name} » est en maintenance. Votre action n’a pas été enregistrée ; réessayez plus tard."]);
        }

        return Inertia::render('dashboard/platform/Paused', ['module' => $name, 'reason' => $pause['reason']])->toResponse($request)->setStatusCode(503);
    }
}
