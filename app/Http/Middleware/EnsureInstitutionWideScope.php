<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Les contenus publics engagent toute l'université : un responsable rattaché à une faculté n'y accède pas. */
final class EnsureInstitutionWideScope
{
    public function handle(Request $request, Closure $next)
    {
        $actor = $request->user();
        abort_unless($actor?->hasRole('admin') && ! $actor->academicFaculties()->exists(), 403);

        return $next($request);
    }
}
