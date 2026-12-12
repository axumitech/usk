<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use App\Modules\Identity\Application\Services\RevokeCredentials;
use App\Modules\Student\Application\Services\Audit;

/**
 * Super administrateurs créés par les données de démonstration (adresse …@usk.test, mot de passe connu).
 * Ils ne comptent jamais comme vrais responsables de la plateforme et sont désactivés dès qu'un vrai compte existe.
 */
final class DemoPlatformAccounts
{
    public const DOMAIN = '@usk.test';

    public function __construct(private readonly RevokeCredentials $revoke) {}

    public static function isDemo(string $email): bool
    {
        return str_ends_with(mb_strtolower($email), self::DOMAIN);
    }

    /** Super administrateurs actifs qui ne sont pas des comptes de démonstration. */
    public static function realActive(): int
    {
        return User::role('super-admin')->whereNull('deactivated_at')->where('email', 'not like', '%'.self::DOMAIN)->count();
    }

    /**
     * Désactive les super administrateurs de démonstration et ferme leurs sessions ; ils restent au journal.
     *
     * @return list<string> adresses désactivées
     */
    public function retire(User $replacement): array
    {
        $retired = [];
        foreach (User::role('super-admin')->whereNull('deactivated_at')->where('email', 'like', '%'.self::DOMAIN)->get() as $demo) {
            $demo->forceFill(['deactivated_at' => now()])->save();
            $this->revoke->execute($demo);
            Audit::record($replacement->id, 'platform_demo_account_retired', $demo, 'Remplacé par le responsable de la plateforme ('.$replacement->email.').');
            $retired[] = $demo->email;
        }

        return $retired;
    }
}
