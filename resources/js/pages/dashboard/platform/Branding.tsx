import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { usePagedList } from '@/components/design/ListPager';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { contrastRatio, isHexColor } from '@/lib/contrast';
import { useForm } from '@inertiajs/react';
import { Eye, History, Palette, Send, Undo2 } from 'lucide-react';
import type { CSSProperties, FormEvent } from 'react';

type ColorKey = 'primary' | 'primary_hover' | 'primary_dark' | 'accent' | 'highlight' | 'ink';
type Colors = Record<ColorKey, string>;
type Version = {
    version: number;
    status: 'draft' | 'published' | 'archived';
    motto: string;
    reason: string;
    colors: Colors;
    restored_from: number | null;
    published_at: string | null;
    updated_at: string | null;
    by?: string | null;
};
type Rule = { color: ColorKey; against: ColorKey | string; minimum: number; reason: string };
type Props = {
    published: { version: number | null; motto: string; colors: Colors };
    draft: Version | null;
    history: Version[];
    defaults: { colors: Colors; motto: string };
    palette: Record<ColorKey, { label: string; usage: string }>;
    rules: Rule[];
    identity: { name: string; logo: string };
};

const base = '/app/dashboard/platform/branding';
/** Première erreur renvoyée par le serveur parmi ces clés (le serveur peut répondre sur `revision` ou `colors`). */
const serverError = (errors: object, ...keys: string[]) => keys.map((key) => (errors as Record<string, string | undefined>)[key]).find(Boolean);
const number = (value: number) => value.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Contrôles de contraste d'un jeu de couleurs, mêmes règles que le serveur. */
export function contrastChecks(colors: Colors, rules: Rule[]) {
    return rules.map((rule) => {
        const background = rule.against.startsWith('#') ? rule.against : colors[rule.against as ColorKey];
        const valid = isHexColor(colors[rule.color]) && isHexColor(background);
        const ratio = valid ? contrastRatio(colors[rule.color], background) : 0;
        return { ...rule, ratio, ok: valid && ratio >= rule.minimum };
    });
}

/** Variables posées en ligne sur l'aperçu : mêmes noms que la feuille publiée. */
const previewStyle = (colors: Colors) =>
    ({
        '--pv-primary': colors.primary,
        '--pv-hover': colors.primary_hover,
        '--pv-dark': colors.primary_dark,
        '--pv-accent': colors.accent,
        '--pv-highlight': colors.highlight,
        '--pv-ink': colors.ink,
    }) as CSSProperties;

function Preview({ colors, motto, identity }: { colors: Colors; motto: string; identity: Props['identity'] }) {
    return (
        <div className="pf-brand-preview" style={previewStyle(colors)} aria-label="Aperçu de l’identité visuelle">
            <div className="pf-brand-preview__site">
                <img src={identity.logo} alt="" width={36} height={36} />
                <span>
                    <strong>{identity.name}</strong>
                    <small>{motto}</small>
                </span>
            </div>
            <div className="pf-brand-preview__body">
                <p>
                    Texte courant de l’application, avec <a href="#apercu">un lien</a> et un <mark>repère d’accent</mark>.
                </p>
                <div className="pf-brand-preview__actions">
                    <span className="pf-brand-preview__button">Bouton principal</span>
                    <span className="pf-brand-preview__button is-hover">Au survol</span>
                </div>
            </div>
            <div className="pf-brand-preview__footer">
                Pied de page du site · <em>mot mis en valeur</em>
            </div>
        </div>
    );
}

function DraftForm({
    initial,
    defaults,
    revision,
    palette,
    rules,
    identity,
}: {
    initial: { colors: Colors; motto: string };
    defaults: { colors: Colors; motto: string };
    revision: number | null;
    palette: Props['palette'];
    rules: Rule[];
    identity: Props['identity'];
}) {
    const form = useForm({ colors: initial.colors, motto: initial.motto, reason: '', revision });
    const checks = contrastChecks(form.data.colors, rules);
    const failing = checks.filter((check) => !check.ok);
    const setColor = (key: ColorKey, value: string) => form.setData('colors', { ...form.data.colors, [key]: value });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`${base}/draft`, { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };
    const colorErrors = Object.entries(form.errors)
        .filter(([key]) => key.startsWith('colors'))
        .map(([, message]) => message);

    return (
        <form className="pf-form" onSubmit={submit}>
            <div className="pf-brand-colors">
                {(Object.keys(palette) as ColorKey[]).map((key) => (
                    <div key={key} className="pf-brand-color">
                        <input
                            type="color"
                            value={isHexColor(form.data.colors[key]) ? form.data.colors[key].toLowerCase() : '#000000'}
                            onChange={(event) => setColor(key, event.target.value)}
                            aria-label={`${palette[key].label} : sélecteur de couleur`}
                        />
                        <Field label={palette[key].label} help={palette[key].usage} error={serverError(form.errors, `colors.${key}`)} required>
                            <input
                                className="ds-input"
                                value={form.data.colors[key]}
                                onChange={(event) => setColor(key, event.target.value.trim())}
                                maxLength={7}
                                spellCheck={false}
                            />
                        </Field>
                    </div>
                ))}
            </div>
            <Field label="Devise" error={form.errors.motto} required>
                <input className="ds-input" value={form.data.motto} maxLength={160} onChange={(event) => form.setData('motto', event.target.value)} />
            </Field>

            <div className="pf-brand-split">
                <div>
                    <h3 className="pf-brand-title">
                        <Eye size={16} aria-hidden="true" /> Aperçu
                    </h3>
                    <Preview colors={form.data.colors} motto={form.data.motto} identity={identity} />
                </div>
                <div>
                    <h3 className="pf-brand-title">Contrastes (WCAG AA)</h3>
                    <ul className="pf-contrast">
                        {checks.map((check, index) => (
                            <li key={index} className={check.ok ? 'is-ok' : 'is-bad'}>
                                <span className={`ds-badge ds-badge--${check.ok ? 'success' : 'danger'}`}>
                                    {check.ok ? 'Conforme' : 'Insuffisant'}
                                </span>
                                <span>
                                    {palette[check.color].label} — {check.reason}
                                    <small className="ds-muted">
                                        {number(check.ratio)} pour {check.minimum.toLocaleString('fr-FR', { minimumFractionDigits: 1 })} minimum
                                    </small>
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </div>

            {colorErrors.length > 0 && (
                <p className="ds-error" role="alert">
                    {colorErrors.join(' ')}
                </p>
            )}
            <Field label="Motif du brouillon" error={serverError(form.errors, 'reason', 'revision')} required>
                <input
                    className="ds-input"
                    value={form.data.reason}
                    onChange={(event) => form.setData('reason', event.target.value)}
                    minLength={8}
                    maxLength={500}
                />
            </Field>
            <div className="pf-actions">
                <Button type="submit" variant="primary" loading={form.processing} disabled={failing.length > 0}>
                    Enregistrer le brouillon
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    onClick={() => form.setData({ ...form.data, colors: defaults.colors, motto: defaults.motto })}
                >
                    Repartir de l’identité par défaut
                </Button>
            </div>
            {failing.length > 0 && <p className="ds-muted">Corrigez les contrastes insuffisants avant d’enregistrer.</p>}
        </form>
    );
}

function PublishForm({ draft }: { draft: Version }) {
    const form = useForm({ version: draft.version, reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/publish`, { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };
    return (
        <form className="pf-form pf-form--narrow" onSubmit={submit}>
            <p>
                Brouillon n° {draft.version}, enregistré le {platformDate(draft.updated_at)} : « {draft.reason} ».
            </p>
            <Field label="Motif de la publication" error={serverError(form.errors, 'reason', 'revision', 'colors')} required>
                <input
                    className="ds-input"
                    value={form.data.reason}
                    onChange={(event) => form.setData('reason', event.target.value)}
                    minLength={8}
                    maxLength={500}
                />
            </Field>
            <Button type="submit" variant="primary" loading={form.processing}>
                <Send size={16} aria-hidden="true" /> Publier pour toutes les pages
            </Button>
        </form>
    );
}

function RollbackForm({ current, target }: { current: number; target: Version | null }) {
    const form = useForm({ current, reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/rollback`, { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };
    return (
        <form className="pf-form pf-form--narrow" onSubmit={submit}>
            <p>
                {target
                    ? `Republie la version n° ${target.version} (publiée le ${platformDate(target.published_at)}) sous un nouveau numéro. Le brouillon en cours n’est pas touché.`
                    : 'Aucune version antérieure : revient à l’identité par défaut. Le brouillon en cours n’est pas touché.'}
            </p>
            <Field label="Motif du retour arrière" error={serverError(form.errors, 'reason', 'revision')} required>
                <input
                    className="ds-input"
                    value={form.data.reason}
                    onChange={(event) => form.setData('reason', event.target.value)}
                    minLength={8}
                    maxLength={500}
                />
            </Field>
            <Button type="submit" variant="secondary" loading={form.processing}>
                <Undo2 size={16} aria-hidden="true" /> Revenir à la version précédente
            </Button>
        </form>
    );
}

export default function Branding({ published, draft, history, defaults, palette, rules, identity }: Props) {
    const previous =
        published.version === null ? null : (history.find((row) => row.status === 'archived' && row.version < (published.version ?? 0)) ?? null);
    const versions = usePagedList(history, 5);
    const initial = draft ? { colors: draft.colors, motto: draft.motto } : { colors: published.colors, motto: published.motto };

    return (
        <PlatformPage
            title="Identité visuelle"
            description="Six couleurs principales et la devise de l’établissement. Un brouillon se vérifie dans l’aperçu et par le contrôle de contraste avant d’être publié ; la version précédente se republie en un clic."
        >
            <dl className="pf-health" aria-label="État de l’identité visuelle">
                <div className={`pf-health__item is-${published.version ? 'success' : 'neutral'}`}>
                    <dt>En ligne</dt>
                    <dd>{published.version ? `Version n° ${published.version}` : 'Identité par défaut'}</dd>
                </div>
                <div className={`pf-health__item is-${draft ? 'warning' : 'neutral'}`}>
                    <dt>Brouillon</dt>
                    <dd>{draft ? `N° ${draft.version}, non publié` : 'Aucun'}</dd>
                </div>
            </dl>

            <PlatformSection
                icon={<Palette size={20} />}
                title={draft ? `Brouillon n° ${draft.version}` : 'Nouveau brouillon'}
                description={
                    draft
                        ? 'Modifiez le brouillon en cours ; il ne s’affiche nulle part tant qu’il n’est pas publié.'
                        : 'Partez de l’identité en ligne ; rien ne change pour les utilisateurs avant la publication.'
                }
            >
                <DraftForm
                    defaults={defaults}
                    key={draft?.version ?? 'new'}
                    initial={initial}
                    revision={draft?.version ?? null}
                    palette={palette}
                    rules={rules}
                    identity={identity}
                />
            </PlatformSection>

            <div className="pf-grid">
                <PlatformSection
                    icon={<Send size={20} />}
                    title="Publier"
                    description="Applique le brouillon à toutes les pages au prochain chargement."
                >
                    {draft ? <PublishForm draft={draft} /> : <p className="pf-empty">Enregistrez d’abord un brouillon.</p>}
                </PlatformSection>
                <PlatformSection
                    icon={<Undo2 size={20} />}
                    title="Retour arrière"
                    description="Republie la version précédente si la nouvelle identité pose problème."
                >
                    {published.version ? (
                        <RollbackForm current={published.version} target={previous} />
                    ) : (
                        <p className="pf-empty">L’identité par défaut est en place.</p>
                    )}
                </PlatformSection>
            </div>

            <PlatformSection
                icon={<History size={20} />}
                title="Versions publiées"
                description="Les dix dernières, de la plus récente à la plus ancienne."
            >
                {history.length === 0 ? (
                    <p className="pf-empty">Aucune version publiée : l’identité par défaut est en place depuis l’origine.</p>
                ) : (
                    <>
                        <div className="ds-table-wrap">
                            <table className="ds-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Version</th>
                                        <th scope="col">Couleurs</th>
                                        <th scope="col">Publiée</th>
                                        <th scope="col">Motif</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {versions.visible.map((row) => (
                                        <tr key={row.version}>
                                            <td>
                                                n° {row.version}
                                                {row.status === 'published' && (
                                                    <span className="ds-badge ds-badge--success pf-spaced-left">En ligne</span>
                                                )}
                                                {row.restored_from && <small className="ds-muted"> (reprise du n° {row.restored_from})</small>}
                                            </td>
                                            <td>
                                                <span className="pf-swatches">
                                                    {(Object.keys(palette) as ColorKey[]).map((key) => (
                                                        <span
                                                            key={key}
                                                            style={{ background: row.colors[key] }}
                                                            title={`${palette[key].label} ${row.colors[key]}`}
                                                        />
                                                    ))}
                                                </span>
                                            </td>
                                            <td>
                                                {platformDate(row.published_at)}
                                                {row.by ? ` · ${row.by}` : ''}
                                            </td>
                                            <td className="ds-muted">{row.reason}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {versions.pager}
                    </>
                )}
                <p className="ds-muted pf-spaced">
                    Identité par défaut : {(Object.keys(defaults.colors) as ColorKey[]).map((key) => defaults.colors[key]).join(' · ')} · «{' '}
                    {defaults.motto} ». Le thème sombre du tableau de bord garde sa palette de nuit.
                </p>
            </PlatformSection>
        </PlatformPage>
    );
}
