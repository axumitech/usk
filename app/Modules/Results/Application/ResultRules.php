<?php

namespace App\Modules\Results\Application;

use App\Models\AcademicStructure\CurriculumVersion;
use App\Models\Student\AcademicAssessment;
use App\Models\Student\AcademicOffering;
use App\Models\Student\AcademicResultRule;
use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use App\Modules\Teaching\Application\Services\CourseAudience;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ResultRules
{
    public function __construct(private ResultsAccess $access) {}

    public function create(CurriculumVersion $version, User $actor, array $input): AcademicResultRule
    {
        $this->access->staff($actor, $this->access->faculty($version), ResultsAccess::MANAGE);
        self::check($version->published_at !== null && $version->academic_year_id !== null, 'version', 'Sélectionnez une maquette déjà publiée.');
        $data = $this->configuration($version, (int) $input['level_id'], $input['session_code'], $input['configuration']);
        $rule = AcademicResultRule::create([
            'curriculum_version_id' => $version->id, 'level_id' => $input['level_id'], 'session_code' => $input['session_code'],
            'code' => $input['code'], 'effective_on' => $input['effective_on'], 'reference' => $input['reference'],
            'configuration' => $data, 'author_id' => $actor->id,
        ]);
        Audit::record($actor->id, 'official_result_rule_created', $rule, $rule->reference);

        return $rule;
    }

    public function approve(AcademicResultRule $rule, User $actor, string $reason): void
    {
        $this->access->staff($actor, $this->access->faculty($rule->version), ResultsAccess::PUBLISH);
        DB::transaction(function () use ($rule, $actor, $reason) {
            $rule = AcademicResultRule::lockForUpdate()->findOrFail($rule->id);
            if ($rule->approved_at) {
                return;
            }
            self::check($rule->author_id !== $actor->id, 'rule', 'La validation du règlement exige une autre personne habilitée.');
            $this->configuration($rule->version, $rule->level_id, $rule->session_code, $rule->configuration);
            $rule->update(['approved_by' => $actor->id, 'approved_at' => now()]);
            Audit::record($actor->id, 'official_result_rule_approved', $rule, $reason);
        });
    }

    private function configuration(CurriculumVersion $version, int $level, string $session, array $input): array
    {
        $data = Validator::make($input, [
            'period_code' => 'nullable|string|max:60',
            'scale' => 'required|integer|between:1,1000000', 'precision' => 'required|integer|between:0,2',
            'rounding' => 'required|in:half_up,half_even,down', 'weighting' => 'required|in:uniform,credits,coefficients',
            'ec_pass' => 'required|integer|min:0|lte:scale', 'ue_pass' => 'required|integer|min:0|lte:scale',
            'eliminatory_below' => 'nullable|integer|min:0|lte:ec_pass',
            'compensation' => 'required|in:none,unit,period', 'compensation_floor' => 'nullable|required_unless:compensation,none|integer|min:0|lte:ec_pass',
            'period_pass' => 'nullable|required_if:compensation,period|integer|min:0|lte:scale',
            'appeal_days' => 'required|integer|between:0,365', 'quorum' => 'required|integer|between:2,25',
            'allow_equivalence' => 'required|boolean', 'credit_label' => 'required|string|max:25',
            'base_rule_id' => 'nullable|integer|min:1', 'resit_policy' => 'required_with:base_rule_id|nullable|in:replace,best,keep',
            'resit_eligibility' => 'required_with:base_rule_id|nullable|in:failed_ec,failed_unit,all_registered',
            'missing_resit' => 'required_with:base_rule_id|nullable|in:retain,incomplete',
            'decisions' => 'required|array|min:1|max:25', 'decisions.*' => 'required|array:label,permits_incomplete,permits_eliminatory,progression,minimum_credits,retake,completion_credits,completion_evidence,completion_alignment',
            'decisions.*.label' => 'required|string|max:100', 'decisions.*.permits_incomplete' => 'required|boolean',
            'decisions.*.permits_eliminatory' => 'required|boolean', 'decisions.*.progression' => 'required|in:none,same,next,conditional',
            'decisions.*.retake' => 'nullable|in:unacquired_units,whole_year',
            'decisions.*.completion_credits' => 'nullable|integer|min:1|max:10000000',
            'decisions.*.completion_alignment' => 'nullable|in:exact_version,identical_units',
            'decisions.*.completion_evidence' => 'nullable|string|min:5|max:500',
            'decisions.*.minimum_credits' => 'nullable|integer|min:0|max:10000000',
            'items' => 'required|array|max:500', 'items.*' => 'present|array|max:30', 'items.*.*' => 'required|integer|between:1,10000',
        ])->validate();
        foreach (['scale', 'precision', 'ec_pass', 'ue_pass', 'eliminatory_below', 'compensation_floor', 'period_pass', 'appeal_days', 'quorum', 'base_rule_id'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }
        $period = $data['period_code'] ?? null;
        if ($period !== null) {
            self::check(empty($data['base_rule_id']), 'configuration', 'Un règlement semestriel ne peut pas servir au rattrapage annuel.');
        }
        foreach ($data['decisions'] as $key => $decision) {
            if ($period !== null) {
                self::check($decision['progression'] === 'none' && ! $decision['permits_incomplete'] && empty($decision['completion_credits']),
                    'configuration', 'Une décision semestrielle exige un dossier complet et ne décide pas de la progression annuelle.');
            }
            self::check(preg_match('/^[a-z][a-z0-9_-]{0,58}$/D', (string) $key) === 1, 'configuration', 'Utilisez des codes de décision stables.');
            self::check($decision['progression'] === 'none' || (! $decision['permits_incomplete'] && ! $decision['permits_eliminatory']),
                'configuration', 'Une décision de progression exige un dossier complet sans élimination.');
            self::check($decision['progression'] !== 'conditional' || ($decision['retake'] ?? null) === 'unacquired_units',
                'configuration', 'Un passage conditionnel doit définir la reprise des UE non acquises.');
            self::check(empty($decision['retake']) || in_array($decision['progression'], ['same', 'conditional'], true),
                'configuration', 'Le plan de reprise exige un redoublement ou un passage conditionnel.');
            self::check(empty($decision['completion_credits']) || ($decision['progression'] === 'none'
                && ! $decision['permits_incomplete'] && ! $decision['permits_eliminatory']),
                'configuration', 'La fin de cursus exige une décision finale complète et distincte d’un passage.');
            self::check((empty($decision['completion_evidence']) && empty($decision['completion_alignment'])) || ! empty($decision['completion_credits']),
                'configuration', 'Les exigences complémentaires doivent relever d’une règle de fin de cursus.');
        }
        $base = isset($data['base_rule_id']) ? AcademicResultRule::find($data['base_rule_id']) : null;
        if (isset($data['base_rule_id'])) {
            self::check($base && $base->approved_at && $base->curriculum_version_id === $version->id && $base->level_id === $level
                && $base->session_code !== $session && ! isset($base->configuration['base_rule_id']) && ! isset($base->configuration['period_code'])
                && $base->configuration['scale'] === $data['scale'], 'configuration', 'Le rattrapage exige un règlement ordinaire approuvé de même contexte et échelle.');
        } else {
            self::check(empty($data['resit_policy']) && empty($data['missing_resit']) && empty($data['resit_eligibility']), 'configuration', 'Associez une session ordinaire pour appliquer une règle de rattrapage.');
        }
        $items = $version->units()->where('level_id', $level)
            ->when($period !== null, fn ($units) => $units->where('period_code', $period))
            ->with('items')->get()->flatMap->items->keyBy('id');
        self::check($items->isNotEmpty() && count($data['items']) === $items->count(), 'configuration', 'Déclarez les sources de chaque EC du périmètre choisi.');
        self::check($data['weighting'] === 'uniform' || in_array($version->weighting_mode, [$data['weighting'], 'both'], true),
            'configuration', 'La pondération doit être compatible avec la maquette.');
        $seen = [];
        foreach ($data['items'] as $item => $weights) {
            self::check($items->has($item) && ($weights !== [] || $base !== null),
                'configuration', 'Déclarez au moins une évaluation pour chaque EC ordinaire.');
            foreach ($weights as $assessment => $weight) {
                self::check(ctype_digit((string) $assessment) && ! isset($seen[$assessment]), 'configuration', 'Une évaluation ne peut être comptée qu’une fois.');
                $seen[$assessment] = (int) $item;
            }
        }
        $sources = AcademicAssessment::whereIn('id', array_keys($seen))->with(['resource.offering.group.intake', 'resource.offering.department'])->get()->keyBy('id');
        foreach ($seen as $id => $item) {
            $assessment = $sources->get($id);
            $offer = $assessment?->resource?->offering;
            self::check($offer && $offer->curriculum_item_id === $item && $offer->academic_year_id === $version->academic_year_id
                && $assessment->session_code === $session && $assessment->maximum_points !== null && $assessment->state !== 'cancelled',
                'configuration', 'Chaque source doit être une évaluation chiffrée de l’EC, de l’année et de la session déclarés.');
        }
        foreach ($data['items'] as $item => $weights) {
            foreach ($this->totals($weights, $sources) as $audience => $total) {
                self::check($total === 10000, 'configuration', 'EC « '.$items[$item]->name.' »'.($audience === '' ? '' : ' ('.$audience.')')
                    .' : les poids totalisent '.rtrim(rtrim(number_format($total / 100, 2, ',', ' '), '0'), ',').' % au lieu de 100 %.');
            }
        }

        return $data;
    }

    /** Weight received by each audience: assessments common to the course plus those of its own group or department. */
    private function totals(array $weights, Collection $sources): array
    {
        if ($weights === []) {
            return [];
        }
        $common = 0;
        $audiences = [];
        foreach ($weights as $assessment => $weight) {
            $offer = $sources[$assessment]->resource->offering;
            $label = self::audience($offer);
            if ($label === null) {
                $common += $weight;

                continue;
            }
            $audiences[$label] = ($audiences[$label] ?? 0) + $weight;
        }

        return $audiences === [] ? ['' => $common] : array_map(fn ($weight) => $weight + $common, $audiences);
    }

    /** Group or department an offering is reserved for; null when it is common to the level. */
    public static function audience(AcademicOffering $offer): ?string
    {
        if ($offer->class_id === null && $offer->academic_department_id === null) {
            return null;
        }

        return implode(' · ', array_filter([CourseAudience::groupLabel($offer->group), $offer->department?->name])) ?: 'Public réservé';
    }

    public static function permitsDecision(array $decision, array $snapshot): bool
    {
        return ($decision['permits_incomplete'] || $snapshot['anomalies'] === [])
            && ($decision['permits_eliminatory'] || ! $snapshot['eliminatory'])
            && ($decision['minimum_credits'] ?? 0) <= $snapshot['credits']['earned'];
    }

    public static function check(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
