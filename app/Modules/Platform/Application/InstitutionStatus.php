<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Statut de l'établissement courant.
 * - actif : fonctionnement normal ;
 * - en configuration : seuls l'administration et le super administrateur entrent ;
 * - en maintenance, suspendu : seul le super administrateur entre.
 * Le site public reste en ligne. Aucun statut ne supprime de donnée ; is_active ne vaut faux que pour « suspendu ».
 */
final class InstitutionStatus
{
    public const ACTIVE = 'active';

    public const SETUP = 'setup';

    public const MAINTENANCE = 'maintenance';

    public const SUSPENDED = 'suspended';

    public const STATES = [self::ACTIVE, self::SETUP, self::MAINTENANCE, self::SUSPENDED];

    public const LABELS = [self::ACTIVE => 'Actif', self::SETUP => 'En configuration', self::MAINTENANCE => 'En maintenance', self::SUSPENDED => 'Suspendu'];

    private const CACHE = 'platform_institution_status';

    /** @return array{status: string, reason: ?string, since: ?string} */
    public function current(): array
    {
        return Cache::remember(self::CACHE, 30, function () {
            if (! Schema::hasColumn('universities', 'status')) {
                return ['status' => self::ACTIVE, 'reason' => null, 'since' => null];
            }
            $row = InstitutionContext::query()->first(['status', 'suspension_reason', 'suspended_at']);

            return [
                'status' => in_array($row?->status, self::STATES, true) ? $row->status : self::ACTIVE,
                'reason' => $row?->suspension_reason, 'since' => $row?->suspended_at?->toIso8601String(),
            ];
        });
    }

    /** Le compte peut-il utiliser l'application dans le statut actuel ? */
    public function admits(?User $user): bool
    {
        $status = $this->current()['status'];
        if ($status === self::ACTIVE || $user?->hasRole('super-admin')) {
            return true;
        }

        return $status === self::SETUP && (bool) $user?->hasRole('admin');
    }

    /**
     * Change le statut avec motif et révision. Avec $signOut, les sessions et jetons de tous les comptes
     * que le nouveau statut écarte sont révoqués tout de suite ; sinon ils sont arrêtés à leur requête suivante.
     *
     * @return int nombre de comptes qui avaient une session ou un jeton ouvert, désormais fermés
     */
    public function change(string $to, string $reason, User $actor, int $revision, bool $signOut): int
    {
        if (! in_array($to, self::STATES, true)) {
            throw ValidationException::withMessages(['status' => 'Statut inconnu.']);
        }

        $revoked = DB::transaction(function () use ($to, $reason, $actor, $revision, $signOut) {
            $institution = InstitutionContext::query()->lockForUpdate()->first();
            if (! $institution) {
                throw ValidationException::withMessages(['status' => 'Configurez d’abord l’identité de l’établissement.']);
            }
            if ((int) $institution->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'L’établissement a été modifié entre-temps. Rechargez la page avant de recommencer.']);
            }
            $from = $institution->status ?? self::ACTIVE;
            if ($from === $to) {
                throw ValidationException::withMessages(['status' => 'L’établissement est déjà dans ce statut.']);
            }
            $closing = $to !== self::ACTIVE;
            $institution->forceFill([
                'status' => $to, 'is_active' => $to !== self::SUSPENDED,
                'suspended_at' => $closing ? now() : null, 'suspension_reason' => $closing ? $reason : null,
                'revision' => $revision + 1,
            ])->save();
            $revoked = $closing && $signOut ? $this->signOutExcluded($to) : 0;
            Audit::record($actor->id, 'platform_institution_status_changed', $institution, $reason, ['from' => $from, 'to' => $to, 'signed_out' => $revoked]);

            return $revoked;
        });
        Cache::forget(self::CACHE);

        return $revoked;
    }

    /**
     * Révoque sessions, jetons et « se souvenir de moi » des comptes que le statut écarte.
     *
     * @return int comptes qui avaient une session ou un jeton ouvert
     */
    private function signOutExcluded(string $status): int
    {
        $kept = $status === self::SETUP ? ['super-admin', 'admin'] : ['super-admin'];
        $ids = User::query()->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', $kept))->pluck('id');
        $sessions = fn () => DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
        $tokens = fn () => DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass());
        $database = config('session.driver') === 'database';
        $closed = collect();
        foreach ($ids->chunk(500) as $chunk) {
            $closed = $closed->merge($tokens()->whereIn('tokenable_id', $chunk)->pluck('tokenable_id'))
                ->merge($database ? $sessions()->whereIn('user_id', $chunk)->pluck('user_id') : []);
            User::whereKey($chunk)->update(['remember_token' => Str::random(60)]);
            $tokens()->whereIn('tokenable_id', $chunk)->delete();
            if ($database) {
                $sessions()->whereIn('user_id', $chunk)->delete();
            }
        }

        return $closed->map(fn ($id) => (int) $id)->unique()->count();
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE);
    }
}
