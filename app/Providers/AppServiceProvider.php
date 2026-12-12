<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Le site (www-data) et les workers ou commandes (deploy, membre de www-data) partagent le stockage :
        // sans écriture de groupe, un dossier créé par l'un bloque les envois de l'autre (mkdir applique ce masque).
        umask(0002);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Validation\Rules\Password::defaults(fn () => \Illuminate\Validation\Rules\Password::min(8)->letters()->numbers());
        $this->constrainRouteParameters();
        $this->limitCredentialAttempts();
        $this->broadcastDataChanges();
        $this->pushNotifications();
        // Un module désactivé depuis la console plateforme n'envoie plus aucune notification.
        \Illuminate\Support\Facades\Event::listen(function (\Illuminate\Notifications\Events\NotificationSending $event): ?bool {
            $module = \App\Modules\Platform\Application\ModuleCatalog::forNotification($event->notification::class);

            return $module !== null && app(\App\Modules\Platform\Application\FeatureManager::class)->disabled($module) ? false : null;
        });
        // Lot C : toute ouverture de session (mot de passe + MFA, Google, Facebook, inscription) et toute réinitialisation.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, fn ($event) => app(\App\Modules\Identity\Application\Services\SecurityMonitor::class)
            ->record('login_succeeded', \App\Modules\Identity\Application\Services\SecurityMonitor::INFO, $event->user, ['guard' => $event->guard, 'remember' => $event->remember], $event->user->email ?? null));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\PasswordReset::class, fn ($event) => app(\App\Modules\Identity\Application\Services\SecurityMonitor::class)
            ->record('password_reset', \App\Modules\Identity\Application\Services\SecurityMonitor::WARNING, $event->user, [], $event->user->email ?? null));
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Student\AcademicEnrollment::class, \App\Policies\AcademicEnrollmentPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Student\StudentProfile::class, \App\Policies\StudentProfilePolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\AcademicStructure\AcademicProgram::class, \App\Policies\AcademicStructurePolicy::class);
        $this->app->bind(\Inertia\Ssr\Gateway::class, \App\Modules\Seo\Application\PublicSsrGateway::class);
        if (config('seo.built_assets')) \Illuminate\Support\Facades\Vite::useHotFile(storage_path('framework/seo-build-only.hot'));
        \Illuminate\Auth\Notifications\VerifyEmail::toMailUsing(function ($recipient, string $url) {
            $minutes = (int) config('auth.verification.expire', 60);

            return \App\Mail\TransactionalEmail::notification([
                'subject' => 'USK — Confirmez votre adresse email',
                'preheader' => 'Une dernière étape pour activer votre espace à l’Université Simon Kimbangu.',
                'eyebrow' => 'VOTRE ESPACE UNIVERSITAIRE',
                'heading' => 'Bienvenue à l’USK.',
                'recipientName' => \App\Mail\TransactionalEmail::recipientName($recipient),
                'paragraphs' => ['Merci d’avoir créé votre espace à l’Université Simon Kimbangu. Confirmez votre adresse email pour poursuivre vos démarches en ligne.'],
                'actionUrl' => $url, 'actionLabel' => 'Confirmer mon adresse email',
                'noticeTitle' => 'Un lien personnel et temporaire',
                'notice' => "Ce lien est valable pendant {$minutes} minutes. Si vous n’êtes pas à l’origine de cette création de compte, vous pouvez ignorer cet email.",
                'signature' => 'Le service des inscriptions',
            ]);
        });

        \Illuminate\Auth\Notifications\ResetPassword::toMailUsing(function ($recipient, string $token) {
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
            $url = url(route('password.reset', ['token' => $token, 'email' => $recipient->getEmailForPasswordReset()], false));

            return \App\Mail\TransactionalEmail::notification([
                'subject' => 'USK — Réinitialisez votre mot de passe',
                'preheader' => 'Un lien sécurisé pour retrouver l’accès à votre espace USK.',
                'eyebrow' => 'SÉCURITÉ DE VOTRE COMPTE',
                'heading' => 'Retrouvez votre espace.',
                'recipientName' => \App\Mail\TransactionalEmail::recipientName($recipient),
                'paragraphs' => ['Nous avons reçu une demande de réinitialisation du mot de passe de votre compte. Utilisez le bouton ci-dessous pour choisir un nouveau mot de passe.'],
                'actionUrl' => $url, 'actionLabel' => 'Choisir un nouveau mot de passe',
                'noticeTitle' => 'Vous n’avez pas fait cette demande ?',
                'notice' => "Vous pouvez ignorer cet email : votre mot de passe reste inchangé. Ce lien personnel expire dans {$minutes} minutes. Ne le partagez avec personne.",
                'signature' => 'L’équipe de votre espace USK',
            ]);
        });
    }

    /**
     * Toute notification enregistrée pour un utilisateur (paiement validé, justificatif déposé, résultats publiés…)
     * prévient aussi son navigateur, qui recharge la page ouverte sans attendre.
     */
    private function broadcastDataChanges(): void
    {
        \Illuminate\Support\Facades\Event::listen(function (\Illuminate\Notifications\Events\NotificationSent $event): void {
            // Sans serveur temps réel configuré (démonstration locale), rien n'est mis en file d'attente.
            if (in_array(config('broadcasting.default'), ['null', 'log'], true)) {
                return;
            }
            if ($event->channel !== 'database' || ! $event->notifiable instanceof \App\Models\User) {
                return;
            }
            $userId = (int) $event->notifiable->getKey();
            $kind = class_basename($event->notification);
            // Simple indice de rafraîchissement : s'il ne peut pas partir (Reverb arrêté, file synchrone),
            // l'opération en cours continue et la page se mettra à jour au rafraîchissement périodique.
            \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(
                fn () => \App\Events\UserDataChanged::dispatch($userId, $kind),
                report: false,
            ));
        });
    }

    /**
     * Toute notification enregistrée part aussi en notification push (Whasend) vers les navigateurs
     * où son destinataire l'a activée. L'envoi passe par la file d'attente après validation de la transaction :
     * une panne de Whasend ne bloque jamais l'opération d'origine.
     */
    private function pushNotifications(): void
    {
        \Illuminate\Support\Facades\Event::listen(function (\Illuminate\Notifications\Events\NotificationSent $event): void {
            // Le canal database renvoie la notification enregistrée : on pousse exactement ce que la cloche affichera.
            $stored = $event->response;
            if ($event->channel !== 'database' || ! $event->notifiable instanceof \App\Models\User
                || ! $stored instanceof \Illuminate\Notifications\DatabaseNotification
                || ! app(\App\Support\Push\WhasendPush::class)->enabled()) {
                return;
            }
            $content = app(\App\Support\Push\PushNoticePresenter::class)->present($stored->type, (array) $stored->data);
            if ($content === null) {
                return;
            }
            $user = $event->notifiable;
            $userId = (int) $user->getKey();
            $noticeId = (string) $stored->getKey();
            $payload = $content + [
                'url' => route('push.notifications.open', $noticeId, false),
                'tag' => $noticeId,
                'icon' => '/pwa/icon-192.png',
            ];
            \Illuminate\Support\Facades\DB::afterCommit(fn () => rescue(function () use ($user, $userId, $noticeId, $payload) {
                // Pastille de l'icône : nombre de non-lus une fois la notification enregistrée.
                $payload['data'] = ['badge' => app(\App\Modules\Student\Application\Services\StudentNotifications::class)->badgeCount($user)];
                \App\Jobs\SendPushNotification::dispatch($userId, $noticeId, $payload);
            }, report: false));
        });
        \App\Models\User::deleted(function (\App\Models\User $user): void {
            if (app(\App\Support\Push\WhasendPush::class)->enabled()) {
                rescue(fn () => \App\Jobs\ForgetPushSubscriptions::dispatch((int) $user->getKey()), report: false);
            }
        });
    }

    /** Un identifiant mal formé désigne une page inexistante : il ne doit jamais atteindre la base de données. */
    private function constrainRouteParameters(): void
    {
        $numeric = ['academic', 'adjustment', 'appeal', 'archive', 'attendance', 'block', 'cardTemplate', 'case', 'course', 'courseId',
            'document', 'enrollment', 'entry', 'event', 'group', 'id', 'issuance', 'level', 'number', 'offering', 'payment', 'post',
            'professor', 'progression', 'promotion', 'proof', 'record', 'refund', 'registration', 'resource', 'result', 'room', 'rule',
            'run', 'session', 'submission', 'tariff', 'template', 'ticket', 'unit', 'version', 'year', 'account'];
        foreach ($numeric as $parameter) {
            \Illuminate\Support\Facades\Route::pattern($parameter, '[0-9]{1,18}');
        }
        foreach (['uuid', 'notification'] as $parameter) {
            \Illuminate\Support\Facades\Route::pattern($parameter, '[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}');
        }
    }

    /** Les seuils restent compatibles avec une salle informatique partageant une seule adresse publique. */
    private function limitCredentialAttempts(): void
    {
        $refuse = fn (string $route) => function (\Illuminate\Http\Request $request, array $headers) use ($route) {
            $seconds = (int) ($headers['Retry-After'] ?? 60);
            $minutes = max(1, (int) ceil($seconds / 60));
            $message = 'Trop de tentatives. Réessayez dans '.$minutes.($minutes > 1 ? ' minutes.' : ' minute.');

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $message], 429, $headers)
                : to_route($route, status: 303)->withErrors(['email' => $message])->withHeaders($headers);
        };
        $email = fn (\Illuminate\Http\Request $request) => is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : '';
        \Illuminate\Support\Facades\RateLimiter::for('registration', fn (\Illuminate\Http\Request $request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('registration-ip|'.$request->ip())->response($refuse('register.show')),
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 6)->by('registration-email|'.sha1($email($request)))->response($refuse('register.show')),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('password-reset', fn (\Illuminate\Http\Request $request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('password-reset-ip|'.$request->ip())->response($refuse('password.request')),
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 6)->by('password-reset-email|'.sha1($email($request)))->response($refuse('password.request')),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('login-ip', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by('login-ip|'.$request->ip())->response($refuse('login.show')));
    }
}
