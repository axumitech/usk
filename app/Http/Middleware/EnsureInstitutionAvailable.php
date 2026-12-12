<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Application\InstitutionStatus;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ferme l'application quand l'établissement est suspendu, en maintenance ou en configuration.
 * Le site public, la connexion et la déconnexion restent ouverts ; le super administrateur n'est jamais bloqué.
 * Une session ouverte est arrêtée à sa requête suivante.
 */
final class EnsureInstitutionAvailable
{
    /** Pages de l'application qui restent ouvertes à tous, pour pouvoir se connecter ou se déconnecter. */
    private const OPEN = ['app/login', 'app/logout', 'app/two-factor-challenge', 'app/forgot-password', 'app/reset-password', 'app/reset-password/*', 'app/sw.js'];

    public function __construct(private readonly InstitutionStatus $institution) {}

    /** L'application, la diffusion en temps réel, et toute requête connectée sur l'API (le site public reste ouvert). */
    private function guarded(Request $request): bool
    {
        return $request->is('app', 'app/*', 'broadcasting/*') || ($request->is('api/*') && $request->user() !== null);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->guarded($request) || $request->is(...self::OPEN) || $this->institution->admits($request->user())) {
            return $next($request);
        }
        if ($request->user() === null && $request->is('app/dashboard', 'app/dashboard/*')) {
            return $next($request); // l'authentification renvoie vers la connexion
        }
        $current = $this->institution->current();
        if (! $request->header('X-Inertia') && ($request->expectsJson() || ! $request->is('app', 'app/*'))) {
            return response()->json(['message' => 'Établissement '.mb_strtolower(InstitutionStatus::LABELS[$current['status']]).'.'], 503);
        }

        return Inertia::render('dashboard/platform/Unavailable', [
            'status' => $current['status'],
            'label' => InstitutionStatus::LABELS[$current['status']],
            'reason' => $current['reason'],
            'signedIn' => $request->user() !== null,
        ])->toResponse($request)->setStatusCode(503);
    }
}
