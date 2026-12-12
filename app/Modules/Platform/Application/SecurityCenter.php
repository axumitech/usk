<?php

namespace App\Modules\Platform\Application;

use App\Models\Platform\PlatformIncident;
use App\Models\Student\AcademicAudit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lecture filtrée du journal d'audit scellé et des événements de sécurité, pour le Centre de sécurité.
 * Lecture seule : aucune ligne d'audit n'est jamais modifiée ni supprimée d'ici.
 */
final class SecurityCenter
{
    public const PER_PAGE = 25;

    public const EXPORT_LIMIT = 50000;

    /** Événements liés aux connexions (onglet « Connexions »). */
    public const LOGIN_EVENTS = ['login_succeeded', 'login_failed', 'login_locked', 'login_blocked_deactivated', 'login_password_accepted', 'two_factor_failed', 'two_factor_locked', 'step_up_confirmed', 'password_reset', 'new_location_alert'];

    public const EVENT_LABELS = [
        'login_succeeded' => 'Connexion réussie', 'login_failed' => 'Connexion échouée', 'login_locked' => 'Compte verrouillé',
        'login_blocked_deactivated' => 'Connexion d’un compte désactivé', 'login_password_accepted' => 'Mot de passe accepté, code attendu',
        'two_factor_failed' => 'Code de vérification erroné', 'two_factor_locked' => 'Vérification verrouillée', 'step_up_confirmed' => 'Identité reconfirmée',
        'password_reset' => 'Mot de passe réinitialisé', 'new_location_alert' => 'Connexion depuis une nouvelle adresse', 'access_denied' => 'Accès refusé',
        'sensitive_change' => 'Changement de droits ou de protection', 'administrative_operation' => 'Opération administrative',
        'malware_blocked' => 'Fichier malveillant bloqué', 'antivirus_unavailable' => 'Antivirus injoignable', 'admission_submitted' => 'Candidature déposée',
        'backup_completed' => 'Sauvegarde terminée', 'backup_failed' => 'Échec de la sauvegarde', 'backup_stale' => 'Sauvegarde absente ou ancienne', 'platform_health_alert' => 'Alerte de santé de la plateforme',
    ];

    /**
     * Normalise les filtres reçus de la requête (valeurs inconnues ignorées).
     *
     * @param  array<string, mixed>  $input
     * @return array{tab: string, q: string, event: string, severity: string, action: string, platform: bool, from: ?string, to: ?string}
     */
    public function filters(array $input): array
    {
        $date = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;

        return [
            'tab' => in_array($input['tab'] ?? null, ['logins', 'events', 'audit'], true) ? $input['tab'] : 'logins',
            'q' => Str::limit(trim((string) ($input['q'] ?? '')), 120, ''),
            'event' => preg_match('/^[a-z_]{1,64}$/', (string) ($input['event'] ?? '')) ? $input['event'] : '',
            'severity' => in_array($input['severity'] ?? null, ['info', 'warning', 'critical'], true) ? $input['severity'] : '',
            'action' => preg_match('/^[a-z0-9_]{1,80}$/', (string) ($input['action'] ?? '')) ? $input['action'] : '',
            'platform' => filter_var($input['platform'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'from' => $date($input['from'] ?? null), 'to' => $date($input['to'] ?? null),
        ];
    }

    /** @param array<string, mixed> $filters */
    public function eventQuery(array $filters): Builder
    {
        $query = DB::table('security_events')->leftJoin('users', 'users.id', '=', 'security_events.user_id');
        if ($filters['tab'] === 'logins') {
            $query->whereIn('security_events.event', self::LOGIN_EVENTS);
        }
        if ($filters['event'] !== '') {
            $query->where('security_events.event', $filters['event']);
        }
        if ($filters['severity'] !== '') {
            $query->where('security_events.severity', $filters['severity']);
        }
        if ($filters['q'] !== '') {
            $like = '%'.mb_strtolower($filters['q']).'%'; // « % » et « _ » saisis restent des jokers : sans danger en lecture
            $query->where(fn (Builder $q) => $q->where('security_events.ip', 'like', $like)->orWhere('security_events.identifier', 'like', $like)
                ->orWhereRaw('lower(users.email) like ?', [$like])->orWhere('security_events.path', 'like', $like));
        }
        $this->period($query, 'security_events.created_at', $filters);

        return $query->orderByDesc('security_events.id')->select([
            'security_events.id', 'security_events.event', 'security_events.severity', 'security_events.identifier', 'security_events.ip',
            'security_events.user_agent', 'security_events.method', 'security_events.path', 'security_events.created_at', 'users.email as user_email',
        ]);
    }

    /** @param array<string, mixed> $filters */
    public function auditQuery(array $filters): Builder
    {
        $query = DB::table('academic_audits')->leftJoin('users', 'users.id', '=', 'academic_audits.actor_id');
        if ($filters['action'] !== '') {
            $query->where('academic_audits.action', $filters['action']);
        }
        if ($filters['platform']) {
            $query->whereIn('academic_audits.action', [...PlatformActivity::PLATFORM_ACTIONS, ...array_values(FeatureManager::AUDIT_ACTIONS)]);
        }
        if ($filters['q'] !== '') {
            $like = '%'.mb_strtolower($filters['q']).'%'; // « % » et « _ » saisis restent des jokers : sans danger en lecture
            $query->where(fn (Builder $q) => $q->whereRaw('lower(users.email) like ?', [$like])->orWhereRaw('lower(academic_audits.reason) like ?', [$like])
                ->orWhere('academic_audits.action', 'like', $like)->orWhere('academic_audits.entity_type', 'like', $like));
        }
        $this->period($query, 'academic_audits.created_at', $filters);

        return $query->orderByDesc('academic_audits.id')->select([
            'academic_audits.id', 'academic_audits.action', 'academic_audits.entity_type', 'academic_audits.entity_id', 'academic_audits.reason',
            'academic_audits.created_at', 'users.email as actor_email',
        ]);
    }

    /** @param array<string, mixed> $filters */
    public function page(array $filters): LengthAwarePaginator
    {
        $audit = $filters['tab'] === 'audit';

        return ($audit ? $this->auditQuery($filters) : $this->eventQuery($filters))->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn ($row) => $audit ? [
                'id' => $row->id, 'action' => $row->action, 'entity' => $row->entity_type.' #'.$row->entity_id, 'actor' => $row->actor_email ?? 'Système',
                'reason' => $row->reason !== null ? Str::limit($row->reason, 200) : null, 'at' => Carbon::parse($row->created_at)->toIso8601String(),
            ] : [
                'id' => $row->id, 'event' => $row->event, 'label' => self::EVENT_LABELS[$row->event] ?? $row->event, 'severity' => $row->severity,
                'account' => $row->user_email ?? $row->identifier, 'ip' => $row->ip, 'device' => $row->user_agent !== null ? Str::limit($row->user_agent, 80) : null,
                'path' => $row->path !== null ? trim(($row->method ?? '').' '.$row->path) : null, 'at' => Carbon::parse($row->created_at)->toIso8601String(),
            ]);
    }

    /** Chiffres des dernières 24 heures et incidents en cours. @return array<string, int> */
    public function summary(): array
    {
        $since = now()->subDay();
        $events = fn () => DB::table('security_events')->where('created_at', '>=', $since);

        return [
            'failed_logins' => $events()->where('event', 'login_failed')->count(),
            'locked' => $events()->whereIn('event', ['login_locked', 'two_factor_locked'])->count(),
            'alerts' => $events()->where('severity', '!=', 'info')->count(),
            'open_incidents' => PlatformIncident::where('status', '!=', PlatformIncidents::RESOLVED)->count(),
        ];
    }

    /** Valeurs proposées dans les filtres (types d'événements et actions présents en base). @return array{events: array<string, string>, actions: list<string>} */
    public function choices(): array
    {
        $events = DB::table('security_events')->distinct()->orderBy('event')->pluck('event')
            ->mapWithKeys(fn ($event) => [$event => self::EVENT_LABELS[$event] ?? $event])->all();

        return ['events' => $events, 'actions' => AcademicAudit::query()->distinct()->orderBy('action')->pluck('action')->all()];
    }

    /** Adresse IP masquée : 192.168.x.x pour IPv4, les deux premiers groupes pour IPv6. */
    public static function maskIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return $ip;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            [$a, $b] = explode('.', $ip);

            return "{$a}.{$b}.x.x";
        }
        $groups = explode(':', $ip);

        return implode(':', array_slice($groups, 0, 2)).':x:x:x:x:x:x';
    }

    /** @param array<string, mixed> $filters */
    private function period(Builder $query, string $column, array $filters): void
    {
        if ($filters['from']) {
            $query->where($column, '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if ($filters['to']) {
            $query->where($column, '<=', Carbon::parse($filters['to'])->endOfDay());
        }
    }
}
