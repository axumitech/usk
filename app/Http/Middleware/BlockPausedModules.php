<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Ferme un module mis en maintenance par le super administrateur (réparation en cours). */
final class BlockPausedModules
{
    public function __construct(private readonly FeatureManager $features) {}

    public function handle(Request $request, Closure $next): Response
    {
        $module = ModuleCatalog::forPath($request->path());
        if (ModuleCatalog::isEssential($module)) {
            return $next($request);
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
