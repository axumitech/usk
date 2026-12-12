<?php

namespace App\Modules\Identity\Application\Services;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Modules\Platform\Application\PlatformIncidents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Détection d'intrusion (lot C). Chaque événement est inscrit dans `security_events` et dans le canal `security`
 * (JSON), puis passe par des règles de détection qui envoient des alertes hors de l'application.
 * Rien ici ne doit jamais faire échouer l'opération surveillée : toute erreur est seulement journalisée.
 */
final class SecurityMonitor
{
    public const INFO = 'info';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    /** Actions du journal d'audit qui changent des droits ou des protections : alerte immédiate. */
    public const ALERT_ACTIONS = [
        'institutional_admin_granted', 'institutional_admin_revoked',
        'institutional_account_created', 'institutional_account_access',
        'institutional_account_activated', 'institutional_account_deactivated',
        'academic_access_rule_created', 'academic_access_rule_disabled',
        'two_factor_disabled', 'two_factor_reset', 'two_factor_recovery_code_used',
        'platform_module_paused', 'platform_module_resumed', 'platform_module_disabled', 'platform_institution_status_changed', 'platform_security_exported_full', 'platform_account_suspended', 'platform_account_reactivated', 'platform_sessions_revoked', 'platform_account_recovered', 'platform_branding_published', 'platform_branding_rolled_back', 'platform_settings_updated', 'platform_support_access_requested', 'support_access_approved', 'support_access_revoked',
        'institution_installed', 'audit_pending_rows_sealed', 'platform_demo_account_retired', 'platform_admin_designated',
    ];

    /** Libellés des alertes immédiates : titre lisible du courriel et de l'incident ; la clé technique reste dans le message. */
    public const ALERT_LABELS = [
        'institutional_admin_granted' => 'administrateur institutionnel désigné',
        'institutional_admin_revoked' => 'administrateur institutionnel retiré',
        'institutional_account_created' => 'compte institutionnel créé',
        'institutional_account_access' => 'droits d’un compte institutionnel modifiés',
        'institutional_account_activated' => 'compte institutionnel activé',
        'institutional_account_deactivated' => 'compte institutionnel désactivé',
        'academic_access_rule_created' => 'règle d’accès académique créée',
        'academic_access_rule_disabled' => 'règle d’accès académique désactivée',
        'two_factor_disabled' => 'double authentification désactivée',
        'two_factor_reset' => 'double authentification réinitialisée',
        'two_factor_recovery_code_used' => 'code de secours utilisé',
        'platform_module_paused' => 'module mis en maintenance',
        'platform_module_resumed' => 'module rouvert',
        'platform_module_disabled' => 'module désactivé',
        'platform_institution_status_changed' => 'statut de l’établissement modifié',
        'platform_security_exported_full' => 'journaux exportés avec adresses IP',
        'platform_account_suspended' => 'compte suspendu',
        'platform_account_reactivated' => 'compte réactivé',
        'platform_sessions_revoked' => 'sessions fermées',
        'platform_account_recovered' => 'super administrateur récupéré depuis le serveur',
        'platform_branding_published' => 'identité visuelle publiée',
        'platform_branding_rolled_back' => 'identité visuelle ramenée à la version précédente',
        'platform_settings_updated' => 'paramètres globaux modifiés',
        'platform_support_access_requested' => 'accès d’assistance demandé',
        'support_access_approved' => 'accès d’assistance approuvé par l’université',
        'support_access_revoked' => 'accès d’assistance révoqué',
        'institution_installed' => 'établissement installé',
        'audit_pending_rows_sealed' => 'journal d’audit scellé manuellement',
        'platform_demo_account_retired' => 'super administrateur de démonstration désactivé',
        'platform_admin_designated' => 'super administrateur désigné depuis le serveur',
        'student_account_revoke' => 'sessions d’un compte étudiant fermées',
        'student_account_verify' => 'vérification d’adresse d’un compte étudiant relancée',
    ];

    /** Libellé lisible d'une action d'audit alertée ; une action inconnue garde sa clé, jamais un titre vide. */
    public static function alertLabel(string $action): string
    {
        return self::ALERT_LABELS[$action] ?? str_replace('_', ' ', $action);
    }

    /** Opérations administratives sensibles : reprises dans le rapport quotidien. */
    public const DIGEST_ACTIONS = [
        'institutional_account_identity', 'professor_account_link_changed', 'platform_permission_cache_refreshed', 'academic_structure_university_saved', 'platform_incident_updated', 'platform_security_exported', 'platform_backup_requested', 'platform_backup_check_requested', 'platform_restore_test_recorded', 'platform_branding_draft_saved', 'support_access_refused', 'platform_support_access_ended',
        'enrollment_activation_threshold_changed', 'two_factor_enabled', 'two_factor_recovery_codes_regenerated',
        'finance_tariff_created', 'finance_tariff_updated', 'finance_tariff_activated', 'finance_tariff_repriced', 'finance_tariff_archived',
    ];

    public function record(string $event, string $severity, ?User $user = null, array $context = [], ?string $identifier = null, ?Request $request = null): void
    {
        try {
            $request ??= $this->currentRequest();
            $row = [
                'event' => $event,
                'severity' => $severity,
                'user_id' => $user?->getKey(),
                'identifier' => $identifier !== null ? mb_substr(mb_strtolower(trim($identifier)), 0, 255) : null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? (mb_substr((string) $request->userAgent(), 0, 255) ?: null) : null,
                'method' => $request?->method(),
                'path' => $request ? mb_substr('/'.ltrim($request->path(), '/'), 0, 255) : null,
                'context' => $context === [] ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
            ];
            DB::table('security_events')->insert($row);
            Log::channel('security')->log($severity === self::CRITICAL ? 'critical' : $severity, 'security.'.$event, array_merge($row, ['context' => $context]));
            $this->detect($row, $user, $context);
        } catch (Throwable $exception) {
            Log::error('security.monitor_failed', ['event' => $event, 'message' => $exception->getMessage()]);
        }
    }

    /** Appelé après l'écriture d'une ligne du journal d'audit (une fois la transaction validée). */
    public function audited(AcademicAudit $audit): void
    {
        $alert = in_array($audit->action, self::ALERT_ACTIONS, true) || str_starts_with($audit->action, 'student_account_');
        if (! $alert && ! in_array($audit->action, self::DIGEST_ACTIONS, true) && ! str_starts_with($audit->action, 'refund_')) {
            return;
        }
        $actor = $audit->actor_id ? User::find($audit->actor_id) : null;
        $context = ['audit_id' => $audit->id, 'action' => $audit->action, 'entity' => $audit->entity_type.'#'.$audit->entity_id, 'reason' => $audit->reason];
        $this->record($alert ? 'sensitive_change' : 'administrative_operation', $alert ? self::WARNING : self::INFO, $actor, $context);
    }

    private function detect(array $row, ?User $user, array $context): void
    {
        $rules = config('security.monitoring');
        match ($row['event']) {
            'login_succeeded' => $this->newLocation($row, $user, (int) $rules['new_ip_lookback_days']),
            'login_failed' => $this->failedLogins($row, $rules),
            'access_denied' => $this->threshold('access_denied', $user ? ['user_id', $user->getKey()] : ['ip', $row['ip']], $rules['access_denied_per_actor'],
                'Rafale de refus d’accès', 'Un même '.($user ? 'compte ('.$user->email.')' : 'visiteur ('.$row['ip'].')').' a reçu de nombreux refus d’accès : possible balayage de ressources (IDOR) ou compte compromis.'),
            'login_locked', 'two_factor_locked' => $this->alert($row['event'].':'.($row['identifier'] ?? $row['user_id']), 'Compte verrouillé après des échecs répétés',
                'Le compte '.($row['identifier'] ?? $user?->email ?? '?').' a été temporairement verrouillé ('.$row['event'].') depuis '.$row['ip'].'.', $row),
            'sensitive_change' => $this->alert('change:'.($context['audit_id'] ?? uniqid()), 'Changement de droits ou de protection : '.self::alertLabel((string) ($context['action'] ?? '')),
                ($user?->email ?? 'Exploitation (ligne de commande)').' a effectué « '.self::alertLabel((string) ($context['action'] ?? '')).' » ('.($context['action'] ?? '').') sur '.($context['entity'] ?? '?').'. Motif : '.($context['reason'] ?? '—'), $row),
            'password_reset' => $user && $this->privileged($user) ? $this->alert('reset:'.$user->getKey().':'.now()->format('YmdHi'), 'Mot de passe réinitialisé (compte privilégié)',
                'Le mot de passe de '.$user->email.' a été réinitialisé par lien email depuis '.$row['ip'].'.', $row) : null,
            'malware_blocked' => $this->alert('malware:'.($row['ip'] ?? '').':'.($context['signature'] ?? ''), 'Fichier malveillant bloqué',
                'Un fichier téléversé a été refusé par l’antivirus (signature : '.($context['signature'] ?? '?').', champ : '.($context['field'] ?? '?').') depuis '.$row['ip'].' par '.($user ? $user->email : 'un visiteur').'.', $row),
            'antivirus_unavailable' => $this->alert('antivirus:'.now()->format('YmdH'), 'Antivirus injoignable',
                ($context['message'] ?? '').' Les dépôts de fichiers sont refusés tant qu’il ne répond pas (SECURITY_CLAMAV_FAIL_CLOSED).', $row),
            'backup_failed', 'backup_stale' => $this->alert($row['event'].':'.now()->format('YmdH'), $row['event'] === 'backup_failed' ? 'Échec de la sauvegarde' : 'Sauvegarde absente, ancienne ou altérée',
                ($context['message'] ?? '').' Vérifiez sans attendre : sans sauvegarde récente, une attaque par rançongiciel ou une panne serait irréversible.', $row),
            'platform_health_alert' => $this->alert('health:'.($context['rule'] ?? '?'), 'Santé de la plateforme : '.($context['title'] ?? ''),
                ($context['message'] ?? '').' Détail sur l’écran Monitoring de la console plateforme ; l’incident se résout seul au retour à la normale.', $row, [], 21600),
            default => null,
        };
    }

    /** Connexion d'un compte privilégié depuis une adresse jamais vue : alerte au titulaire et à l'équipe de sécurité. */
    private function newLocation(array $row, ?User $user, int $days): void
    {
        if (! $user || ! $row['ip'] || ! $this->privileged($user)) {
            return;
        }
        $history = DB::table('security_events')->where('user_id', $user->getKey())->where('event', 'login_succeeded')
            ->where('created_at', '>=', now()->subDays($days));
        if ((clone $history)->count() <= 1 || (clone $history)->where('ip', $row['ip'])->count() > 1) {
            return; // première connexion connue (pas de référence) ou adresse déjà vue
        }
        $body = 'Connexion au compte '.$user->email.' depuis une adresse inhabituelle : '.$row['ip']
            ."\nNavigateur : ".($row['user_agent'] ?? 'inconnu')."\nDate : ".now()->toDateTimeString()
            ."\n\nSi ce n’est pas vous : changez votre mot de passe, régénérez vos codes de secours et prévenez l’équipe de sécurité.";
        DB::table('security_events')->insert(['event' => 'new_location_alert', 'severity' => self::WARNING, 'user_id' => $user->getKey(), 'ip' => $row['ip'], 'created_at' => now()]);
        $this->alert('new-ip:'.$user->getKey().':'.$row['ip'], 'Connexion depuis une nouvelle adresse', $body, $row,
            config('security.monitoring.notify_account_holder') ? [$user->email] : []);
    }

    private function failedLogins(array $row, array $rules): void
    {
        if ($row['ip']) {
            $this->threshold('login_failed', ['ip', $row['ip']], $rules['failed_logins_per_ip'], 'Échecs de connexion répétés depuis une même adresse',
                'L’adresse '.$row['ip'].' accumule des échecs de connexion : possible attaque par force brute ou réutilisation de mots de passe volés.');
        }
        if ($row['identifier'] && ($target = User::whereRaw('lower(email) = ?', [$row['identifier']])->first()) && $this->privileged($target)) {
            $this->threshold('login_failed', ['identifier', $row['identifier']], $rules['failed_logins_per_account'], 'Échecs de connexion sur un compte privilégié',
                'Le compte privilégié '.$row['identifier'].' accumule des échecs de connexion (dernière adresse : '.$row['ip'].').');
        }
    }

    /** @param array{0: string, 1: mixed} $key */
    private function threshold(string $event, array $key, array $rule, string $subject, string $body): void
    {
        [$column, $value] = $key;
        $count = DB::table('security_events')->where('event', $event)->where($column, $value)
            ->where('created_at', '>=', now()->subMinutes($rule['minutes']))->count();
        if ($count >= $rule['count']) {
            $this->alert("{$event}:{$column}:{$value}", $subject, $body."\n{$count} événements en {$rule['minutes']} minutes.", ['event' => $event, $column => $value], [], $rule['minutes'] * 60);
        }
    }

    /** Envoie une alerte une seule fois par clé et par fenêtre, à l'équipe de sécurité (et éventuellement au titulaire). */
    private function alert(string $key, string $subject, string $body, array $row, array $extra = [], int $window = 3600): void
    {
        // Chaque détection ouvre un incident, ou en incrémente un déjà ouvert pour la même clé (Centre de sécurité).
        // Les changements faits par le super administrateur lui-même restent dans l'audit sans ouvrir d'incident.
        $own = ($row['event'] ?? null) === 'sensitive_change' && ! empty($row['user_id']) && (bool) User::find($row['user_id'])?->hasRole('super-admin');
        if (! $own) {
            app(PlatformIncidents::class)->raise($key, $subject, ($row['severity'] ?? null) === self::CRITICAL ? self::CRITICAL : self::WARNING, (string) ($row['event'] ?? 'alerte'));
        }
        if (! Cache::add('security-alert:'.sha1($key), true, $window)) {
            return;
        }
        Log::channel('security')->critical('security.alert', ['subject' => $subject, 'key' => $key, 'event' => $row['event'] ?? null]);
        $recipients = array_values(array_unique([...config('security.monitoring.alert_recipients', []), ...$extra]));
        if ($recipients === []) {
            return;
        }
        try {
            Mail::raw($body."\n\n— ".config('app.name').', détection d’intrusion', fn ($message) => $message->to($recipients)->subject('[Sécurité] '.$subject));
        } catch (Throwable $exception) {
            Log::error('security.alert_mail_failed', ['subject' => $subject, 'message' => $exception->getMessage()]);
        }
    }

    private function privileged(User $user): bool
    {
        $roles = (array) config('security.mfa.required_roles', []);

        return $roles !== [] && $user->roles()->whereIn('name', $roles)->exists();
    }

    private function currentRequest(): ?Request
    {
        return app()->bound('request') && (! app()->runningInConsole() || app()->runningUnitTests()) ? request() : null;
    }
}
