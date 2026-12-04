<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class EmailCollisions extends Command
{
    protected $signature = 'usk:email-collisions';

    protected $description = 'Liste les comptes partageant une même adresse e-mail à la casse près (aucune modification)';

    public function handle(): int
    {
        $addresses = DB::table('users')->selectRaw('lower(trim(email)) as address')->groupByRaw('lower(trim(email))')
            ->havingRaw('count(*) > 1')->pluck('address');
        if ($addresses->isEmpty()) {
            $this->info('Aucune collision d’adresse.');

            return self::SUCCESS;
        }
        $this->table(['Compte', 'Adresse', 'Créé le', 'Dernière connexion', 'Rôles'], User::with('roles')
            ->whereIn(DB::raw('lower(trim(email))'), $addresses)->orderByRaw('lower(email)')->get()
            ->map(fn (User $user) => [$user->id, $user->email, $user->created_at, $user->last_login_at, $user->getRoleNames()->join(', ')])->all());
        $this->warn('Renommez l’adresse du compte à écarter puis désactivez-le ; aucun compte n’est supprimé automatiquement.');

        return self::FAILURE;
    }
}
