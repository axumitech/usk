<?php

namespace App\Modules\Platform\Application;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Support\PlatformModules;
use Illuminate\Support\Str;

/** Lectures partagées par les pages de la console : activité récente et état des modules. */
final class PlatformActivity
{
    /** Actions effectuées depuis la console plateforme, mises en évidence dans l'activité récente. */
    public const PLATFORM_ACTIONS = ['academic_structure_university_saved', 'institutional_admin_granted', 'institutional_admin_revoked', 'platform_permission_cache_refreshed', 'platform_module_paused', 'platform_module_resumed'];

    /** @return list<array<string, mixed>> */
    public function recent(int $limit = 40): array
    {
        return AcademicAudit::with('actor:id,first_name,last_name')->latest('id')->limit($limit)->get(['id', 'actor_id', 'action', 'reason', 'entity_type', 'created_at'])
            ->map(fn ($row) => [
                'id' => $row->id, 'action' => $row->action, 'actor' => $row->actor?->full_name ?? 'Système',
                'reason' => $row->reason ? Str::limit($row->reason, 140) : null, 'at' => $row->created_at?->toIso8601String(),
                'platform' => in_array($row->action, self::PLATFORM_ACTIONS, true),
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function modules(): array
    {
        $paused = PlatformModules::paused();
        $names = User::whereIn('id', collect($paused)->pluck('paused_by')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return collect(PlatformModules::MODULES)->map(fn ($module, $key) => [
            'key' => $key, 'name' => $module[0], 'description' => $module[1],
            'paused' => isset($paused[$key]), 'reason' => $paused[$key]['reason'] ?? null, 'since' => $paused[$key]['updated_at'] ?? null,
            'by' => isset($paused[$key]['paused_by']) ? $names->get($paused[$key]['paused_by'])?->full_name : null,
        ])->values()->all();
    }
}
