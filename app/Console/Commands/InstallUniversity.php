<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Application\Services\InstitutionalAccounts;
use App\Modules\Platform\Application\DemoPlatformAccounts;
use App\Modules\Student\Application\Services\Audit;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Amorçage d'une installation réelle : rôles, droits et premiers comptes d'administration.
 * Aucun mot de passe n'est choisi ni connu : chaque titulaire active son compte par un lien personnel.
 */
class InstallUniversity extends Command
{
    protected $signature = 'usk:install
        {--email= : Adresse du premier administrateur institutionnel}
        {--last-name= : Nom} {--first-name= : Prénom} {--post-name= : Postnom}
        {--platform-email= : Adresse du responsable de la plateforme (facultatif)}
        {--platform-last-name=} {--platform-first-name=}
        {--show-links : Afficher les liens d’activation lorsque le courrier n’est pas encore configuré}';

    protected $description = 'Initialiser les rôles et créer les premiers comptes d’administration, sans donnée de démonstration.';

    public function handle(InstitutionalAccounts $accounts, DemoPlatformAccounts $demo): int
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('roles')) {
            $this->error('Les tables sont absentes. Exécutez php artisan migrate avant l’initialisation.');

            return self::FAILURE;
        }
        $this->callSilently('db:seed', ['--class' => RolePermissionSeeder::class, '--force' => true]);
        $this->info('Rôles et droits à jour.');

        $people = [];
        foreach (['admin' => '', 'super-admin' => 'platform-'] as $role => $prefix) {
            $label = $role === 'admin' ? 'administrateur institutionnel' : 'responsable de la plateforme';
            $email = $this->option($prefix.'email');
            if (! $email) {
                continue;
            }
            $holders = User::whereHas('roles', fn ($roles) => $roles->where('name', $role));
            // Le super administrateur de démonstration ne compte pas : le vrai responsable le remplace (voir plus bas).
            if ($role === 'super-admin') {
                $holders->whereNull('deactivated_at')->where('email', 'not like', '%'.DemoPlatformAccounts::DOMAIN);
            }
            if ($holders->exists()) {
                // Une relance ne doit jamais permettre d'ajouter un administrateur en contournant l'application.
                $this->warn('Un '.$label.' existe déjà : aucun compte créé. Pour les suivants : php artisan usk:platform-admin-add.');

                continue;
            }
            $data = ['email' => Str::lower(trim($email)), 'last_name' => $this->option($prefix.'last-name'), 'first_name' => $this->option($prefix.'first-name'),
                'post_name' => $prefix === '' ? $this->option('post-name') : null];
            $validator = Validator::make($data, ['email' => 'required|email|max:255', 'last_name' => 'required|string|max:120',
                'first_name' => 'required|string|max:120', 'post_name' => 'nullable|string|max:120']);
            if ($validator->fails()) {
                $this->error(Str::ucfirst($label).' : '.$validator->errors()->first());

                return self::FAILURE;
            }
            if (User::findByEmail($data['email']) || in_array($data['email'], array_column($people, 'email'), true)) {
                $this->error(Str::ucfirst($label).' : cette adresse appartient déjà à un autre compte.');

                return self::FAILURE;
            }
            $people[$role] = $data;
        }
        $retired = [];
        $created = DB::transaction(function () use ($people, $demo, &$retired) {
            $created = [];
            foreach ($people as $role => $data) {
                $user = User::create($data + ['password' => Str::random(48)]);
                $user->syncRoles(Role::findByName($role, 'web'));
                Audit::record($user->id, 'institution_installed', $user, 'Initialisation de la plateforme en ligne de commande.', ['role' => $role]);
                $created[] = $user;
                if ($role === 'super-admin') {
                    $retired = $demo->retire($user);
                }
            }

            return $created;
        });
        foreach ($retired as $email) {
            $this->warn('Compte de démonstration '.$email.' désactivé : il ne donne plus accès à la console.');
        }
        foreach ($created as $user) {
            $link = $accounts->invite($user);
            $this->info('Compte créé pour '.$user->email.'. Une invitation lui a été adressée.');
            if ($this->option('show-links')) {
                $this->line('Lien personnel et temporaire, à transmettre à son seul titulaire :');
                $this->line($link);
            }
        }
        if ($created === [] && ! User::whereHas('roles', fn ($roles) => $roles->where('name', 'admin'))->exists()) {
            $this->warn('Aucun administrateur institutionnel. Relancez avec --email, --last-name et --first-name.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
