<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureApplicationKey;
use App\Http\Middleware\EnsureInstitutionAvailable;
use App\Http\Middleware\EnsureModuleAvailable;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ObserveHttp;
use App\Http\Middleware\PinApplicationUrl;
use App\Http\Middleware\ScanUploadedFiles;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SeoResponse;
use App\Http\Middleware\StartNavigationSession;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\Monitoring\MetricsRecorder;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => route('login.show'));
        $middleware->redirectUsersTo(fn () => route('dashboard.index'));
        $middleware->prepend([ObserveHttp::class, EnsureApplicationKey::class, PinApplicationUrl::class]);
        $middleware->append(SecurityHeaders::class);
        // Hors local et tests : seuls le domaine d'APP_URL, ses sous-domaines et SECURITY_TRUSTED_HOSTS sont servis (SEC-V02).
        $middleware->trustHosts(at: fn () => config('security.trusted_hosts'));
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'usk_audience']);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->web(replace: [StartSession::class => StartNavigationSession::class], append: [
            AuthenticateSession::class,
            EnsureAccountActive::class,
            SeoResponse::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            EnsureInstitutionAvailable::class,
            EnsureModuleAvailable::class,
            AddLinkHeadersForPreloadedAssets::using(24),
            // Lot F : analyse antivirus de tout fichier téléversé (si SECURITY_CLAMAV_SOCKET est configuré).
            ScanUploadedFiles::class,
        ]);
        $middleware->api(append: [ScanUploadedFiles::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['email_current_password', 'uid']);
        // Monitoring (PR 6) : chaque exception rapportée est comptée par type ; le rapport habituel continue.
        $exceptions->report(function (Throwable $exception) {
            app(MetricsRecorder::class)->exception($exception);
        });
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->is('app/*') && $request->header('X-Inertia') && ! $request->isMethodSafe()) {
                return response()->json(['message' => 'Votre session a expiré. Reconnectez-vous avant de réessayer.'], 401);
            }
        });
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            if ($response->getStatusCode() >= 400) {
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
            }
            // Lot C : chaque refus d'accès est enregistré ; une rafale déclenche une alerte (balayage IDOR, compte compromis).
            if ($response->getStatusCode() === 403) {
                app(SecurityMonitor::class)->record('access_denied', 'warning', $request->user(), ['exception' => class_basename($exception)], request: $request);
            }

            if ($request->is('app', 'app/*')) {
                $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            }

            return $response;
        });
    })->create();
