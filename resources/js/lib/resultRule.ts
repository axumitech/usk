// Conversion between the business values typed by the administration (points, percentages, credits)
// and the stored regulation (hundredths). No calculation of results happens here.

export type RuleItem = { id: number; title: string; level_id: number; period_code?: string | null; unit?: string };
export type RuleSource = { id: number; title: string; ec: number; session: string; audience: string | null };
export type RuleDecision = {
    code: string;
    label: string;
    permits_incomplete: boolean;
    permits_eliminatory: boolean;
    progression: string;
    minimum_credits: string;
    retake: string;
    completion_credits: string;
    completion_evidence: string;
    completion_alignment: string;
};
export type RuleDraft = {
    scale: string;
    precision: string;
    rounding: string;
    weighting: string;
    ec_pass: string;
    ue_pass: string;
    eliminatory_below: string;
    compensation: string;
    compensation_floor: string;
    period_pass: string;
    credit_label: string;
    allow_equivalence: boolean;
    quorum: string;
    appeal_days: string;
    base_rule_id: string;
    resit_policy: string;
    resit_eligibility: string;
    missing_resit: string;
    decisions: RuleDecision[];
    weights: Record<string, string>;
};

export const roundings: Record<string, string> = {
    half_up: 'Au plus proche, la moitié vers le haut',
    half_even: 'Au plus proche, la moitié vers le chiffre pair',
    down: 'Troncature',
};
export const weightings: Record<string, string> = { uniform: 'Même poids pour chaque EC', credits: 'Crédits', coefficients: 'Coefficients' };
export const compensations: Record<string, string> = { none: 'Aucune', unit: 'Dans une UE', period: 'Dans une période' };
export const progressions: Record<string, string> = {
    none: 'Aucun effet sur le passage',
    same: 'Redoublement',
    next: 'Passage au niveau suivant',
    conditional: 'Passage conditionnel',
};
export const retakes: Record<string, string> = { unacquired_units: 'Les UE non acquises', whole_year: 'Toute l’année' };
export const resitPolicies: Record<string, string> = {
    replace: 'La note de rattrapage remplace',
    best: 'La meilleure note est retenue',
    keep: 'La note ordinaire est conservée',
};
export const resitEligibilities: Record<string, string> = {
    failed_ec: 'EC non validés',
    failed_unit: 'EC des UE non acquises',
    all_registered: 'Tous les inscrits',
};
export const missingResits: Record<string, string> = { retain: 'Conserver la note ordinaire', incomplete: 'Dossier incomplet' };
export const alignments: Record<string, string> = { exact_version: 'Même maquette', identical_units: 'UE identiques' };

export function emptyDecision(): RuleDecision {
    return {
        code: '',
        label: '',
        permits_incomplete: false,
        permits_eliminatory: false,
        progression: 'none',
        minimum_credits: '',
        retake: '',
        completion_credits: '',
        completion_evidence: '',
        completion_alignment: '',
    };
}

export function emptyDraft(): RuleDraft {
    return {
        scale: '20',
        precision: '2',
        rounding: 'half_up',
        weighting: 'credits',
        ec_pass: '',
        ue_pass: '',
        eliminatory_below: '',
        compensation: 'none',
        compensation_floor: '',
        period_pass: '',
        credit_label: 'crédits',
        allow_equivalence: false,
        quorum: '',
        appeal_days: '',
        base_rule_id: '',
        resit_policy: '',
        resit_eligibility: '',
        missing_resit: '',
        decisions: [emptyDecision()],
        weights: {},
    };
}

/** "10,5" → 1050; an empty or invalid value gives null. */
export function hundredths(value: string): number | null {
    const text = value.trim().replace(',', '.');
    if (!/^\d{1,7}(\.\d{1,2})?$/.test(text)) return null;
    const [units, cents = ''] = text.split('.');

    return Number(units) * 100 + Number(cents.padEnd(2, '0'));
}

export function fromHundredths(value: unknown): string {
    return typeof value === 'number' ? String(value / 100).replace('.', ',') : '';
}

export function decisionCode(label: string, taken: string[]): string {
    const base =
        label
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^[^a-z]+|-+$/g, '')
            .slice(0, 50) || 'decision';
    let code = base;
    for (let index = 2; taken.includes(code); index++) code = `${base}-${index}`;

    return code;
}

/** Percentage received by each audience of a course: common assessments plus those of its own group. */
export function weightTotals(sources: RuleSource[], weights: Record<string, string>): { audience: string | null; total: number }[] {
    let common = 0;
    const audiences = new Map<string, number>();
    for (const source of sources) {
        const weight = hundredths(weights[source.id] ?? '') ?? 0;
        if (weight === 0) continue;
        if (source.audience === null) common += weight;
        else audiences.set(source.audience, (audiences.get(source.audience) ?? 0) + weight);
    }

    return audiences.size ? [...audiences].map(([audience, total]) => ({ audience, total: total + common })) : [{ audience: null, total: common }];
}

export function toConfiguration(draft: RuleDraft, items: RuleItem[], sources: RuleSource[], period: string | null): Record<string, unknown> {
    const resit = draft.base_rule_id !== '';
    const taken: string[] = [];
    const decisions: Record<string, unknown> = {};
    for (const decision of draft.decisions) {
        const code = decision.code || decisionCode(decision.label, taken);
        taken.push(code);
        decisions[code] = {
            label: decision.label,
            permits_incomplete: decision.permits_incomplete,
            permits_eliminatory: decision.permits_eliminatory,
            progression: decision.progression,
            ...(decision.minimum_credits ? { minimum_credits: hundredths(decision.minimum_credits) } : {}),
            ...(decision.retake && ['same', 'conditional'].includes(decision.progression) ? { retake: decision.retake } : {}),
            ...(decision.completion_credits && decision.progression === 'none'
                ? {
                      completion_credits: hundredths(decision.completion_credits),
                      ...(decision.completion_evidence ? { completion_evidence: decision.completion_evidence } : {}),
                      ...(decision.completion_alignment ? { completion_alignment: decision.completion_alignment } : {}),
                  }
                : {}),
        };
    }

    return {
        period_code: period,
        scale: hundredths(draft.scale),
        precision: Number(draft.precision),
        rounding: draft.rounding,
        weighting: draft.weighting,
        ec_pass: hundredths(draft.ec_pass),
        ue_pass: hundredths(draft.ue_pass),
        ...(draft.eliminatory_below ? { eliminatory_below: hundredths(draft.eliminatory_below) } : {}),
        compensation: draft.compensation,
        ...(draft.compensation !== 'none' ? { compensation_floor: hundredths(draft.compensation_floor) } : {}),
        ...(draft.compensation === 'period' ? { period_pass: hundredths(draft.period_pass) } : {}),
        credit_label: draft.credit_label,
        allow_equivalence: draft.allow_equivalence,
        quorum: Number(draft.quorum),
        appeal_days: Number(draft.appeal_days),
        ...(resit
            ? {
                  base_rule_id: Number(draft.base_rule_id),
                  resit_policy: draft.resit_policy,
                  resit_eligibility: draft.resit_eligibility,
                  missing_resit: draft.missing_resit,
              }
            : {}),
        decisions,
        items: Object.fromEntries(
            items.map((item) => [
                item.id,
                Object.fromEntries(
                    sources
                        .filter((source) => source.ec === item.id && (hundredths(draft.weights[source.id] ?? '') ?? 0) > 0)
                        .map((source) => [source.id, hundredths(draft.weights[source.id])]),
                ),
            ]),
        ),
    };
}

export function fromConfiguration(configuration: Record<string, unknown>): RuleDraft {
    const text = (key: string) => (configuration[key] === null || configuration[key] === undefined ? '' : String(configuration[key]));
    const draft = emptyDraft();
    for (const key of ['scale', 'ec_pass', 'ue_pass', 'eliminatory_below', 'compensation_floor', 'period_pass'] as const) {
        draft[key] = fromHundredths(configuration[key]);
    }
    for (const key of [
        'precision',
        'rounding',
        'weighting',
        'compensation',
        'credit_label',
        'quorum',
        'appeal_days',
        'base_rule_id',
        'resit_policy',
        'resit_eligibility',
        'missing_resit',
    ] as const) {
        draft[key] = text(key);
    }
    draft.allow_equivalence = configuration.allow_equivalence === true;
    draft.decisions = Object.entries((configuration.decisions ?? {}) as Record<string, Record<string, unknown>>).map(([code, decision]) => ({
        ...emptyDecision(),
        code,
        label: String(decision.label ?? ''),
        permits_incomplete: decision.permits_incomplete === true,
        permits_eliminatory: decision.permits_eliminatory === true,
        progression: String(decision.progression ?? 'none'),
        minimum_credits: fromHundredths(decision.minimum_credits),
        retake: String(decision.retake ?? ''),
        completion_credits: fromHundredths(decision.completion_credits),
        completion_evidence: String(decision.completion_evidence ?? ''),
        completion_alignment: String(decision.completion_alignment ?? ''),
    }));
    for (const weights of Object.values((configuration.items ?? {}) as Record<string, Record<string, number>>)) {
        for (const [id, weight] of Object.entries(weights)) draft.weights[id] = fromHundredths(weight);
    }

    return draft;
}

/**
 * Modèles LMD prêts à l'emploi (crédits d'une année : 60).
 * - Année intermédiaire (L1, L2…) : 60 crédits = admis ; au moins 45 = admis avec dette (les UE non acquises sont reprises) ; sinon ajourné.
 * - Dernière année de Licence : tout validé (60 crédits) pour passer en M1 ; sinon ajourné.
 * Les seuils restent modifiables avant enregistrement.
 */
export function lmdDecisions(kind: 'intermediate' | 'final'): RuleDecision[] {
    const decision = (code: string, label: string, progression: string, minimum: string, retake = ''): RuleDecision => ({
        ...emptyDecision(),
        code,
        label,
        progression,
        minimum_credits: minimum,
        retake,
    });

    return kind === 'intermediate'
        ? [
              decision('admis', 'Admis', 'next', '60'),
              decision('admis-avec-dette', 'Admis avec dette', 'conditional', '45', 'unacquired_units'),
              decision('ajourne', 'Ajourné', 'same', '', 'unacquired_units'),
          ]
        : [decision('admis', 'Admis (passage en M1)', 'next', '60'), decision('ajourne', 'Ajourné', 'same', '', 'unacquired_units')];
}
