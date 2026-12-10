<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * SEC-V02 : les URL absolues (réinitialisation du mot de passe, vérification d'email, invitations, QR des reçus)
 * sont construites sur APP_URL et non sur l'en-tête Host fourni par le client.
 */
final class PinApplicationUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        $root = rtrim((string) config('app.url'), '/');
        if (config('security.pin_root_url') && filter_var($root, FILTER_VALIDATE_URL)) {
            URL::forceRootUrl($root);
            URL::forceScheme((string) parse_url($root, PHP_URL_SCHEME));
        }

        return $next($request);
    }
}
