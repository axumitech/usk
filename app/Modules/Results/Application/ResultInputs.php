<?php

namespace App\Modules\Results\Application;

use App\Models\Student\AcademicAssessment;
use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOfficialResult;
use App\Models\Student\AcademicResultRule;
use App\Models\Student\AssessmentHandoff;
use App\Models\Student\CourseRegistration;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ResultInputs
{
    public function __construct(private ResultCalculator $calculator) {}

    public function roster(AcademicResultRule $rule): Builder
    {
        return AcademicEnrollment::where('curriculum_version_id', $rule->curriculum_version_id)
            ->where('level_id', $rule->level_id)->where('academic_year_id', $rule->version->academic_year_id)
            ->whereIn('enrollment_status', ['confirmed', 'completed'])->whereHas('application', fn ($application) => $application->where('status', 'validated'));
    }

    public function units(AcademicResultRule $rule, ?string $period = null): array
    {
        return $rule->version->units()->where('level_id', $rule->level_id)
            ->when($period !== null, fn ($units) => $units->where('period_code', $period))->with('items')->get()->map(fn ($unit) => [
                'id' => $unit->id, 'name' => $unit->name, 'code' => $unit->code,
                'period_code' => $unit->period_code, 'period_name' => $unit->period_name,
                'credits' => $this->scaled($unit->expected_credits, 100), 'credit_rule' => $unit->credit_rule,
                'is_composite' => $unit->isComposite($unit->items->count()),
                'items' => $unit->items->map(fn ($item) => [
                    'id' => $item->id, 'name' => $item->name, 'code' => $item->code,
                    'credits' => $this->scaled($item->credits, 100), 'coefficient' => $this->scaled($item->coefficient, 1000),
                    'is_optional' => $item->is_optional,
                ])->all(),
            ])->all();
    }

    public function calculate(AcademicResultRule $rule, array $units, Collection $entries, array $equivalences, ?string $period = null): array
    {
        $configuration = $rule->configuration;
        $ids = $entries->modelKeys();
        $itemIds = collect($units)->flatMap(fn ($unit) => $unit['items'])->pluck('id')->all();
        $registrations = CourseRegistration::whereIn('academic_enrollment_id', $ids)->whereNull('withdrawn_at')
            ->whereHas('offering', fn ($offer) => $offer->where('academic_year_id', $rule->version->academic_year_id)
                ->when($period !== null, fn ($query) => $query->whereIn('curriculum_item_id', $itemIds))
                ->whereHas('curriculumItem', fn ($item) => $item->where('curriculum_version_id', $rule->curriculum_version_id)))
            ->with('offering:id,curriculum_item_id')->get()->groupBy('academic_enrollment_id');
        $assessmentIds = collect($configuration['items'])->only($itemIds)->flatMap(fn ($weights) => array_keys($weights))->all();
        // With one offering per group, a student is only assessed by the offering of their own group.
        $offerings = AcademicAssessment::whereIn('academic_assessments.id', $assessmentIds)
            ->join('academic_resources', 'academic_resources.id', '=', 'academic_assessments.academic_resource_id')
            ->pluck('academic_resources.academic_offering_id', 'academic_assessments.id')->map(fn ($id) => (int) $id)->all();
        $handoffs = AssessmentHandoff::whereHas('record', fn ($record) => $record->whereIn('academic_enrollment_id', $ids)
            ->whereIn('academic_assessment_id', $assessmentIds)->where('correction_state', 'validated')
            ->whereColumn('academic_assessment_records.revision', 'academic_assessment_handoffs.revision'))
            ->with('record:id,academic_enrollment_id,academic_assessment_id')->orderBy('id')->get()->groupBy('record.academic_enrollment_id');
        $baseRule = $configuration['base_rule_id'] ?? null;
        $ordinaryRun = $baseRule ? AcademicDeliberation::where('academic_result_rule_id', $baseRule)->whereNull('context->period_code')
            ->where('state', 'published')->latest('edition')->first() : null;
        if ($baseRule) {
            ResultRules::check($ordinaryRun !== null, 'rule', 'Publiez la session ordinaire avant le rattrapage.');
        }
        $ordinary = $ordinaryRun ? $ordinaryRun->results()->whereIn('academic_enrollment_id', $ids)->get()->keyBy('academic_enrollment_id') : collect();

        $results = [];
        foreach ($entries as $entry) {
            $ownRegistrations = $registrations->get($entry->id, collect());
            $registrationIds = $ownRegistrations->keyBy('id');
            $registered = $ownRegistrations->keyBy('offering.curriculum_item_id')->all();
            $grades = [];
            foreach ($handoffs->get($entry->id, collect()) as $handoff) {
                $source = $handoff->payload;
                $registration = $registrationIds->get($source['academic_course_registration_id'] ?? null);
                if (($source['schema_version'] ?? null) !== 1 || ! $registration
                    || $registration->academic_offering_id !== $source['academic_offering_id']
                    || $registration->offering->curriculum_item_id !== $source['curriculum_item_id']
                    || $source['academic_assessment_id'] !== $handoff->record->academic_assessment_id
                    || $source['academic_enrollment_id'] !== $entry->id || $source['student_profile_id'] !== $entry->student_profile_id
                    || $source['curriculum_version_id'] !== $rule->curriculum_version_id || $source['session_code'] !== $rule->session_code) {
                    continue;
                }
                $grades[$source['curriculum_item_id']][$source['academic_assessment_id']] = [
                    'handoff_id' => $handoff->id, 'result_key' => $source['result_key'], 'revision' => $handoff->revision,
                    'registration_id' => $registration->id, 'points' => $source['points_hundredths'],
                    'maximum' => $source['maximum_points_hundredths'], 'participation' => $source['participation'],
                ];
            }
            $prior = $ordinary->get($entry->id);
            $baseItems = $prior ? collect($prior->snapshot['units'])->flatMap(function ($unit) {
                $itemIds = array_column($unit['items'], 'id');

                return collect($unit['items'])->map(fn ($item) => $item + [
                    'unit_acquired' => in_array($unit['status'], ['passed', 'compensated', 'recognized'], true),
                    'unit_status' => $unit['status'],
                    'unit_item_ids' => $itemIds,
                ]);
            })->keyBy('id')->all() : [];
            $own = $ownRegistrations->pluck('academic_offering_id')->map(fn ($id) => (int) $id)->all();
            $rules = ['items' => collect($configuration['items'])->map(fn ($weights, $item) => isset($registered[$item])
                ? array_filter($weights, fn ($assessment) => in_array($offerings[$assessment] ?? null, $own, true), ARRAY_FILTER_USE_KEY)
                : $weights)->all()] + $configuration;
            $result = $this->calculator->calculate($rules, $units, $grades, $registered, $equivalences[$entry->id] ?? [], $baseItems);
            if ($period !== null) {
                $result['annual'] = null;
            }
            if ($baseRule && ! $prior) {
                $result['anomalies'][] = 'Dossier ordinaire officiel absent.';
            }
            $results[$entry->id] = $result + [
                'student' => $entry->profile->user->full_name, 'matricule' => $entry->matricule ?? $entry->profile->matricule,
                'ordinary_reference' => $prior?->reference, 'ordinary_edition' => $ordinaryRun?->edition,
                'equivalences' => $equivalences[$entry->id] ?? [],
                'registrations' => $ownRegistrations->sortBy('id')->mapWithKeys(fn ($registration) => [$registration->id => $registration->offering->curriculum_item_id])->all(),
            ];
        }

        return $results;
    }

    public function latest(AcademicEnrollment $entry): ?AcademicOfficialResult
    {
        return AcademicOfficialResult::published()->where('academic_enrollment_id', $entry->id)
            ->join('academic_deliberations', 'academic_deliberations.id', '=', 'academic_official_results.academic_deliberation_id')
            ->whereNull('academic_deliberations.context->period_code')
            ->orderByDesc('academic_deliberations.published_at')->orderByDesc('academic_deliberations.id')
            ->select('academic_official_results.*')->with('run.rule')->first();
    }

    private function scaled(?string $value, int $factor): ?int
    {
        return $value === null ? null : BigDecimal::of($value)->multipliedBy($factor)->toInt();
    }
}
