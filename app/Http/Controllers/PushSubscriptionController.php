<?php

namespace App\Http\Controllers;

use App\Modules\Enrollment\Infrastructure\Http\Controllers\EnrollmentNotificationController;
use App\Modules\Student\Application\Services\StudentNotifications;
use App\Notifications\AcademicScheduleNotice;
use App\Notifications\EnrollmentDocumentReplacement;
use App\Support\Push\WhasendPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Le navigateur ne parle qu'à ce contrôleur ; c'est le serveur qui ajoute la clé API
 * et l'identifiant de l'utilisateur connecté avant d'appeler Whasend.
 */
final class PushSubscriptionController
{
    public function __construct(private readonly WhasendPush $push) {}

    public function store(Request $request): Response
    {
        $this->ensureSameOrigin($request);
        abort_unless($this->push->enabled(), 404);
        $subscription = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        $response = rescue(fn () => $this->push->subscribe((int) $request->user()->id, [
            'endpoint' => $subscription['endpoint'],
            'keys' => ['p256dh' => $subscription['keys']['p256dh'], 'auth' => $subscription['keys']['auth']],
        ], $request->userAgent()), report: false);

        if (! $response?->successful()) {
            // Sans cette trace, un abonnement refusé ne laisse que « Activer » réaffiché côté navigateur.
            Log::warning('Abonnement push refusé par Whasend.', ['user' => $request->user()->id, 'status' => $response?->status(), 'code' => $response?->json('error.code')]);
        }

        return response()->noContent($response?->successful() ? 204 : 502);
    }

    public function destroy(Request $request): Response
    {
        $this->ensureSameOrigin($request);
        abort_unless($this->push->enabled(), 404);
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        // Sans succès côté Whasend, l'abonnement est de toute façon retiré du navigateur.
        rescue(fn () => $this->push->unsubscribe((int) $request->user()->id, $data['endpoint']), report: false);

        return response()->noContent();
    }

    /**
     * Clic sur une notification push : même ouverture que depuis la cloche
     * (contrôle d'accès, marquage comme lue, redirection vers la bonne page).
     */
    public function open(Request $request, string $notification, EnrollmentNotificationController $notices, StudentNotifications $service)
    {
        $notice = $request->user()->notifications()->find($notification);
        if (! $notice) {
            return redirect('/app/dashboard', 303);
        }
        $staff = $notice->type === EnrollmentDocumentReplacement::class
            || ($notice->type === AcademicScheduleNotice::class && ! isset($notice->data['academic_enrollment_id']) && ! isset($notice->data['offering_id']));

        try {
            return $staff
                ? $notices->open($request, $notification, $service)
                : $notices->openStudent($request, $notification, $service);
        } catch (HttpExceptionInterface) {
            // Dossier retiré ou accès révoqué depuis l'envoi : on ramène simplement vers l'espace.
            return redirect('/app/dashboard', 303);
        }
    }

    /**
     * Ces routes n'exigent pas de jeton CSRF, car le service worker les appelle quand le navigateur renouvelle
     * l'abonnement et ne peut pas lire ce jeton. Elles refusent donc toute requête venant d'un autre site,
     * sinon une page tierce pourrait abonner son propre navigateur au compte d'un visiteur connecté.
     */
    private function ensureSameOrigin(Request $request): void
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        $origin = $request->headers->get('Origin');
        $sameOrigin = $site !== null
            ? $site === 'same-origin'
            : $origin !== null && rtrim($origin, '/') === $request->getSchemeAndHttpHost();

        abort_unless($sameOrigin, 403);
    }
}
