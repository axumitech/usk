<?php

namespace App\Modules\AcademicStructure\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicStructure\AcademicProgram;
use App\Models\AcademicStructure\University;
use App\Models\Level;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Modules\Student\Application\Services\Audit;
use App\Modules\Teaching\Application\Services\TeachingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DepartmentOrientationController extends Controller
{
    public function update(Request $request, int $level): RedirectResponse
    {
        Gate::authorize('manage', AcademicProgram::class);

        $destination = DB::transaction(function () use ($request, $level) {
            $institution = University::where('context_key', 'current')->firstOrFail();
            $target = Level::whereHas('faculty', fn ($q) => $q->where('university_id', $institution->id))->lockForUpdate()->findOrFail($level);
            abort_unless(TeachingScope::allows($request->user(), (int) $target->faculty_id), 403);
            $destination = route('dashboard.admin.faculties.index', ['faculty' => $target->faculty_id]);

            try {
                $this->syncOptions($request, $target);
            } catch (ValidationException $exception) {
                throw $exception->redirectTo($destination);
            }

            return $destination;
        });

        return redirect($destination)->with('success', 'Choix de département enregistrés.');
    }

    private function syncOptions(Request $request, Level $target): void
    {
        $data = $request->validate([
            'student_department_choice_enabled' => 'sometimes|boolean',
            'follow_rule' => 'sometimes|boolean',
            'department_ids' => 'present|array',
            'department_ids.*' => 'integer|distinct',
        ]);
        // Returning to the general rule keeps the departments and only removes the decision taken on this level.
        $follow = (bool) ($data['follow_rule'] ?? false);
        $enabled = ! $follow && isset($data['student_department_choice_enabled']) ? (bool) $data['student_department_choice_enabled'] : null;
        $changes = $enabled === false ? [] : $this->syncDepartmentLinks($target, array_map('intval', $data['department_ids']));
        $overridden = ! $follow && ($enabled !== null || $target->student_department_choice_overridden);
        if ($overridden !== $target->student_department_choice_overridden) {
            $changes['student_department_choice_overridden'] = $overridden;
        }
        if ($enabled !== null && $enabled !== $target->student_department_choice_enabled) {
            $changes['student_department_choice_enabled'] = $enabled;
        }
        $target->forceFill(['student_department_choice_overridden' => $overridden] + ($enabled === null ? [] : ['student_department_choice_enabled' => $enabled]))->save();

        if (($changes['attached'] ?? []) || ($changes['detached'] ?? []) || array_key_exists('student_department_choice_enabled', $changes)
            || array_key_exists('student_department_choice_overridden', $changes)) {
            Audit::record($request->user()->id, 'department_options_updated', $target, data: $changes);
        }
    }

    private function syncDepartmentLinks(Level $target, array $ids): array
    {
        $previous = $target->departmentOptions()->pluck('academic_departments.id')->all();
        $added = array_diff($ids, $previous);
        $removed = array_diff($previous, $ids);
        if ($target->faculty->departments()->where('is_active', true)->whereIn('id', $added)->count() !== count($added)) {
            throw ValidationException::withMessages(['department_ids' => 'Choisissez uniquement des départements actifs de cette faculté.']);
        }
        if (AcademicEnrollment::where('level_id', $target->id)->whereIn('academic_department_id', $removed)->exists()
            || AcademicOffering::where('level_id', $target->id)->whereIn('academic_department_id', $removed)->exists()) {
            throw ValidationException::withMessages(['department_ids' => 'Un département utilisé par des inscriptions ou des enseignements doit rester associé à ce niveau.']);
        }

        return $target->departmentOptions()->sync($ids);
    }
}
