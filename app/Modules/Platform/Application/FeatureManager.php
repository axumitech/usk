<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * État des modules du catalogue.
 * - ouvert : fonctionnement normal ;
 * - maintenance : pages fermées à tous sauf au super administrateur, tâches planifiées suspendues ;
 * - désactivé : pages, actions, téléchargements, menus, tâches et notifications coupés pour tous.
 * Aucun état ne touche aux données : réactiver rend le module à l'identique.
 * Chaque changement vérifie la révision lue (deux onglets ne s'écrasent pas), respecte les dépendances
 * et est historisé ; platform_module_pauses est tenue à jour pour un retour arrière sans ouverture involontaire.
 */
final class FeatureManager
{
    public const ENABLED = 'enabled';

    public const MAINTENANCE = 'maintenance';

    public const DISABLED = 'disabled';

    public const STATES = [self::ENABLED, self::MAINTENANCE, self::DISABLED];

    /** Action d'audit enregistrée pour chaque état d'arrivée. */
    public const AUDIT_ACTIONS = [
        self::ENABLED => 'platform_module_resumed',
        self::MAINTENANCE => 'platform_module_paused',
        self::DISABLED => 'platform_module_disabled',
    ];

    private const CACHE = 'platform_module_states';

    /** @return array<string, array{state: string, reason: ?string, changed_by: ?int, revision: int, updated_at: string}> */
    public function states(): array
    {
        return Cache::remember(self::CACHE, 30, function () {
            if (! Schema::hasTable('module_states')) {
                return [];
            }

            return DB::table('module_states')->get()->keyBy('module')->map(fn ($row) => [
                'state' => (string) $row->state, 'reason' => $row->reason, 'changed_by' => $row->changed_by,
                'revision' => (int) $row->revision, 'updated_at' => (string) $row->updated_at,
            ])->all();
        });
    }

    public function state(string $module): string
    {
        return ModuleCatalog::isEssential($module) ? self::ENABLED : ($this->states()[$module]['state'] ?? self::ENABLED);
    }

    public function revision(string $module): int
    {
        return $this->states()[$module]['revision'] ?? 0;
    }

    /** Le module fonctionne normalement (ses tâches planifiées peuvent tourner). */
    public function available(string $module): bool
    {
        return $this->state($module) === self::ENABLED;
    }

    public function disabled(string $module): bool
    {
        return $this->state($module) === self::DISABLED;
    }

    /** Maintenance en cours pour ce module, ou null. @return array{state: string, reason: ?string, changed_by: ?int, revision: int, updated_at: string}|null */
    public function maintenance(string $module): ?array
    {
        return $this->state($module) === self::MAINTENANCE ? $this->states()[$module] : null;
    }

    /** @return list<string> */
    public function disabledModules(): array
    {
        return array_values(array_filter(array_keys(ModuleCatalog::MODULES), fn (string $key) => $this->disabled($key)));
    }

    /**
     * Change l'état d'un module activable. Retourne false si l'état était déjà celui demandé.
     *
     * @param  int|null  $expectedRevision  révision lue par l'écran ; null pour ne pas la vérifier (usage interne)
     *
     * @throws ModuleChangeRefused révision dépassée ou dépendance non respectée
     */
    public function change(string $module, string $to, string $reason, User $actor, ?int $expectedRevision = null): bool
    {
        if (! ModuleCatalog::exists($module) || ModuleCatalog::isEssential($module)) {
            throw new InvalidArgumentException("Le module {$module} ne peut pas changer d'état.");
        }
        if (! in_array($to, self::STATES, true)) {
            throw new InvalidArgumentException("État inconnu : {$to}.");
        }

        $changed = DB::transaction(function () use ($module, $to, $reason, $actor, $expectedRevision) {
            $rows = DB::table('module_states')->lockForUpdate()->get()->keyBy('module');
            $current = $rows->get($module);
            $revision = (int) ($current->revision ?? 0);
            if ($expectedRevision !== null && $expectedRevision !== $revision) {
                throw new ModuleChangeRefused('Ce module a été modifié entre-temps (dans un autre onglet ou par un autre compte). Rechargez la page avant de recommencer.');
            }
            $from = $current->state ?? self::ENABLED;
            if ($from === $to) {
                return false;
            }
            $this->guardDependencies($module, $to, fn (string $key) => $rows->get($key)->state ?? self::ENABLED);

            $now = now();
            DB::table('module_states')->updateOrInsert(['module' => $module], [
                'state' => $to, 'reason' => $reason, 'changed_by' => $actor->id,
                'revision' => $revision + 1, 'created_at' => $current->created_at ?? $now, 'updated_at' => $now,
            ]);
            DB::table('module_state_changes')->insert([
                'module' => $module, 'from_state' => $from, 'to_state' => $to, 'reason' => $reason, 'changed_by' => $actor->id, 'created_at' => $now,
            ]);
            if ($to === self::ENABLED) {
                DB::table('platform_module_pauses')->where('module', $module)->delete();
            } else {
                DB::table('platform_module_pauses')->updateOrInsert(['module' => $module], ['reason' => $reason, 'paused_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
            }

            return true;
        });
        $this->forget();

        return $changed;
    }

    /**
     * Un module ne se désactive pas tant qu'un module qui en dépend reste actif,
     * et ne se rouvre pas tant qu'une de ses dépendances est désactivée.
     *
     * @param  callable(string): string  $stateOf
     */
    private function guardDependencies(string $module, string $to, callable $stateOf): void
    {
        $name = fn (string $key) => '« '.ModuleCatalog::MODULES[$key]['name'].' »';
        if ($to === self::DISABLED) {
            $active = array_filter(ModuleCatalog::dependents($module), fn (string $key) => $stateOf($key) !== self::DISABLED);
            if ($active !== []) {
                throw new ModuleChangeRefused('Désactivez d’abord les modules qui en dépendent : '.implode(', ', array_map($name, $active)).'.');
            }

            return;
        }
        $missing = array_filter(ModuleCatalog::MODULES[$module]['depends'], fn (string $key) => $stateOf($key) === self::DISABLED);
        if ($missing !== []) {
            throw new ModuleChangeRefused('Réactivez d’abord les modules dont il dépend : '.implode(', ', array_map($name, $missing)).'.');
        }
    }

    /** @return list<array{module: string, from: string, to: string, reason: string, by: ?string, at: string}> */
    public function history(int $limit = 20): array
    {
        return DB::table('module_state_changes')->leftJoin('users', 'users.id', '=', 'module_state_changes.changed_by')
            ->orderByDesc('module_state_changes.id')->limit($limit)
            ->get(['module_state_changes.*', 'users.first_name', 'users.last_name'])
            ->map(fn ($row) => [
                'module' => (string) $row->module, 'from' => (string) $row->from_state, 'to' => (string) $row->to_state, 'reason' => (string) $row->reason,
                'by' => $row->first_name !== null ? trim($row->first_name.' '.$row->last_name) : null, 'at' => (string) $row->created_at,
            ])->values()->all();
    }

    /**
     * Ce que l'interface doit savoir pour masquer les menus d'un module désactivé.
     * Les chemins du catalogue ne sont envoyés que si un module est désactivé.
     *
     * @return array{disabled: list<string>, paths?: array<string, string>}
     */
    public function frontend(): array
    {
        $disabled = $this->disabledModules();
        if ($disabled === []) {
            return ['disabled' => []];
        }
        $paths = [];
        foreach (ModuleCatalog::MODULES as $key => $module) {
            foreach ($module['paths'] as $path) {
                $paths[$path] = $key;
            }
        }

        return ['disabled' => $disabled, 'paths' => $paths];
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE);
    }
}
