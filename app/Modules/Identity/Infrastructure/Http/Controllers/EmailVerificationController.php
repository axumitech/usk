<?php

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationController extends Controller
{
    /**
     * Affiche la page demandant à l'utilisateur de vérifier son email.
     */
    public function notice(Request $request)
    {
        return Inertia::render('dashboard/auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Quand l’utilisateur clique sur le lien dans l’email.
     */
    public function verify(EmailVerificationRequest $request)
    {
        $request->fulfill(); // marque l’email comme vérifié

        return redirect()->route('dashboard.index');
    }

    /**
     * Permet de renvoyer un nouvel email de vérification.
     */
    public function send(Request $request)
    {
        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'email' => "L'email n'a pas pu être envoyé pour le moment. Réessayez dans quelques minutes.",
            ])->redirectTo(route('verification.notice'));
        }

        return to_route('verification.notice')->with('status', 'verification-link-sent');
    }
}
