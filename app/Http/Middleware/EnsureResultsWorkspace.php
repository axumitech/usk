<?php

namespace App\Http\Middleware;

use App\Modules\Results\Application\ResultsAccess;
use Closure;
use Illuminate\Http\Request;

/** Les services habilités entrent par leur délégation ; un membre de jury n'entre que pour les sessions où il est désigné. */
final class EnsureResultsWorkspace
{
    public function __construct(private readonly EnsureUniversityDelegation $delegation) {}

    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        if ($actor && ! $actor->hasRole('admin') && ResultsAccess::sits($actor)) {
            return $next($request);
        }

        return $this->delegation->handle($request, $next);
    }
}
