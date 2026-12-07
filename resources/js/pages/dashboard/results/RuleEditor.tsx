import {
    alignments,
    compensations,
    emptyDecision,
    emptyDraft,
    fromConfiguration,
    fromHundredths,
    lmdDecisions,
    missingResits,
    progressions,
    resitEligibilities,
    resitPolicies,
    retakes,
    roundings,
    toConfiguration,
    weightTotals,
    weightings,
    type RuleDecision,
    type RuleDraft,
    type RuleItem,
    type RuleSource,
} from '@/lib/resultRule';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';

type Period = { code: string; name: string };
type Base = { id: number; code: string; session_code: string; level_id: number };
type Level = { level_id: number; level_title: string };
type Model = { code: string; level_id: number; session_code: string; reference: string; configuration?: Record<string, unknown> };

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <fieldset>
            <legend>{title}</legend>
            {children}
        </fieldset>
    );
}

function Choice(props: { label: string; value: string; options: Record<string, string>; onChange: (value: string) => void; empty?: string }) {
    return (
        <label>
            {props.label}
            <select required value={props.value} onChange={(event) => props.onChange(event.target.value)}>
                {props.empty !== undefined && <option value="">{props.empty}</option>}
                {Object.entries(props.options).map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );
}

function Amount(props: { label: string; value: string; onChange: (value: string) => void; required?: boolean; hint?: string }) {
    return (
        <label>
            {props.label}
            <input
                required={props.required ?? true}
                inputMode="decimal"
                pattern="\d{1,7}([.,]\d{1,2})?"
                title="Nombre positif, deux décimales au plus"
                value={props.value}
                onChange={(event) => props.onChange(event.target.value)}
            />
            {props.hint && <small>{props.hint}</small>}
        </label>
    );
}

function DecisionFields({
    decision,
    periodOnly,
    onChange,
}: {
    decision: RuleDecision;
    periodOnly: boolean;
    onChange: (change: Partial<RuleDecision>) => void;
}) {
    return (
        <>
            <label>
                Libellé
                <input required maxLength={100} value={decision.label} onChange={(event) => onChange({ label: event.target.value })} />
            </label>
            <Choice
                label="Effet sur le parcours"
                value={decision.progression}
                options={periodOnly ? { none: progressions.none } : progressions}
                onChange={(value) => onChange({ progression: value, retake: value === 'conditional' ? 'unacquired_units' : '' })}
            />
            {['same', 'conditional'].includes(decision.progression) && (
                <label>
                    À reprendre
                    <select
                        required={decision.progression === 'conditional'}
                        value={decision.retake}
                        onChange={(event) => onChange({ retake: event.target.value })}
                    >
                        <option value="">Non précisé</option>
                        {Object.entries(retakes)
                            .filter(([key]) => decision.progression === 'same' || key === 'unacquired_units')
                            .map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                    </select>
                </label>
            )}
            <Amount
                label="Crédits acquis requis"
                required={false}
                value={decision.minimum_credits}
                onChange={(value) => onChange({ minimum_credits: value })}
            />
            {decision.progression === 'none' && (
                <>
                    {!periodOnly && (
                        <label>
                            <input
                                type="checkbox"
                                checked={decision.permits_incomplete}
                                onChange={(event) => onChange({ permits_incomplete: event.target.checked })}
                            />{' '}
                            Possible pour un dossier incomplet
                        </label>
                    )}
                    <label>
                        <input
                            type="checkbox"
                            checked={decision.permits_eliminatory}
                            onChange={(event) => onChange({ permits_eliminatory: event.target.checked })}
                        />{' '}
                        Possible avec une note éliminatoire
                    </label>
                    {!periodOnly && (
                        <Amount
                            label="Fin de cursus : crédits du diplôme"
                            required={false}
                            hint="Seulement pour la décision qui termine le cursus."
                            value={decision.completion_credits}
                            onChange={(value) => onChange({ completion_credits: value })}
                        />
                    )}
                    {decision.completion_credits && (
                        <>
                            <label>
                                Pièce exigée pour la fin de cursus
                                <input
                                    minLength={5}
                                    maxLength={500}
                                    value={decision.completion_evidence}
                                    onChange={(event) => onChange({ completion_evidence: event.target.value })}
                                />
                            </label>
                            <label>
                                Maquettes des années précédentes
                                <select
                                    value={decision.completion_alignment}
                                    onChange={(event) => onChange({ completion_alignment: event.target.value })}
                                >
                                    <option value="">Sans exigence</option>
                                    {Object.entries(alignments).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </>
                    )}
                </>
            )}
        </>
    );
}

export default function RuleEditor({
    version,
    levels,
    periods,
    items,
    sources,
    bases,
    model,
}: {
    version: number;
    levels: Level[];
    periods: Period[];
    items: RuleItem[];
    sources: RuleSource[];
    bases: Base[];
    model: Model | null;
}) {
    const form = useForm({ level_id: '', period_code: '', code: '', session_code: '', effective_on: '', reference: '' });
    const [draft, setDraft] = useState<RuleDraft>(emptyDraft);
    const set = <K extends keyof RuleDraft>(key: K, value: RuleDraft[K]) => setDraft((current) => ({ ...current, [key]: value }));
    const session = form.data.session_code.trim();
    const scope = items.filter(
        (item) => String(item.level_id) === form.data.level_id && (!form.data.period_code || item.period_code === form.data.period_code),
    );
    const candidates = sources.filter((source) => source.session === session);
    const sessions = [...new Set(sources.map((source) => source.session))].sort();
    const availableBases = bases.filter((base) => String(base.level_id) === form.data.level_id && base.session_code !== session);
    const resit = draft.base_rule_id !== '';
    const totalsOf = (item: RuleItem) =>
        weightTotals(
            candidates.filter((source) => source.ec === item.id),
            draft.weights,
        );
    const unbalanced = scope.filter((item) => totalsOf(item).some(({ total }) => total !== 10000 && !(resit && total === 0)));
    const reuse = () => {
        if (!model?.configuration) return;
        const period = String(model.configuration.period_code ?? '');
        setDraft(fromConfiguration(model.configuration));
        form.setData((data) => ({
            ...data,
            level_id: String(model.level_id),
            session_code: model.session_code,
            reference: model.reference,
            period_code: period,
        }));
    };

    const [open, setOpen] = useState(false);
    const applyModel = (kind: 'intermediate' | 'final') => {
        set('decisions', lmdDecisions(kind));
        setOpen(true);
        setTimeout(() => document.getElementById('rule-decisions')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50);
    };

    return (
        <>
            <div className="rule-presets">
                <strong>Règle de passage (crédits)</strong>
                <p>
                    Choisissez un modèle : il remplit les décisions du règlement, que vous complétez puis enregistrez. 60 crédits validés = admis ; à
                    partir de 45 = admis avec dette (jusqu’à la dernière année de Licence) ; pour passer en M1, tout doit être validé.
                </p>
                <button type="button" className="admin-secondary" onClick={() => applyModel('intermediate')}>
                    Modèle : L1, L2 (60 / 45)
                </button>
                <button type="button" className="admin-secondary" onClick={() => applyModel('final')}>
                    Modèle : dernière année de Licence (tout validé)
                </button>
            </div>
            <details open={open} onToggle={(event) => setOpen(event.currentTarget.open)}>
                <summary>Créer une version de règlement</summary>
                <p>Reportez le règlement approuvé par l’établissement. Une autre personne habilitée devra l’approuver avant son utilisation.</p>
                {model?.configuration && (
                    <button type="button" className="admin-secondary" onClick={reuse}>
                        Reprendre les valeurs du règlement {model.code}
                    </button>
                )}
                <form
                    className="portal-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.transform(({ period_code, ...data }) => ({
                            ...data,
                            session_code: session,
                            configuration: toConfiguration(draft, scope, candidates, period_code || null),
                        }));
                        form.post(route('dashboard.admin.results.store-rule', version), { preserveScroll: true });
                    }}
                >
                    <Section title="Identification">
                        <label>
                            Niveau
                            <select required value={form.data.level_id} onChange={(event) => form.setData('level_id', event.target.value)}>
                                <option value="">Choisir le niveau</option>
                                {levels.map((level) => (
                                    <option key={level.level_id} value={level.level_id}>
                                        {level.level_title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        {periods.length > 0 && (
                            <label>
                                Périmètre du règlement
                                <select value={form.data.period_code} onChange={(event) => form.setData('period_code', event.target.value)}>
                                    <option value="">Année complète</option>
                                    {periods.map((period) => (
                                        <option key={period.code} value={period.code}>
                                            {period.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <label>
                            Code de version
                            <input required maxLength={60} value={form.data.code} onChange={(event) => form.setData('code', event.target.value)} />
                        </label>
                        <label>
                            Session
                            <input
                                required
                                maxLength={60}
                                list={`sessions-${version}`}
                                value={form.data.session_code}
                                onChange={(event) => form.setData('session_code', event.target.value)}
                            />
                            <datalist id={`sessions-${version}`}>
                                {sessions.map((value) => (
                                    <option key={value} value={value} />
                                ))}
                            </datalist>
                            <small>Celle des évaluations à compter{sessions.length > 0 ? ` : ${sessions.join(', ')}` : ''}.</small>
                        </label>
                        <label>
                            Applicable à partir du
                            <input
                                required
                                type="date"
                                value={form.data.effective_on}
                                onChange={(event) => form.setData('effective_on', event.target.value)}
                            />
                        </label>
                        <label>
                            Référence réglementaire
                            <input
                                required
                                maxLength={255}
                                value={form.data.reference}
                                onChange={(event) => form.setData('reference', event.target.value)}
                            />
                        </label>
                    </Section>
                    <Section title="Notation et validation">
                        <Amount label="Barème (points)" value={draft.scale} onChange={(value) => set('scale', value)} />
                        <Choice
                            label="Décimales affichées"
                            value={draft.precision}
                            options={{ 0: 'Aucune', 1: 'Une', 2: 'Deux' }}
                            onChange={(value) => set('precision', value)}
                        />
                        <Choice label="Arrondi" value={draft.rounding} options={roundings} onChange={(value) => set('rounding', value)} />
                        <Choice
                            label="Pondération des EC"
                            value={draft.weighting}
                            options={weightings}
                            onChange={(value) => set('weighting', value)}
                        />
                        <Amount label="Note de validation d’un EC" value={draft.ec_pass} onChange={(value) => set('ec_pass', value)} />
                        <Amount label="Moyenne de validation d’une UE" value={draft.ue_pass} onChange={(value) => set('ue_pass', value)} />
                        <Amount
                            label="Note éliminatoire (en dessous de)"
                            required={false}
                            hint="Laisser vide si le règlement n’en prévoit pas."
                            value={draft.eliminatory_below}
                            onChange={(value) => set('eliminatory_below', value)}
                        />
                        <label>
                            Nom des crédits
                            <input required maxLength={25} value={draft.credit_label} onChange={(event) => set('credit_label', event.target.value)} />
                        </label>
                        <label>
                            <input
                                type="checkbox"
                                checked={draft.allow_equivalence}
                                onChange={(event) => set('allow_equivalence', event.target.checked)}
                            />{' '}
                            Les équivalences sont autorisées
                        </label>
                    </Section>
                    <Section title="Compensation">
                        <Choice
                            label="Compensation"
                            value={draft.compensation}
                            options={compensations}
                            onChange={(value) => set('compensation', value)}
                        />
                        {draft.compensation !== 'none' && (
                            <Amount
                                label="Note plancher pour compenser"
                                value={draft.compensation_floor}
                                onChange={(value) => set('compensation_floor', value)}
                            />
                        )}
                        {draft.compensation === 'period' && (
                            <Amount label="Moyenne de période requise" value={draft.period_pass} onChange={(value) => set('period_pass', value)} />
                        )}
                        <small>Une UE composée exige la validation de chaque EC attendu et ne peut pas être compensée.</small>
                    </Section>
                    {!form.data.period_code && availableBases.length > 0 && (
                        <Section title="Rattrapage">
                            <label>
                                Session ordinaire de référence
                                <select value={draft.base_rule_id} onChange={(event) => set('base_rule_id', event.target.value)}>
                                    <option value="">Ce règlement n’est pas un rattrapage</option>
                                    {availableBases.map((base) => (
                                        <option key={base.id} value={base.id}>
                                            {base.code} · {base.session_code}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {resit && (
                                <>
                                    <Choice
                                        label="Note retenue"
                                        empty="Choisir"
                                        value={draft.resit_policy}
                                        options={resitPolicies}
                                        onChange={(value) => set('resit_policy', value)}
                                    />
                                    <Choice
                                        label="EC concernés"
                                        empty="Choisir"
                                        value={draft.resit_eligibility}
                                        options={resitEligibilities}
                                        onChange={(value) => set('resit_eligibility', value)}
                                    />
                                    <Choice
                                        label="Rattrapage non présenté"
                                        empty="Choisir"
                                        value={draft.missing_resit}
                                        options={missingResits}
                                        onChange={(value) => set('missing_resit', value)}
                                    />
                                </>
                            )}
                        </Section>
                    )}
                    <Section title="Évaluations comptées">
                        {scope.length === 0 && <p>Choisissez le niveau pour afficher ses EC.</p>}
                        {scope.map((item) => {
                            const own = candidates.filter((source) => source.ec === item.id);

                            return (
                                <fieldset key={item.id}>
                                    <legend>{item.title}</legend>
                                    {own.length === 0 && <p>Aucune évaluation chiffrée pour cette session.</p>}
                                    {own.map((source) => (
                                        <Amount
                                            key={source.id}
                                            required={false}
                                            label={`${source.title}${source.audience ? ` · ${source.audience}` : ''} (%)`}
                                            value={draft.weights[source.id] ?? ''}
                                            onChange={(value) => set('weights', { ...draft.weights, [source.id]: value })}
                                        />
                                    ))}
                                    {own.length > 0 &&
                                        totalsOf(item).map(({ audience, total }) => (
                                            <small key={audience ?? ''}>
                                                Total{audience ? ` ${audience}` : ''} : {fromHundredths(total)} %
                                                {total === 10000 ? '' : ' — attendu 100 %'}
                                            </small>
                                        ))}
                                </fieldset>
                            );
                        })}
                        <small>Chaque étudiant est évalué dans son groupe : évaluations communes et évaluations du groupe totalisent 100 %.</small>
                    </Section>
                    <Section title="Jury et recours">
                        <label>
                            Quorum
                            <input
                                required
                                type="number"
                                min={2}
                                max={25}
                                value={draft.quorum}
                                onChange={(event) => set('quorum', event.target.value)}
                            />
                        </label>
                        <label>
                            Délai de recours (jours)
                            <input
                                required
                                type="number"
                                min={0}
                                max={365}
                                value={draft.appeal_days}
                                onChange={(event) => set('appeal_days', event.target.value)}
                            />
                        </label>
                    </Section>
                    <Section title="Décisions possibles">
                        <div id="rule-decisions" />
                        {draft.decisions.map((decision, index) => (
                            <fieldset key={index}>
                                <legend>{decision.label || `Décision ${index + 1}`}</legend>
                                <DecisionFields
                                    decision={decision}
                                    periodOnly={form.data.period_code !== ''}
                                    onChange={(change) =>
                                        set(
                                            'decisions',
                                            draft.decisions.map((row, position) => (position === index ? { ...row, ...change } : row)),
                                        )
                                    }
                                />
                                {draft.decisions.length > 1 && (
                                    <button
                                        type="button"
                                        className="admin-secondary"
                                        onClick={() =>
                                            set(
                                                'decisions',
                                                draft.decisions.filter((_, position) => position !== index),
                                            )
                                        }
                                    >
                                        <Trash2 size={15} aria-hidden="true" /> Retirer cette décision
                                    </button>
                                )}
                            </fieldset>
                        ))}
                        {draft.decisions.length < 25 && (
                            <button type="button" className="admin-secondary" onClick={() => set('decisions', [...draft.decisions, emptyDecision()])}>
                                <Plus size={15} aria-hidden="true" /> Ajouter une décision
                            </button>
                        )}
                    </Section>
                    {Object.values(form.errors).map((message, index) => (
                        <p key={index} role="alert">
                            {message}
                        </p>
                    ))}
                    {unbalanced.length > 0 && <p role="status">À compléter : {unbalanced.map((item) => item.title).join(', ')} (100 % attendus).</p>}
                    <button className="admin-primary" disabled={form.processing || scope.length === 0 || unbalanced.length > 0}>
                        Soumettre pour approbation
                    </button>
                </form>
            </details>
        </>
    );
}

/** Plain reading of a stored regulation. */
export function RuleSummary({ configuration, items, sources }: { configuration: Record<string, unknown>; items: RuleItem[]; sources: RuleSource[] }) {
    const draft = fromConfiguration(configuration);
    const compensation = [
        compensations[draft.compensation] ?? draft.compensation,
        draft.compensation_floor && `plancher ${draft.compensation_floor}`,
        draft.period_pass && `moyenne ${draft.period_pass}`,
    ];
    const rows: [string, string][] = [
        ['Barème', `${draft.scale} points`],
        ['Arrondi', `${roundings[draft.rounding] ?? draft.rounding}, ${draft.precision} décimale(s)`],
        ['Pondération', weightings[draft.weighting] ?? draft.weighting],
        ['Validation d’un EC', draft.ec_pass],
        ['Validation d’une UE', draft.ue_pass],
        ['Note éliminatoire', draft.eliminatory_below ? `en dessous de ${draft.eliminatory_below}` : 'aucune'],
        ['Compensation', compensation.filter(Boolean).join(', ')],
        ['Équivalences', draft.allow_equivalence ? 'autorisées' : 'non autorisées'],
        ['Quorum', `${draft.quorum} membres`],
        ['Recours', `${draft.appeal_days} jours`],
    ];
    if (draft.base_rule_id) {
        const resit = [resitPolicies[draft.resit_policy], resitEligibilities[draft.resit_eligibility], missingResits[draft.missing_resit]];
        rows.push(['Rattrapage', resit.filter(Boolean).join(' · ')]);
    }
    const source = (id: string) => {
        const found = sources.find((row) => row.id === Number(id));

        return found ? found.title + (found.audience ? ` (${found.audience})` : '') : `évaluation ${id}`;
    };

    return (
        <>
            <ul>
                {rows.map(([label, value]) => (
                    <li key={label}>
                        <strong>{label}</strong> : {value}
                    </li>
                ))}
            </ul>
            <h4>Évaluations comptées</h4>
            <ul>
                {Object.entries((configuration.items ?? {}) as Record<string, Record<string, number>>).map(([id, weights]) => (
                    <li key={id}>
                        {items.find((item) => item.id === Number(id))?.title ?? `EC ${id}`} :{' '}
                        {Object.entries(weights)
                            .map(([key, weight]) => `${source(key)} ${fromHundredths(weight)} %`)
                            .join(', ') || 'note de la session ordinaire'}
                    </li>
                ))}
            </ul>
            <h4>Décisions</h4>
            <ul>
                {draft.decisions.map((decision) => (
                    <li key={decision.code}>
                        <strong>{decision.label}</strong> · {progressions[decision.progression] ?? decision.progression}
                        {decision.retake && ` · à reprendre : ${retakes[decision.retake]?.toLowerCase()}`}
                        {decision.minimum_credits && ` · ${decision.minimum_credits} ${draft.credit_label} requis`}
                        {decision.completion_credits && ` · fin de cursus à ${decision.completion_credits} ${draft.credit_label}`}
                        {decision.completion_evidence && ` · ${decision.completion_evidence}`}
                        {decision.permits_incomplete && ' · dossier incomplet admis'}
                        {decision.permits_eliminatory && ' · note éliminatoire admise'}
                    </li>
                ))}
            </ul>
        </>
    );
}
