<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Une désactivation prend effet immédiatement, y compris dans les sessions déjà ouvertes. */
final class EnsureAccountActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->deactivated_at === null) {
            return $next($request);
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson() && ! $request->header('X-Inertia')
            ? response()->json(['message' => User::DEACTIVATED], 403)
            : redirect()->route('login.show', status: 303)->withErrors(['email' => User::DEACTIVATED]);
    }
}
