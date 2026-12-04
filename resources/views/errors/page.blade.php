@php
    // Only a message written by the application is shown; framework wording stays hidden.
    $source = isset($exception) ? ($exception->getPrevious() instanceof \Illuminate\Auth\Access\AuthorizationException ? null : $exception) : null;
    $written = $source && get_class($source) === \Symfony\Component\HttpKernel\Exception\HttpException::class ? trim($source->getMessage()) : '';
    $space = request()->is('app', 'app/*');
    // An unknown address is answered before the session starts: the visitor may be signed in,
    // so the way back opens the personal space, which itself asks for a sign-in when needed.
    $sessionKnown = request()->hasSession();
    $signedIn = $space && $sessionKnown && auth()->check();
    $current = request()->fullUrl();
    $previous = $sessionKnown ? url()->previous() : '';
    $back = $previous !== $current && str_starts_with($previous, request()->getSchemeAndHttpHost().'/') ? $previous : null;
    $retry = $code === 429 || $code >= 500;
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $title }} — Université Simon Kimbangu</title>
    @include('errors.style')
</head>
<body>
<main>
    <a class="brand" href="{{ $space ? '/app/dashboard' : '/' }}"><img src="/assets/usk/logo.png" alt="" width="44" height="44">Université Simon Kimbangu</a>
    <p class="code">Erreur {{ $code }}</p>
    <h1>{{ $title }}</h1>
    <p class="msg">{{ $written !== '' ? $written : $message }}</p>
    <nav aria-label="Continuer la navigation">
        @if($code === 419)
            <a class="primary" href="{{ $back ?? ($space ? '/app/login' : '/') }}">Recharger la page précédente</a>
        @elseif($retry)
            @if(request()->isMethod('GET'))<a class="primary" href="{{ $current }}">Réessayer</a>@elseif($back)<a href="{{ $back }}">Revenir à la page précédente</a>@endif
        @elseif($back)
            <a href="{{ $back }}">Revenir à la page précédente</a>
        @endif
        @if($space)
            @if($signedIn)
                <a class="{{ $code === 419 || $retry ? '' : 'primary' }}" href="/app/dashboard">Retour à mon espace</a>
            @elseif($sessionKnown)
                <a class="{{ $code === 419 || $retry ? '' : 'primary' }}" href="/app/login">Se connecter</a>
            @else
                <a class="primary" href="/app/dashboard">Accéder à mon espace</a>
            @endif
        @else
            <a class="{{ $code === 419 || $retry ? '' : 'primary' }}" href="/">Accueil</a>
            <a href="/courses">Formations</a>
            <a href="/contact">Contact</a>
        @endif
    </nav>
</main>
</body>
</html>
