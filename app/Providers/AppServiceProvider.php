<?php

namespace App\Providers;

use App\Events\UserDataChanged;
use App\Jobs\ForgetPushSubscriptions;
use App\Jobs\SendPushNotification;
use App\Mail\TransactionalEmail;
use App\Models\AcademicStructure\AcademicProgram;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\StudentProfile;
use App\Models\User;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\ModuleCatalog;
use App\Modules\Platform\Application\Monitoring\MetricsCollector;
use App\Modules\Platform\Application\Operations\ScheduledTaskLedger;
use App\Modules\Platform\Application\Settings\PlatformSettings;
use App\Modules\Seo\Application\PublicSsrGateway;
use App\Modules\Student\Application\Services\StudentNotifications;
use App\Policies\AcademicEnrollmentPolicy;
use App\Policies\AcademicStructurePolicy;
use App\Policies\StudentProfilePolicy;
use App\Support\Push\PushNoticePresenter;
use App\Support\Push\WhasendPush;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Ssr\Gateway;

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
        Password::defaults(fn () => Password::min(8)->letters()->numbers());
        // Paramètres globaux modifiés depuis la console (PR 10) : appliqués par-dessus config/*.
        $this->app->singleton(PlatformSettings::class);
        $this->app->make(PlatformSettings::class)->apply();
        $this->constrainRouteParameters();
        $this->limitCredentialAttempts();
        $this->broadcastDataChanges();
        // Signal de vie des workers de file pour l'écran Monitoring (au plus toutes les 30 secondes).
        Queue::looping(fn () => MetricsCollector::workerHeartbeat());
        // Historique des tâches planifiées pour l'écran Opérations (PR 7).
        $this->app->singleton(ScheduledTaskLedger::class);
        Event::listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $event) => $this->app->make(ScheduledTaskLedger::class)->starting($event));
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $event) => $this->app->make(ScheduledTaskLedger::class)->finished($event));
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $event) => $this->app->make(ScheduledTaskLedger::class)->failed($event));
        Event::listen(ScheduledBackgroundTaskFinished::class, fn (ScheduledBackgroundTaskFinished $event) => $this->app->make(ScheduledTaskLedger::class)->backgroundFinished($event));
        $this->pushNotifications();
        // Un module désactivé depuis la console plateforme n'envoie plus aucune notification.
        Event::listen(function (NotificationSending $event): ?bool {
            $module = ModuleCatalog::forNotification($event->notification::class);

            return $module !== null && app(FeatureManager::class)->disabled($module) ? false : null;
        });
        // Lot C : toute ouverture de session (mot de passe + MFA, Google, Facebook, inscription) et toute réinitialisation.
        Event::listen(Login::class, fn ($event) => app(SecurityMonitor::class)
            ->record('login_succeeded', SecurityMonitor::INFO, $event->user, ['guard' => $event->guard, 'remember' => $event->remember], $event->user->email ?? null));
        Event::listen(PasswordReset::class, fn ($event) => app(SecurityMonitor::class)
            ->record('password_reset', SecurityMonitor::WARNING, $event->user, [], $event->user->email ?? null));
        Gate::policy(AcademicEnrollment::class, AcademicEnrollmentPolicy::class);
        Gate::policy(StudentProfile::class, StudentProfilePolicy::class);
        Gate::policy(AcademicProgram::class, AcademicStructurePolicy::class);
        $this->app->bind(Gateway::class, PublicSsrGateway::class);
        if (config('seo.built_assets')) {
            Vite::useHotFile(storage_path('framework/seo-build-only.hot'));
        }
        VerifyEmail::toMailUsing(function ($recipient, string $url) {
            $minutes = (int) config('auth.verification.expire', 60);

            return TransactionalEmail::notification([
                'subject' => 'USK — Confirmez votre adresse email',
                'preheader' => 'Une dernière étape pour activer votre espace à l’Université Simon Kimbangu.',
                'eyebrow' => 'VOTRE ESPACE UNIVERSITAIRE',
                'heading' => 'Bienvenue à l’USK.',
                'recipientName' => TransactionalEmail::recipientName($recipient),
                'paragraphs' => ['Merci d’avoir créé votre espace à l’Université Simon Kimbangu. Confirmez votre adresse email pour poursuivre vos démarches en ligne.'],
                'actionUrl' => $url, 'actionLabel' => 'Confirmer mon adresse email',
                'noticeTitle' => 'Un lien personnel et temporaire',
                'notice' => "Ce lien est valable pendant {$minutes} minutes. Si vous n’êtes pas à l’origine de cette création de compte, vous pouvez ignorer cet email.",
                'signature' => 'Le service des inscriptions',
            ]);
        });

        ResetPassword::toMailUsing(function ($recipient, string $token) {
            $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);
            $url = url(route('password.reset', ['token' => $token, 'email' => $recipient->getEmailForPasswordReset()], false));

            return TransactionalEmail::notification([
                'subject' => 'USK — Réinitialisez votre mot de passe',
                'preheader' => 'Un lien sécurisé pour retrouver l’accès à votre espace USK.',
                'eyebrow' => 'SÉCURITÉ DE VOTRE COMPTE',
                'heading' => 'Retrouvez votre espace.',
                'recipientName' => TransactionalEmail::recipientName($recipient),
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
        Event::listen(function (NotificationSent $event): void {
            // Sans serveur temps réel configuré (démonstration locale), rien n'est mis en file d'attente.
            if (in_array(config('broadcasting.default'), ['null', 'log'], true)) {
                return;
            }
            if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
                return;
            }
            $userId = (int) $event->notifiable->getKey();
            $kind = class_basename($event->notification);
            // Simple indice de rafraîchissement : s'il ne peut pas partir (Reverb arrêté, file synchrone),
            // l'opération en cours continue et la page se mettra à jour au rafraîchissement périodique.
            DB::afterCommit(fn () => rescue(
                fn () => UserDataChanged::dispatch($userId, $kind),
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
        Event::listen(function (NotificationSent $event): void {
            // Le canal database renvoie la notification enregistrée : on pousse exactement ce que la cloche affichera.
            $stored = $event->response;
            if ($event->channel !== 'database' || ! $event->notifiable instanceof User
                || ! $stored instanceof DatabaseNotification
                || ! app(WhasendPush::class)->enabled()) {
                return;
            }
            $content = app(PushNoticePresenter::class)->present($stored->type, (array) $stored->data);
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
            DB::afterCommit(fn () => rescue(function () use ($user, $userId, $noticeId, $payload) {
                // Pastille de l'icône : nombre de non-lus une fois la notification enregistrée.
                $payload['data'] = ['badge' => app(StudentNotifications::class)->badgeCount($user)];
                SendPushNotification::dispatch($userId, $noticeId, $payload);
            }, report: false));
        });
        User::deleted(function (User $user): void {
            if (app(WhasendPush::class)->enabled()) {
                rescue(fn () => ForgetPushSubscriptions::dispatch((int) $user->getKey()), report: false);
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
            Route::pattern($parameter, '[0-9]{1,18}');
        }
        foreach (['uuid', 'notification'] as $parameter) {
            Route::pattern($parameter, '[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}');
        }
    }

    /** Les seuils restent compatibles avec une salle informatique partageant une seule adresse publique. */
    private function limitCredentialAttempts(): void
    {
        $refuse = fn (string $route) => function (Request $request, array $headers) use ($route) {
            $seconds = (int) ($headers['Retry-After'] ?? 60);
            $minutes = max(1, (int) ceil($seconds / 60));
            $message = 'Trop de tentatives. Réessayez dans '.$minutes.($minutes > 1 ? ' minutes.' : ' minute.');

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $message], 429, $headers)
                : to_route($route, status: 303)->withErrors(['email' => $message])->withHeaders($headers);
        };
        $email = fn (Request $request) => is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : '';
        RateLimiter::for('registration', fn (Request $request) => [
            Limit::perMinute(30)->by('registration-ip|'.$request->ip())->response($refuse('register.show')),
            Limit::perMinutes(10, 6)->by('registration-email|'.sha1($email($request)))->response($refuse('register.show')),
        ]);
        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(30)->by('password-reset-ip|'.$request->ip())->response($refuse('password.request')),
            Limit::perMinutes(10, 6)->by('password-reset-email|'.sha1($email($request)))->response($refuse('password.request')),
        ]);
        RateLimiter::for('login-ip', fn (Request $request) => Limit::perMinute(60)->by('login-ip|'.$request->ip())->response($refuse('login.show')));
    }
}
