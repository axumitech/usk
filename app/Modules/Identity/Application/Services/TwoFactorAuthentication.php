<?php

namespace App\Modules\Identity\Application\Services;

use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Vérification en deux étapes (SEC-V06) : enrôlement, contrôle des codes, codes de secours, réinitialisation. */
final class TwoFactorAuthentication
{
    public const RECOVERY_CODES = 8;

    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** La fonction de l'utilisateur impose-t-elle la vérification en deux étapes ? */
    public function required(User $user): bool
    {
        $roles = config('security.mfa.required_roles', []);

        return (bool) config('security.mfa.enforce') && $roles !== [] && $user->roles()->whereIn('name', $roles)->exists();
    }

    /** Prépare un nouveau secret ; il n'est actif qu'après confirmation d'un premier code. */
    public function begin(User $user): void
    {
        DB::transaction(function () use ($user) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_if($this->enabled($locked), 409, 'La vérification en deux étapes est déjà active.');
            $locked->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        });
        $user->refresh();
    }

    /** @return list<string>|null codes de secours en clair, affichés une seule fois ; null si le code est faux */
    public function confirm(User $user, string $code): ?array
    {
        $codes = DB::transaction(function () use ($user, $code) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if ($this->enabled($locked) || $locked->two_factor_secret === null) {
                return null;
            }
            $step = Totp::verify($locked->two_factor_secret, $code);
            if ($step === null) {
                return null;
            }
            [$plain, $hashed] = $this->newRecoveryCodes();
            $locked->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step, 'two_factor_recovery_codes' => $hashed])->save();
            Audit::record($locked->id, 'two_factor_enabled', $locked, 'Activation par l’utilisateur.');

            return $plain;
        });
        $user->refresh();

        return $codes;
    }

    /** Contrôle d'un code de l'application ou d'un code de secours (consommé). */
    public function verify(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if (! $this->enabled($locked)) {
                return false;
            }
            $step = Totp::verify($locked->two_factor_secret, $code, $locked->two_factor_last_step);
            if ($step !== null) {
                $locked->forceFill(['two_factor_last_step' => $step])->save();

                return true;
            }
            $hash = $this->hashRecoveryCode($code);
            $remaining = $locked->two_factor_recovery_codes ?? [];
            $index = $hash === null ? false : array_search($hash, $remaining, true);
            if ($index === false) {
                return false;
            }
            array_splice($remaining, $index, 1);
            $locked->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            Audit::record($locked->id, 'two_factor_recovery_code_used', $locked, null, ['remaining' => count($remaining)]);

            return true;
        });
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($this->enabled($locked), 409);
            [$plain, $hashed] = $this->newRecoveryCodes();
            $locked->forceFill(['two_factor_recovery_codes' => $hashed])->save();
            Audit::record($locked->id, 'two_factor_recovery_codes_regenerated', $locked);

            return $plain;
        });
    }

    /** Désactivation par l'utilisateur, ou réinitialisation par l'exploitation (perte du téléphone). */
    public function disable(User $user, ?int $actorId, string $reason): void
    {
        DB::transaction(function () use ($user, $actorId, $reason) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            $locked->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
            Audit::record($actorId, $actorId === $locked->id ? 'two_factor_disabled' : 'two_factor_reset', $locked, $reason);
        });
        $user->refresh();
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** QR code de l'enrôlement en cours, en data URI SVG (autorisé par la CSP `img-src data:`). */
    public function qrCode(User $user): ?string
    {
        if ($user->two_factor_secret === null || $this->enabled($user)) {
            return null;
        }
        $uri = Totp::uri((string) config('app.name', 'USK'), $user->email, $user->two_factor_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private function newRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $plain[] = Str::lower(Str::random(5).'-'.Str::random(5));
        }

        return [$plain, array_map(fn ($code) => $this->hashRecoveryCode($code), $plain)];
    }

    private function hashRecoveryCode(string $code): ?string
    {
        $normalized = Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return strlen($normalized) === 10 ? hash_hmac('sha256', $normalized, (string) config('app.key')) : null;
    }
}
