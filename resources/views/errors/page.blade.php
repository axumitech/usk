@php
    // Only a message written by the application is shown; framework wording stays hidden.
    $source = isset($exception) ? ($exception->getPrevious() instanceof \Illuminate\Auth\Access\AuthorizationException ? null : $exception) : null;
    $written = $source && get_class($source) === \Symfony\Component\HttpKernel\Exception\HttpException::class ? trim($source->getMessage()) : '';
    $space = request()->is('app', 'app/*');
    $signedIn = $space && auth()->check();
    $current = request()->fullUrl();
    $previous = url()->previous();
    $back = $previous !== $current && str_starts_with($previous, request()->getSchemeAndHttpHost().'/') ? $previous : null;
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $title }} — Université Simon Kimbangu</title>
    <style>body{margin:0;background:#f8f6f0;color:#073e32;font:18px/1.6 system-ui}main{max-width:800px;margin:12vh auto;padding:24px}a{color:inherit;text-decoration:underline;margin-right:24px;display:inline-block;padding:8px 0}a:focus-visible{outline:3px solid #9a6916;outline-offset:5px}@media(prefers-color-scheme:dark){body{background:#0e1a16;color:#e6efe9}}</style>
</head>
<body>
<main>
    <p>Université Simon Kimbangu · {{ $code }}</p>
    <h1>{{ $title }}</h1>
    <p>{{ $written !== '' ? $written : $message }}</p>
    <nav aria-label="Continuer la navigation">
        @if($code === 419)
            <a href="{{ $back ?? ($space ? '/app/login' : '/') }}">Recharger la page précédente</a>
        @elseif($code === 429 || $code >= 500)
            @if(request()->isMethod('GET'))<a href="{{ $current }}">Réessayer</a>@elseif($back)<a href="{{ $back }}">Revenir à la page précédente</a>@endif
        @elseif($back)
            <a href="{{ $back }}">Revenir à la page précédente</a>
        @endif
        @if($space)
            <a href="{{ $signedIn ? '/app/dashboard' : '/app/login' }}">{{ $signedIn ? 'Retour à mon espace' : 'Se connecter' }}</a>
        @else
            <a href="/">Accueil</a>
            <a href="/courses">Formations</a>
            <a href="/contact">Contact</a>
        @endif
    </nav>
</main>
</body>
</html>
