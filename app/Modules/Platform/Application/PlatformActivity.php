<?php

namespace App\Modules\Platform\Application;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use Illuminate\Support\Str;

/** Lectures partagées par les pages de la console : activité récente et état des modules. */
final class PlatformActivity
{
    public function __construct(private readonly FeatureManager $features) {}

    /** Actions effectuées depuis la console plateforme, mises en évidence dans l'activité récente. */
    public const PLATFORM_ACTIONS = ['academic_structure_university_saved', 'institutional_admin_granted', 'institutional_admin_revoked', 'platform_permission_cache_refreshed', 'platform_module_paused', 'platform_module_resumed', 'platform_module_disabled', 'platform_institution_status_changed', 'platform_security_exported', 'platform_security_exported_full', 'platform_incident_updated', 'platform_account_suspended', 'platform_account_reactivated', 'platform_sessions_revoked', 'platform_backup_requested', 'platform_backup_check_requested', 'platform_restore_test_recorded', 'platform_branding_draft_saved', 'platform_branding_published', 'platform_branding_rolled_back', 'platform_settings_updated', 'platform_support_access_requested', 'platform_support_access_ended', 'support_access_approved', 'support_access_refused', 'support_access_revoked', 'platform_demo_account_retired', 'platform_admin_designated'];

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

    /** Modules du catalogue avec leur état : les socles d'abord, puis les modules activables. @return list<array<string, mixed>> */
    public function modules(): array
    {
        $states = $this->features->states();
        $names = User::whereIn('id', collect($states)->pluck('changed_by')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return collect(ModuleCatalog::MODULES)->map(function (array $module, string $key) use ($states, $names) {
            $state = $module['essential'] ? null : ($states[$key] ?? null);
            $current = $state['state'] ?? FeatureManager::ENABLED;
            $closed = $current !== FeatureManager::ENABLED;

            return [
                'key' => $key, 'name' => $module['name'], 'description' => $module['description'], 'essential' => $module['essential'],
                'depends' => $module['depends'], 'state' => $current, 'revision' => $state['revision'] ?? 0,
                'paused' => $current === FeatureManager::MAINTENANCE, 'reason' => $closed ? $state['reason'] : null,
                'since' => $closed ? $state['updated_at'] : null,
                'by' => $closed && $state['changed_by'] !== null ? $names->get($state['changed_by'])?->full_name : null,
            ];
        })->sortBy(fn (array $module) => $module['essential'] ? 0 : 1)->values()->all();
    }
}
