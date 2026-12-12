<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Modules\Platform\Application\Operations\BackupLedger;
use App\Modules\Platform\Application\Operations\OperationsBoard;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

/**
 * Opérations : historique des sauvegardes, tâches planifiées, version, maintenance, cache des permissions.
 * Aucune commande système n'est lancée depuis le navigateur : une sauvegarde ou une vérification est demandée, puis
 * exécutée par le planificateur ; la restauration reste une commande serveur, la console n'en consigne que les tests.
 */
final class PlatformOperationsController
{
    public function index(Request $request, OperationsBoard $board)
    {
        return Inertia::render('dashboard/platform/Operations', [
            ...$board->page(),
            'canOperateBackups' => $request->user()->can('operate platform backups'),
        ]);
    }

    public function refresh(Request $request, PermissionRegistrar $registrar)
    {
        $data = $request->validate(['reason' => 'required|string|min:8|max:500']);
        $registrar->forgetCachedPermissions();
        Audit::record($request->user()->id, 'platform_permission_cache_refreshed', $request->user(), $data['reason']);

        return back(303)->with('success', 'Cache des permissions actualisé.');
    }

    public function backup(Request $request, BackupLedger $ledger)
    {
        $data = $request->validate(['kind' => 'required|in:backup,check', 'reason' => 'required|string|min:8|max:500']);
        $ledger->request($data['kind'], $request->user(), $data['reason']);

        return back(303)->with('success', $data['kind'] === 'backup'
            ? 'Sauvegarde demandée : elle démarre à la minute suivante et apparaît dans l’historique.'
            : 'Vérification demandée : elle démarre à la minute suivante.');
    }

    public function restoreTest(Request $request, BackupLedger $ledger)
    {
        $data = $request->validate([
            'file' => ['required', 'string', 'max:255', 'regex:/^[\w.-]+$/'],
            'succeeded' => 'required|boolean',
            'tables' => 'nullable|integer|min:0|max:100000',
            'notes' => 'required|string|min:8|max:2000',
        ]);
        $ledger->recordRestoreTest($request->user(), $data['file'], (bool) $data['succeeded'], $data['tables'] ?? null, $data['notes']);

        return back(303)->with('success', 'Test de restauration consigné.');
    }
}
