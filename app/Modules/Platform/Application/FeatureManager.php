<?php

namespace App\Modules\Platform\Application;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * État des modules du catalogue. En PR 2a seule la maintenance existe (l'ancienne « pause ») :
 * elle ferme les pages du module à tous les comptes sauf au super administrateur, sans toucher aux données.
 * Chaque changement est historisé, et platform_module_pauses est tenue à jour pour un retour arrière sans perte.
 */
final class FeatureManager
{
    public const ENABLED = 'enabled';

    public const MAINTENANCE = 'maintenance';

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
        return $this->states()[$module]['state'] ?? self::ENABLED;
    }

    /** Maintenance en cours pour ce module, ou null s'il est ouvert. @return array{reason: ?string, changed_by: ?int, updated_at: string}|null */
    public function maintenance(string $module): ?array
    {
        $state = $this->states()[$module] ?? null;

        return $state !== null && $state['state'] === self::MAINTENANCE ? $state : null;
    }

    /** Ouvre ou met en maintenance un module activable. Retourne false si l'état était déjà celui demandé. */
    public function change(string $module, string $to, string $reason, User $actor): bool
    {
        if (! ModuleCatalog::exists($module) || ModuleCatalog::isEssential($module)) {
            throw new InvalidArgumentException("Le module {$module} ne peut pas changer d'état.");
        }
        if (! in_array($to, [self::ENABLED, self::MAINTENANCE], true)) {
            throw new InvalidArgumentException("État inconnu : {$to}.");
        }

        $changed = DB::transaction(function () use ($module, $to, $reason, $actor) {
            $current = DB::table('module_states')->where('module', $module)->lockForUpdate()->first();
            $from = $current->state ?? self::ENABLED;
            if ($from === $to) {
                return false;
            }
            $now = now();
            DB::table('module_states')->updateOrInsert(['module' => $module], [
                'state' => $to, 'reason' => $reason, 'changed_by' => $actor->id,
                'revision' => ($current->revision ?? 0) + 1, 'created_at' => $current->created_at ?? $now, 'updated_at' => $now,
            ]);
            DB::table('module_state_changes')->insert([
                'module' => $module, 'from_state' => $from, 'to_state' => $to, 'reason' => $reason, 'changed_by' => $actor->id, 'created_at' => $now,
            ]);
            if ($to === self::MAINTENANCE) {
                DB::table('platform_module_pauses')->updateOrInsert(['module' => $module], ['reason' => $reason, 'paused_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('platform_module_pauses')->where('module', $module)->delete();
            }

            return true;
        });
        $this->forget();

        return $changed;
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

    public function forget(): void
    {
        Cache::forget(self::CACHE);
    }
}
