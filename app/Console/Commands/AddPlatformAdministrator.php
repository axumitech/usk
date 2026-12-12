<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Application\Services\InstitutionalAccounts;
use App\Modules\Platform\Application\DemoPlatformAccounts;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Désigne un super administrateur depuis le serveur (la console ne peut pas en créer : un compte compromis ne doit pas
 * pouvoir s'en ajouter d'autres). Motivée, confirmée, inscrite dans l'audit et signalée en alerte. La personne reçoit
 * une invitation et choisit elle-même son mot de passe. Les super administrateurs de démonstration sont désactivés.
 */
final class AddPlatformAdministrator extends Command
{
    protected $signature = 'usk:platform-admin-add {email : Adresse personnelle du nouveau super administrateur}
        {--first-name= : Prénom} {--last-name= : Nom}
        {--reason= : Motif de la désignation (obligatoire)}
        {--show-links : Afficher le lien d’activation lorsque le courrier n’est pas encore configuré}';

    protected $description = 'Désigner un super administrateur (responsable de la plateforme) depuis le serveur.';

    public function handle(InstitutionalAccounts $accounts, DemoPlatformAccounts $demo): int
    {
        $data = ['email' => Str::lower(trim((string) $this->argument('email'))), 'first_name' => trim((string) $this->option('first-name')),
            'last_name' => trim((string) $this->option('last-name'))];
        $validator = Validator::make($data, ['email' => 'required|email|max:255', 'first_name' => 'required|string|max:120', 'last_name' => 'required|string|max:120']);
        if ($validator->fails()) {
            $this->error($validator->errors()->first().' (--first-name et --last-name sont obligatoires)');

            return self::FAILURE;
        }
        $reason = trim((string) $this->option('reason'));
        if (mb_strlen($reason) < 10) {
            $this->error('Indiquez un motif d’au moins 10 caractères avec --reason (qui a décidé de cette désignation, pourquoi).');

            return self::FAILURE;
        }
        if (DemoPlatformAccounts::isDemo($data['email'])) {
            $this->error('Une adresse de démonstration ne peut pas devenir super administrateur.');

            return self::FAILURE;
        }
        if (User::findByEmail($data['email'])) {
            $this->error('Cette adresse appartient déjà à un compte : choisissez une adresse personnelle dédiée.');

            return self::FAILURE;
        }
        if (! $this->confirm("Désigner {$data['first_name']} {$data['last_name']} ({$data['email']}) comme super administrateur ?")) {
            return self::FAILURE;
        }

        [$user, $retired] = DB::transaction(function () use ($data, $reason, $demo) {
            $user = User::create($data + ['password' => Str::random(48)]);
            $user->syncRoles(Role::findByName('super-admin', 'web'));
            Audit::record(null, 'platform_admin_designated', $user, 'Désignation depuis le serveur : '.$reason);

            return [$user, $demo->retire($user)];
        });

        $link = $accounts->invite($user);
        $this->info('Super administrateur créé pour '.$user->email.'. Une invitation lui a été adressée.');
        if ($this->option('show-links')) {
            $this->line('Lien personnel et temporaire, à transmettre à son seul titulaire :');
            $this->line($link);
        }
        foreach ($retired as $email) {
            $this->warn('Compte de démonstration '.$email.' désactivé : il ne donne plus accès à la console.');
        }
        $this->line('Super administrateurs réels actifs : '.DemoPlatformAccounts::realActive().'. Chacun active ensuite sa double authentification.');

        return self::SUCCESS;
    }
}
