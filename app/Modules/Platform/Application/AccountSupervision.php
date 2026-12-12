<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use App\Modules\Identity\Application\Services\RevokeCredentials;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Supervision des comptes depuis la console : identité, rôles, état, connexions et sessions, jamais de donnée métier
 * (dossier étudiant, notes, paiements). Suspension, réactivation et révocation, chacune motivée et auditée.
 * Règle de secours : au moins deux super administrateurs actifs (arbitrage 5).
 */
final class AccountSupervision
{
    public const PER_PAGE = 25;

    public const MIN_SUPER_ADMINS = 2;

    public const AUDIT_ACTIONS = ['platform_account_suspended', 'platform_account_reactivated', 'platform_sessions_revoked'];

    public function __construct(private readonly RevokeCredentials $revoke) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{q: string, role: string, state: string, mfa: string}
     */
    public function filters(array $input): array
    {
        return [
            'q' => Str::limit(trim((string) ($input['q'] ?? '')), 120, ''),
            'role' => preg_match('/^[a-z-]{1,40}$/', (string) ($input['role'] ?? '')) ? $input['role'] : '',
            'state' => in_array($input['state'] ?? null, ['active', 'suspended'], true) ? $input['state'] : '',
            'mfa' => in_array($input['mfa'] ?? null, ['on', 'off'], true) ? $input['mfa'] : '',
        ];
    }

    /** @param array{q: string, role: string, state: string, mfa: string} $filters */
    public function page(array $filters): LengthAwarePaginator
    {
        $sessions = $this->sessionsReadable()
            ? DB::table(config('session.table', 'sessions'))->selectRaw('count(*)')->whereColumn('user_id', 'users.id')->where('last_activity', '>=', $this->activeSince())
            : null;
        $query = User::query()->with('roles:id,name')->select(['users.id', 'first_name', 'last_name', 'post_name', 'email', 'deactivated_at', 'last_login_at', 'two_factor_confirmed_at'])
            ->when($sessions, fn (Builder $q) => $q->selectSub($sessions, 'sessions_count'))
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $like = '%'.mb_strtolower($filters['q']).'%';
                $q->where(fn (Builder $q) => $q->whereRaw('lower(email) like ?', [$like])->orWhereRaw('lower(first_name) like ?', [$like])->orWhereRaw('lower(last_name) like ?', [$like]));
            })
            ->when($filters['role'] !== '', fn (Builder $q) => $q->role($filters['role']))
            ->when($filters['state'] === 'active', fn (Builder $q) => $q->whereNull('deactivated_at'))
            ->when($filters['state'] === 'suspended', fn (Builder $q) => $q->whereNotNull('deactivated_at'))
            ->when($filters['mfa'] === 'on', fn (Builder $q) => $q->whereNotNull('two_factor_confirmed_at'))
            ->when($filters['mfa'] === 'off', fn (Builder $q) => $q->whereNull('two_factor_confirmed_at'))
            ->orderByRaw('deactivated_at is not null')->orderBy('last_name')->orderBy('first_name')->orderBy('users.id');

        return $query->paginate(self::PER_PAGE)->withQueryString()->through(fn (User $user) => [
            ...$this->identity($user),
            'sessions' => $sessions ? (int) $user->getAttribute('sessions_count') : null,
        ]);
    }

    /** Fiche d'un compte : identité, rôles, sessions et derniers événements de sécurité. @return array<string, mixed> */
    public function show(User $user): array
    {
        $events = DB::table('security_events')->where('user_id', $user->id)->latest('id')->limit(20)
            ->get(['id', 'event', 'severity', 'ip', 'user_agent', 'created_at'])
            ->map(fn ($row) => [
                'id' => $row->id, 'label' => SecurityCenter::EVENT_LABELS[$row->event] ?? $row->event, 'severity' => $row->severity,
                'ip' => $row->ip, 'device' => $row->user_agent ? Str::limit($row->user_agent, 80) : null, 'at' => Carbon::parse($row->created_at)->toIso8601String(),
            ]);
        $history = DB::table('academic_audits')->where('entity_type', 'users')->where('entity_id', $user->id)
            ->whereIn('action', [...self::AUDIT_ACTIONS, 'institutional_account_activated', 'institutional_account_deactivated', 'institutional_account_access', 'two_factor_reset', 'two_factor_disabled'])
            ->leftJoin('users as actors', 'actors.id', '=', 'academic_audits.actor_id')->latest('academic_audits.id')->limit(20)
            ->get(['academic_audits.id', 'academic_audits.action', 'academic_audits.reason', 'academic_audits.created_at', 'actors.email as actor'])
            ->map(fn ($row) => ['id' => $row->id, 'action' => $row->action, 'reason' => $row->reason, 'actor' => $row->actor ?? 'Système', 'at' => Carbon::parse($row->created_at)->toIso8601String()]);

        return [
            ...$this->identity($user->loadMissing('roles:id,name')),
            'last_login_ip' => $user->last_login_ip,
            'created_at' => $user->created_at?->toIso8601String(),
            'email_verified' => $user->email_verified_at !== null,
            'sessions' => $this->sessions($user),
            'sessionsReadable' => $this->sessionsReadable(),
            'events' => $events,
            'history' => $history,
        ];
    }

    public function suspend(User $target, User $actor, string $reason): void
    {
        DB::transaction(function () use ($target, $actor, $reason) {
            $this->lock();
            $user = $this->other($target, $actor, 'suspendre');
            if ($user->deactivated_at !== null) {
                throw ValidationException::withMessages(['account' => 'Ce compte est déjà suspendu.']);
            }
            $user->forceFill(['deactivated_at' => now()])->save();
            $this->keepTwoSuperAdmins($user);
            $this->keepAnAdministrator($user);
            $this->revoke->execute($user);
            Audit::record($actor->id, 'platform_account_suspended', $user, $reason);
        });
    }

    public function reactivate(User $target, User $actor, string $reason): void
    {
        DB::transaction(function () use ($target, $actor, $reason) {
            $user = $this->other($target, $actor, 'réactiver');
            if ($user->deactivated_at === null) {
                throw ValidationException::withMessages(['account' => 'Ce compte est déjà actif.']);
            }
            $user->forceFill(['deactivated_at' => null])->save();
            Audit::record($actor->id, 'platform_account_reactivated', $user, $reason);
        });
    }

    /**
     * Ferme une session précise (par sa référence) ou toutes les sessions et jetons du compte.
     * Sur son propre compte, la session en cours est conservée.
     *
     * @return int sessions fermées
     */
    public function revokeSessions(User $target, User $actor, string $reason, ?string $reference, ?string $currentSession): int
    {
        return DB::transaction(function () use ($target, $actor, $reason, $reference, $currentSession) {
            $keep = $target->is($actor) ? $currentSession : null;
            $table = fn () => DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $target->id)
                ->when($keep !== null, fn ($q) => $q->where('id', '!=', $keep));
            if ($reference !== null) {
                $id = $this->sessionsReadable() ? $table()->pluck('id')->first(fn ($id) => $this->reference($id) === $reference) : null;
                if ($id === null) {
                    throw ValidationException::withMessages(['session' => 'Cette session est déjà fermée.']);
                }
                $closed = $table()->where('id', $id)->delete();
            } else {
                $closed = $this->sessionsReadable() ? $table()->count() : 0;
                $this->revoke->execute($target, $keep);
            }
            Audit::record($actor->id, 'platform_sessions_revoked', $target, $reason, ['scope' => $reference === null ? 'all' : 'one', 'closed' => $closed]);

            return $closed;
        });
    }

    /** État de la règle de secours : super administrateurs actifs, et combien ont la double authentification. @return array{active: int, with_mfa: int, minimum: int} */
    public function breakGlass(): array
    {
        $active = User::role('super-admin')->whereNull('deactivated_at');

        return ['active' => (clone $active)->count(), 'with_mfa' => (clone $active)->whereNotNull('two_factor_confirmed_at')->count(), 'minimum' => self::MIN_SUPER_ADMINS];
    }

    /** Rôles existants, pour le filtre. @return list<string> */
    public function roles(): array
    {
        return Role::query()->orderBy('name')->pluck('name')->all();
    }

    /** @return array<string, mixed> */
    private function identity(User $user): array
    {
        return [
            'id' => $user->id, 'name' => trim($user->full_name) ?: $user->email, 'email' => $user->email,
            'roles' => $user->roles->pluck('name')->sort()->values()->all(),
            'active' => $user->deactivated_at === null, 'suspended_at' => $user->deactivated_at ? Carbon::parse($user->deactivated_at)->toIso8601String() : null,
            'last_login_at' => $user->last_login_at ? Carbon::parse($user->last_login_at)->toIso8601String() : null,
            'mfa' => $user->two_factor_confirmed_at !== null,
        ];
    }

    /** @return list<array{reference: string, ip: ?string, device: ?string, last_activity: string, active: bool}> */
    private function sessions(User $user): array
    {
        if (! $this->sessionsReadable()) {
            return [];
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)
            ->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($row) => [
                'reference' => $this->reference($row->id), 'ip' => $row->ip_address, 'device' => $row->user_agent ? Str::limit($row->user_agent, 90) : null,
                'last_activity' => Carbon::createFromTimestamp($row->last_activity)->toIso8601String(), 'active' => $row->last_activity >= $this->activeSince(),
            ])->all();
    }

    /** Référence publique d'une session : jamais l'identifiant lui-même, qui permettrait de la reprendre. */
    private function reference(string $id): string
    {
        return substr(hash_hmac('sha256', $id, (string) config('app.key')), 0, 16);
    }

    private function sessionsReadable(): bool
    {
        return config('session.driver') === 'database';
    }

    private function activeSince(): int
    {
        return now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp();
    }

    private function other(User $target, User $actor, string $verb): User
    {
        $user = User::lockForUpdate()->findOrFail($target->id);
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['account' => "Vous ne pouvez pas {$verb} votre propre compte. Demandez à l’autre super administrateur."]);
        }

        return $user;
    }

    private function lock(): void
    {
        // Sérialise les contrôles « deux super administrateurs » et « un administrateur » entre opérations simultanées.
        Role::whereIn('name', ['super-admin', 'admin'])->where('guard_name', 'web')->orderBy('id')->lockForUpdate()->get();
    }

    private function keepTwoSuperAdmins(User $user): void
    {
        if ($user->hasRole('super-admin') && User::role('super-admin')->whereNull('deactivated_at')->count() < self::MIN_SUPER_ADMINS) {
            throw ValidationException::withMessages(['account' => 'Refusé : la plateforme doit garder au moins deux super administrateurs actifs (compte de secours). Désignez-en un autre avant de suspendre celui-ci.']);
        }
    }

    private function keepAnAdministrator(User $user): void
    {
        if ($user->hasRole('admin') && ! User::administrators()->role('admin')->whereNotExists(fn ($q) => $q->from('academic_staff_faculties')->whereColumn('academic_staff_faculties.user_id', 'users.id'))->exists()) {
            throw ValidationException::withMessages(['account' => 'Refusé : conservez au moins un administrateur institutionnel actif, sans rattachement facultaire.']);
        }
    }
}
