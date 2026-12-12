<?php

namespace App\Modules\Platform\Application\Support;

use App\Models\Platform\SupportAccessGrant;
use App\Models\User;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\InstitutionContext;
use App\Modules\Platform\Application\PlatformNotices;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Accès d'assistance (PR 11) : un super administrateur demande, avec un motif, à consulter l'espace d'administration
 * de l'université ; l'administrateur de l'université approuve ou refuse ; l'accès expire seul et reste révocable.
 * Pendant l'accès, seule la lecture des écrans d'administration est ouverte (jamais une écriture, un fichier ou un export).
 */
final class SupportAccess
{
    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const EXPIRED = 'expired';

    public const REFUSED = 'refused';

    public const REVOKED = 'revoked';

    public const STALE = 'stale';

    /** Écrans d'administration jamais ouverts pendant un accès : fichiers, pièces, exports et documents générés. */
    private const NEVER = '/(download|file|photo|export|receipt|copy|certified|minutes|preview|template-asset|check|feedback|version)/';

    /** @var array<int, SupportAccessGrant|false> accès actif mémorisé par compte, pour la durée de la requête. */
    private array $active = [];

    public static function enabled(): bool
    {
        return (bool) config('platform.support_access.enabled', false);
    }

    /** @return list<int> */
    public static function durations(): array
    {
        return array_values(array_map('intval', (array) config('platform.support_access.durations', [60, 120, 240])));
    }

    /** Écran d'administration consultable pendant un accès d'assistance (lecture seule). */
    public static function readable(string $route): bool
    {
        return str_starts_with($route, 'dashboard.admin.') && ! str_starts_with($route, 'dashboard.admin.support-access') && ! preg_match(self::NEVER, $route);
    }

    public function status(SupportAccessGrant $grant): string
    {
        return match (true) {
            $grant->revoked_at !== null => self::REVOKED,
            $grant->refused_at !== null => self::REFUSED,
            $grant->approved_at === null => $grant->created_at?->lt(now()->subHours((int) config('platform.support_access.pending_hours', 24))) ? self::STALE : self::PENDING,
            $grant->expires_at !== null && $grant->expires_at->isFuture() => self::ACTIVE,
            default => self::EXPIRED,
        };
    }

    /** Accès en cours pour ce compte, ou null (toujours null quand la fonctionnalité est désactivée). */
    public function active(User $user): ?SupportAccessGrant
    {
        if (! self::enabled() || ! $user->hasRole('super-admin')) {
            return null;
        }
        $grant = $this->active[$user->id] ??= SupportAccessGrant::query()
            ->where('user_id', $user->id)->whereNotNull('approved_at')->whereNull('revoked_at')
            ->where('starts_at', '<=', now())->where('expires_at', '>', now())
            ->whereIn('university_id', InstitutionContext::query()->select('id'))
            ->latest('id')->first() ?? false;

        return $grant ?: null;
    }

    /** Ouvre la lecture de l'espace d'administration pour cette requête seulement (jamais en base) et la journalise. */
    public function enter(User $user, SupportAccessGrant $grant, string $route): void
    {
        $user->enterSupportReading();
        app(SecurityMonitor::class)->record('support_access_used', SecurityMonitor::INFO, $user, ['grant' => $grant->id, 'route' => $route]);
    }

    public function request(User $actor, string $reason, int $minutes): SupportAccessGrant
    {
        $this->ensureEnabled();
        if (! in_array($minutes, self::durations(), true)) {
            throw ValidationException::withMessages(['duration' => 'Durée non proposée.']);
        }
        $university = InstitutionContext::query()->first();
        if (! $university) {
            throw ValidationException::withMessages(['reason' => 'Aucun établissement n’est configuré.']);
        }

        $grant = DB::transaction(function () use ($actor, $reason, $minutes, $university) {
            $open = SupportAccessGrant::query()->where('user_id', $actor->id)->whereNull('revoked_at')->whereNull('refused_at')->lockForUpdate()->get()
                ->first(fn (SupportAccessGrant $grant) => in_array($this->status($grant), [self::PENDING, self::ACTIVE], true));
            if ($open) {
                throw ValidationException::withMessages(['reason' => $this->status($open) === self::ACTIVE
                    ? 'Un accès d’assistance est déjà en cours.' : 'Une demande est déjà en attente d’approbation.']);
            }
            $grant = SupportAccessGrant::query()->create([
                'university_id' => $university->id, 'user_id' => $actor->id, 'scope' => 'read', 'reason' => $reason, 'duration_minutes' => $minutes,
            ]);
            Audit::record($actor->id, 'platform_support_access_requested', $grant, $reason, ['grant' => $grant->id, 'minutes' => $minutes, 'scope' => 'read']);

            return $grant;
        });
        $this->notify($this->approvers(), 'Demande d’accès d’assistance',
            $actor->full_name.' (super administrateur) demande à consulter l’espace d’administration en lecture seule pendant '.($minutes / 60).' h.'
            ."\nMotif : ".$reason."\n\nRien n’est ouvert tant qu’un administrateur de l’université n’a pas approuvé la demande : "
            .route('dashboard.admin.support-access.index'));
        app(PlatformNotices::class)->send($this->approvers(), 'Demande d’accès d’assistance à examiner', $actor->full_name.' · '.($minutes / 60).' h en lecture seule',
            route('dashboard.admin.support-access.index', [], false), $reason);

        return $grant;
    }

    public function approve(SupportAccessGrant $grant, User $admin, ?string $reason): void
    {
        $this->ensureEnabled();
        DB::transaction(function () use ($grant, $admin, $reason) {
            $grant = SupportAccessGrant::query()->lockForUpdate()->findOrFail($grant->id);
            $this->ensure($grant, self::PENDING, 'Cette demande ne peut plus être approuvée.');
            if ($grant->user_id === $admin->id) {
                throw ValidationException::withMessages(['reason' => 'Une demande ne peut pas être approuvée par son auteur.']);
            }
            $grant->forceFill([
                'approved_by' => $admin->id, 'approved_at' => now(), 'starts_at' => now(),
                'expires_at' => now()->addMinutes($grant->duration_minutes), 'decision_reason' => $reason,
            ])->save();
            Audit::record($admin->id, 'support_access_approved', $grant, $reason ?: $grant->reason, ['grant' => $grant->id, 'expires_at' => $grant->expires_at?->toIso8601String()]);
        });
        $this->tellRequester($grant, 'Accès d’assistance approuvé', 'Approuvé par '.$admin->full_name.' · '.($grant->duration_minutes / 60).' h', $reason);
    }

    public function refuse(SupportAccessGrant $grant, User $admin, string $reason): void
    {
        $this->ensureEnabled();
        DB::transaction(function () use ($grant, $admin, $reason) {
            $grant = SupportAccessGrant::query()->lockForUpdate()->findOrFail($grant->id);
            $this->ensure($grant, self::PENDING, 'Cette demande a déjà été traitée.');
            $grant->forceFill(['refused_by' => $admin->id, 'refused_at' => now(), 'decision_reason' => $reason])->save();
            Audit::record($admin->id, 'support_access_refused', $grant, $reason, ['grant' => $grant->id]);
        });
        $this->tellRequester($grant, 'Accès d’assistance refusé', 'Refusé par '.$admin->full_name, $reason);
    }

    /** Révocation par l'université ou fin anticipée par le demandeur. Fonctionne même fonctionnalité désactivée. */
    public function revoke(SupportAccessGrant $grant, User $actor, string $reason): void
    {
        DB::transaction(function () use ($grant, $actor, $reason) {
            $grant = SupportAccessGrant::query()->lockForUpdate()->findOrFail($grant->id);
            if (! in_array($this->status($grant), [self::PENDING, self::ACTIVE], true)) {
                throw ValidationException::withMessages(['reason' => 'Cet accès est déjà terminé.']);
            }
            $grant->forceFill(['revoked_by' => $actor->id, 'revoked_at' => now(), 'decision_reason' => $reason])->save();
            $own = $grant->user_id === $actor->id;
            Audit::record($actor->id, $own ? 'platform_support_access_ended' : 'support_access_revoked', $grant, $reason, ['grant' => $grant->id]);
        });
        if ($grant->user_id !== $actor->id) {
            $this->tellRequester($grant, 'Accès d’assistance révoqué', 'Révoqué par '.$actor->full_name, $reason);
        }
        unset($this->active[$grant->user_id]);
    }

    /** Retour arrière : révoque toutes les autorisations en attente ou en cours. */
    public function revokeAll(string $reason, ?User $actor = null): int
    {
        $count = 0;
        SupportAccessGrant::query()->whereNull('revoked_at')->whereNull('refused_at')->get()
            ->filter(fn (SupportAccessGrant $grant) => in_array($this->status($grant), [self::PENDING, self::ACTIVE], true))
            ->each(function (SupportAccessGrant $grant) use ($reason, $actor, &$count) {
                $grant->forceFill(['revoked_by' => $actor?->id, 'revoked_at' => now(), 'decision_reason' => $reason])->save();
                Audit::record($actor?->id, 'support_access_revoked', $grant, $reason, ['grant' => $grant->id, 'bulk' => true]);
                $this->tellRequester($grant, 'Accès d’assistance révoqué', 'Révoqué par l’exploitation', $reason);
                $count++;
            });
        $this->active = [];

        return $count;
    }

    /** @return list<array<string, mixed>> */
    public function history(?User $requester = null, int $limit = 20): array
    {
        $grants = SupportAccessGrant::query()->when($requester, fn ($query) => $query->where('user_id', $requester->id))
            ->latest('id')->limit($limit)->get();
        $names = User::query()->whereIn('id', $grants->flatMap(fn ($grant) => [$grant->user_id, $grant->approved_by, $grant->refused_by, $grant->revoked_by])->filter()->unique())
            ->get()->keyBy('id');
        $name = fn (?int $id) => $id ? ($names->get($id)->full_name ?? 'Compte supprimé') : null;

        return $grants->map(fn (SupportAccessGrant $grant) => [
            'id' => $grant->id, 'status' => $this->status($grant), 'scope' => $grant->scope, 'reason' => $grant->reason,
            'minutes' => $grant->duration_minutes, 'requester' => $name($grant->user_id),
            'requested_at' => $grant->created_at?->toIso8601String(), 'expires_at' => $grant->expires_at?->toIso8601String(),
            'approved_by' => $name($grant->approved_by), 'refused_by' => $name($grant->refused_by),
            'revoked_by' => $grant->revoked_at ? ($name($grant->revoked_by) ?? 'Exploitation (ligne de commande)') : null,
            'decision_reason' => $grant->decision_reason,
        ])->values()->all();
    }

    /** Administrateurs de l'université qui peuvent approuver (rôle complet, portée sur tout l'établissement). */
    public function approvers(): Collection
    {
        return User::role('admin')->whereDoesntHave('roles', fn ($query) => $query->where('name', 'super-admin'))->get()
            ->filter(fn (User $user) => $user->can('manage users') && ! $user->academicFaculties()->exists())->values();
    }

    private function ensureEnabled(): void
    {
        if (! self::enabled()) {
            throw ValidationException::withMessages(['reason' => 'L’accès d’assistance n’est pas activé sur ce serveur.']);
        }
    }

    private function ensure(SupportAccessGrant $grant, string $status, string $message): void
    {
        if ($this->status($grant) !== $status) {
            throw ValidationException::withMessages(['reason' => $message]);
        }
    }

    /** Cloche du demandeur : la décision de l'université, avec le lien vers l'écran Accès d'assistance. */
    private function tellRequester(SupportAccessGrant $grant, string $title, string $reference, ?string $comment): void
    {
        $requester = User::find($grant->user_id);
        if ($requester) {
            app(PlatformNotices::class)->send($requester, $title, $reference, route('dashboard.platform.support', [], false), $comment ?: null);
        }
    }

    /** @param  Collection<int, User>  $recipients */
    private function notify(Collection $recipients, string $subject, string $body): void
    {
        $emails = $recipients->pluck('email')->filter()->unique()->values()->all();
        if ($emails === []) {
            return;
        }
        try {
            Mail::raw($body."\n\n— ".config('app.name'), fn ($message) => $message->to($emails)->subject('[Assistance] '.$subject));
        } catch (Throwable $exception) {
            Log::error('support_access.mail_failed', ['message' => $exception->getMessage()]);
        }
    }
}
