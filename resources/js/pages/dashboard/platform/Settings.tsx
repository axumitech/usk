import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { BellRing, KeyRound, ShieldAlert, SlidersHorizontal } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';

type Value = number | boolean | string[];
export type Setting = {
    id: string;
    group: string;
    label: string;
    help: string;
    type: 'int' | 'float' | 'bool' | 'emails';
    min: number | null;
    max: number | null;
    unit: string;
    value: Value;
    default: Value;
    overridden: boolean;
    updated_at: string | null;
    by: string | null;
};
type Secret = { label: string; variable: string; configured: boolean; required: boolean };
type Props = {
    settings: Setting[];
    groups: Record<string, string>;
    secrets: Secret[];
    revision: string;
    overridesEnabled: boolean;
};

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const ICONS: Record<string, ReactNode> = {
    health: <BellRing size={20} />,
    security: <ShieldAlert size={20} />,
    recipients: <SlidersHorizontal size={20} />,
};

/** Valeur affichée dans le champ : texte pour les nombres et les listes, booléen pour les cases. */
export const toField = (setting: Pick<Setting, 'type'>, value: Value): string | boolean =>
    setting.type === 'bool' ? Boolean(value) : setting.type === 'emails' ? (value as string[]).join('\n') : String(value);

const emails = (text: string) =>
    text
        .split(/[\s,;]+/)
        .map((email) => email.trim().toLowerCase())
        .filter(Boolean);

/** Valeur envoyée au serveur, ou message d'erreur : mêmes bornes que le registre côté serveur. */
export function parseField(setting: Setting, field: string | boolean): { value?: Value; error?: string } {
    if (setting.type === 'bool') return { value: Boolean(field) };
    if (setting.type === 'emails') {
        const list = [...new Set(emails(String(field)))];
        const invalid = list.find((email) => !EMAIL.test(email));
        if (invalid) return { error: `Adresse invalide : « ${invalid} ».` };
        if (setting.max !== null && list.length > setting.max) return { error: `${setting.max} adresses au plus.` };
        return { value: list };
    }
    const text = String(field).trim().replace(',', '.');
    const number = Number(text);
    if (text === '' || Number.isNaN(number)) return { error: 'Nombre attendu.' };
    if (setting.type === 'int' && !Number.isInteger(number)) return { error: 'Nombre entier attendu.' };
    if ((setting.min !== null && number < setting.min) || (setting.max !== null && number > setting.max)) {
        return { error: `Entre ${setting.min} et ${setting.max}${setting.unit && setting.unit.length <= 3 ? ` ${setting.unit}` : ''}.` };
    }
    return { value: number };
}

const same = (a: Value | undefined, b: Value) => JSON.stringify(a) === JSON.stringify(b);
const shown = (setting: Setting, value: Value) =>
    setting.type === 'bool'
        ? value
            ? 'oui'
            : 'non'
        : setting.type === 'emails'
          ? (value as string[]).join(', ') || 'aucun'
          : `${String(value).replace('.', ',')} ${setting.unit}`.trim();

function SettingField({
    setting,
    field,
    error,
    onChange,
}: {
    setting: Setting;
    field: string | boolean;
    error?: string;
    onChange: (field: string | boolean) => void;
}) {
    const help = (
        <>
            {setting.help}
            {setting.overridden && (
                <span className="pf-setting__origin">
                    Modifié{setting.by ? ` par ${setting.by}` : ''} le {platformDate(setting.updated_at)} · par défaut :{' '}
                    {shown(setting, setting.default)}
                </span>
            )}
        </>
    );
    const label = setting.unit && setting.type !== 'emails' ? `${setting.label} (${setting.unit})` : setting.label;
    const reset = setting.overridden && (
        <button type="button" className="pf-link-button" onClick={() => onChange(toField(setting, setting.default))}>
            Revenir à la valeur par défaut
        </button>
    );

    if (setting.type === 'bool') {
        return (
            <div className="pf-setting">
                <label className="ds-check">
                    <input type="checkbox" checked={Boolean(field)} onChange={(event) => onChange(event.target.checked)} />
                    <span>
                        <strong>{setting.label}</strong>
                        <small className="ds-help">{help}</small>
                    </span>
                </label>
                {reset}
            </div>
        );
    }

    return (
        <div className="pf-setting">
            <Field label={label} help={help} error={error} required={setting.type !== 'emails'}>
                {setting.type === 'emails' ? (
                    <textarea
                        className="ds-input"
                        rows={3}
                        value={String(field)}
                        spellCheck={false}
                        placeholder="securite@exemple.org"
                        onChange={(event) => onChange(event.target.value)}
                    />
                ) : (
                    <input
                        className="ds-input pf-setting__number"
                        inputMode={setting.type === 'int' ? 'numeric' : 'decimal'}
                        value={String(field)}
                        onChange={(event) => onChange(event.target.value)}
                    />
                )}
            </Field>
            {reset}
        </div>
    );
}

export default function Settings({ settings, groups, secrets, revision, overridesEnabled }: Props) {
    const initial = Object.fromEntries(settings.map((setting) => [setting.id, toField(setting, setting.value)]));
    const form = useForm<{ fields: Record<string, string | boolean>; reason: string }>({ fields: initial, reason: '' });
    const parsed = settings.map((setting) => ({ setting, ...parseField(setting, form.data.fields[setting.id]) }));
    const changed = parsed.filter((row) => row.error === undefined && !same(row.value, row.setting.value));
    const invalid = parsed.some((row) => row.error !== undefined);
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (invalid || changed.length === 0) return;
        form.transform((data) => ({
            values: Object.fromEntries(changed.map((row) => [row.setting.id, row.value])),
            reason: data.reason,
            revision,
        }));
        form.put('/app/dashboard/platform/settings', { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };
    const missing = secrets.filter((secret) => secret.required && !secret.configured).length;

    return (
        <PlatformPage
            title="Paramètres"
            description="Seuils d’alerte et destinataires des notifications. Les valeurs par défaut viennent de la configuration du serveur ; seules les valeurs modifiées ici sont enregistrées. Les secrets restent dans le fichier .env du serveur."
        >
            {!overridesEnabled && (
                <p className="pf-notice is-warning" role="status">
                    Les valeurs enregistrées ici sont ignorées (PLATFORM_SETTINGS_OVERRIDES=false) : la configuration du serveur s’applique.
                </p>
            )}
            <form className="pf-form" onSubmit={submit}>
                {Object.entries(groups).map(([group, title]) => (
                    <PlatformSection
                        key={group}
                        icon={ICONS[group]}
                        title={title}
                        description={
                            group === 'recipients'
                                ? 'Adresses prévenues en cas d’alerte et destinataires de l’empreinte quotidienne du journal d’audit.'
                                : group === 'health'
                                  ? 'Les alertes s’ouvrent et se résolvent seules ; elles apparaissent dans Monitoring et dans la vue d’ensemble.'
                                  : 'Rafales d’échecs et de refus qui déclenchent une alerte de sécurité.'
                        }
                    >
                        <div className="pf-settings">
                            {parsed
                                .filter((row) => row.setting.group === group)
                                .map(({ setting, error }) => (
                                    <SettingField
                                        key={setting.id}
                                        setting={setting}
                                        field={form.data.fields[setting.id]}
                                        error={error ?? errors[`values.${setting.id}`]}
                                        onChange={(field) => form.setData('fields', { ...form.data.fields, [setting.id]: field })}
                                    />
                                ))}
                        </div>
                    </PlatformSection>
                ))}

                <div className="ds-card pf-section">
                    <Field
                        label="Motif de la modification"
                        help={
                            changed.length === 0
                                ? 'Aucun changement pour l’instant.'
                                : `${changed.length} paramètre(s) modifié(s) : ${changed.map((row) => row.setting.label).join(', ')}.`
                        }
                        error={errors.reason ?? errors.revision ?? errors.values}
                        required
                    >
                        <input
                            className="ds-input"
                            value={form.data.reason}
                            maxLength={500}
                            onChange={(event) => form.setData('reason', event.target.value)}
                        />
                    </Field>
                    <div className="pf-actions">
                        <Button type="submit" disabled={form.processing || invalid || changed.length === 0 || form.data.reason.trim().length < 8}>
                            Enregistrer les paramètres
                        </Button>
                        {changed.length > 0 && (
                            <button type="button" className="pf-link-button" onClick={() => form.setData('fields', initial)}>
                                Annuler les changements
                            </button>
                        )}
                    </div>
                </div>
            </form>

            <PlatformSection
                icon={<KeyRound size={20} />}
                title="Secrets"
                description="Mots de passe et clés se règlent dans le fichier .env du serveur. Seule leur présence est vérifiée ici : aucune valeur ne quitte le serveur."
            >
                {missing > 0 && (
                    <p className="pf-notice is-danger" role="status">
                        {missing} secret(s) requis absent(s) dans la configuration de ce serveur.
                    </p>
                )}
                <div className="ds-table-wrap">
                    <table className="ds-table">
                        <thead>
                            <tr>
                                <th scope="col">Secret</th>
                                <th scope="col">Variable</th>
                                <th scope="col">État</th>
                            </tr>
                        </thead>
                        <tbody>
                            {secrets.map((secret) => (
                                <tr key={secret.variable}>
                                    <td>{secret.label}</td>
                                    <td>
                                        <code>{secret.variable}</code>
                                    </td>
                                    <td>
                                        {secret.configured ? (
                                            <span className="ds-badge ds-badge--success">Configuré</span>
                                        ) : secret.required ? (
                                            <span className="ds-badge ds-badge--danger">Absent (requis)</span>
                                        ) : (
                                            <span className="ds-badge">Absent (facultatif ici)</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </PlatformSection>
        </PlatformPage>
    );
}
