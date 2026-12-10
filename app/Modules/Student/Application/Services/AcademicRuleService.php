<?php

namespace App\Modules\Student\Application\Services;

use App\Models\Level;
use App\Models\Student\AccessRule;
use App\Models\User;
use App\Modules\Teaching\Application\Services\TeachingScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AcademicRuleService
{
    public function save(User $actor, array $data): AccessRule
    {
        abort_unless($actor->can('manage academic access'), 403);
        // A faculty-scoped officer only governs the levels of its faculties; university-wide rules stay institutional (SEC-V01).
        abort_unless(self::governs($actor, isset($data['level_id']) ? (int) $data['level_id'] : null), 403);
        if ($data['mode'] === 'minimum' && (! isset($data['minimum']) || Money::cents($data['minimum']) <= 0)) {
            throw ValidationException::withMessages(['minimum' => 'Un acompte positif est obligatoire pour ce mode.']);
        }
        if (in_array($data['feature'], config('student.regulated'), true) && $data['mode'] !== 'open' && (! (bool) ($data['regulation_confirmed'] ?? false) || mb_strlen(trim($data['regulation_reference'] ?? '')) < 10)) {
            throw ValidationException::withMessages(['regulation_reference' => 'Cette restriction exige une référence au règlement applicable et une validation explicite de l’administration.']);
        }

        return DB::transaction(function () use ($actor, $data) {
            AccessRule::where('feature', $data['feature'])->where('academic_year_id', $data['academic_year_id'] ?? null)->where('level_id', $data['level_id'] ?? null)->where('is_active', true)->lockForUpdate()->get()->each->update(['is_active' => false]);
            $rule = AccessRule::create(['feature' => $data['feature'], 'academic_year_id' => $data['academic_year_id'] ?? null, 'level_id' => $data['level_id'] ?? null, 'fee_kind' => $data['fee_kind'] ?? 'tuition', 'mode' => $data['mode'], 'minimum_cents' => isset($data['minimum']) ? Money::cents($data['minimum']) : null, 'allow_plan' => (bool) ($data['allow_plan'] ?? false), 'allow_exemption' => (bool) ($data['allow_exemption'] ?? false), 'regulation_reference' => $data['regulation_reference'] ?? null]);
            Audit::record($actor->id, 'academic_access_rule_created', $rule, $data['reason'], ['rule' => $rule->toArray(), 'regulation_confirmed' => (bool) ($data['regulation_confirmed'] ?? false)]);

            return $rule;
        });
    }

    public function deactivate(User $actor, int $ruleId, string $reason): void
    {
        abort_unless($actor->can('manage academic access'), 403);
        DB::transaction(function () use ($actor, $ruleId, $reason) {
            $entity = AccessRule::lockForUpdate()->findOrFail($ruleId);
            abort_unless(self::governs($actor, $entity->level_id === null ? null : (int) $entity->level_id), 403);
            $entity->update(['is_active' => false]);
            Audit::record($actor->id, 'academic_access_rule_disabled', $entity, $reason);
        });
    }

    /** Rules a member of staff may consult: those of its faculties' levels and the university-wide ones that also apply there. */
    public static function visibleTo(User $actor): Builder
    {
        $query = AccessRule::query();
        if ($actor->academicFaculties()->exists()) {
            $query->where(fn ($rules) => $rules->whereNull('level_id')
                ->orWhereIn('level_id', Level::whereIn('faculty_id', $actor->academicFaculties()->select('faculties.id'))->select('id')));
        }

        return $query;
    }

    public static function governs(User $actor, ?int $levelId): bool
    {
        if (! $actor->academicFaculties()->exists()) {
            return true;
        }
        if ($levelId === null) {
            return false;
        }
        $faculty = Level::whereKey($levelId)->value('faculty_id');

        return $faculty !== null && TeachingScope::allows($actor, (int) $faculty);
    }
}
