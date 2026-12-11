<?php

use Database\Migrations\Support\InstitutionalAclJournal;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/support/InstitutionalAclJournal.php';

/**
 * Console plateforme (PR 1) : une permission par section, attribuée au seul rôle `super-admin`.
 * Additive : les 4 permissions de plateforme existantes et les autres rôles ne changent pas.
 * La liste est figée ici (et non lue dans UniversityRoles) pour que la migration reste rejouable à l'identique.
 * Le journal des habilitations permet un retour arrière exact, refusé si l'état a divergé depuis.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage platform institutions', 'manage platform branding', 'manage platform modules', 'view platform security',
        'view platform monitoring', 'supervise platform accounts', 'operate platform backups', 'configure platform settings',
    ];

    public function up(): void
    {
        InstitutionalAclJournal::apply('platform-console', ['super-admin'], self::PERMISSIONS, function () {
            foreach (self::PERMISSIONS as $name) {
                Permission::findOrCreate($name, 'web');
            }
            Role::findOrCreate('super-admin', 'web')->givePermissionTo(self::PERMISSIONS);
        });
    }

    public function down(): void
    {
        InstitutionalAclJournal::restore('platform-console');
    }
};
