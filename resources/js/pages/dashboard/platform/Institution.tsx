import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { BarChart3, Building2, Power } from 'lucide-react';
import type { FormEvent } from 'react';
import type { InstitutionProfile, InstitutionStatistics, InstitutionStatusKey } from './types';

type Props = {
    institution: InstitutionProfile | null;
    statuses: Record<InstitutionStatusKey, string>;
    timezones: string[];
    statistics: InstitutionStatistics | null;
};

const statusTone: Record<InstitutionStatusKey, string> = { active: 'success', setup: 'info', maintenance: 'warning', suspended: 'danger' };
const statusEffect: Record<InstitutionStatusKey, string> = {
    active: 'Tous les comptes retrouvent l’accès à l’application.',
    setup: 'Seuls l’administration et vous accédez à l’application, le temps de la configurer.',
    maintenance: 'Seul vous accédez à l’application. Les autres comptes voient un message de maintenance.',
    suspended: 'Seul vous accédez à l’application. Les autres comptes voient que l’accès est suspendu.',
};

function ProfileForm({ institution, timezones }: { institution: InstitutionProfile | null; timezones: string[] }) {
    const form = useForm({
        name: institution?.name ?? '',
        code: institution?.code ?? '',
        acronym: institution?.acronym ?? '',
        description: institution?.description ?? '',
        country: institution?.country ?? '',
        city: institution?.city ?? '',
        address: institution?.address ?? '',
        contact_email: institution?.contact_email ?? '',
        contact_phone: institution?.contact_phone ?? '',
        website: institution?.website ?? '',
        timezone: institution?.timezone ?? 'Africa/Kinshasa',
        locale: institution?.locale ?? 'fr',
        currency: institution?.currency ?? 'USD',
        date_format: institution?.date_format ?? 'd/m/Y',
        academic_system: institution?.academic_system ?? 'LMD',
        revision: institution?.revision ?? 0,
        reason: '',
    });
    const text = (
        key: 'name' | 'code' | 'acronym' | 'country' | 'city' | 'contact_email' | 'contact_phone' | 'website',
        label: string,
        extra = {},
    ) => (
        <Field label={label} error={form.errors[key]} required={key === 'name' || key === 'code'}>
            <input className="ds-input" value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} {...extra} />
        </Field>
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, revision: institution?.revision ?? 0 }));
        form.put('/app/dashboard/platform/institution', { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };

    return (
        <form className="pf-form" onSubmit={submit}>
            <fieldset className="pf-fieldset">
                <legend>Identité</legend>
                {text('name', 'Nom officiel', { required: true })}
                <div className="pf-form__row">
                    {text('acronym', 'Nom court (sigle)')}
                    {text('code', 'Code institutionnel', { required: true })}
                </div>
                <Field label="Description" error={form.errors.description}>
                    <textarea
                        className="ds-input"
                        rows={3}
                        maxLength={2000}
                        value={form.data.description}
                        onChange={(e) => form.setData('description', e.target.value)}
                    />
                </Field>
            </fieldset>
            <fieldset className="pf-fieldset">
                <legend>Coordonnées</legend>
                <Field label="Adresse" error={form.errors.address}>
                    <input className="ds-input" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                </Field>
                <div className="pf-form__row">
                    {text('city', 'Ville')}
                    {text('country', 'Pays')}
                </div>
                <div className="pf-form__row">
                    {text('contact_phone', 'Téléphone', { type: 'tel' })}
                    {text('contact_email', 'Adresse e-mail', { type: 'email' })}
                </div>
                {text('website', 'Site Internet', { type: 'url', placeholder: 'https://' })}
            </fieldset>
            <fieldset className="pf-fieldset">
                <legend>Paramètres régionaux et académiques</legend>
                <div className="pf-form__row">
                    <Field label="Fuseau horaire" error={form.errors.timezone} required>
                        <select className="ds-input" value={form.data.timezone} onChange={(e) => form.setData('timezone', e.target.value)}>
                            {(timezones.includes(form.data.timezone) ? timezones : [form.data.timezone, ...timezones]).map((zone) => (
                                <option key={zone} value={zone}>
                                    {zone}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Langue" error={form.errors.locale} required>
                        <select className="ds-input" value={form.data.locale} onChange={(e) => form.setData('locale', e.target.value)}>
                            <option value="fr">Français</option>
                            <option value="en">Anglais</option>
                        </select>
                    </Field>
                </div>
                <div className="pf-form__row">
                    <Field label="Devise" error={form.errors.currency} required>
                        <select className="ds-input" value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)}>
                            <option value="USD">Dollar américain (USD)</option>
                            <option value="CDF">Franc congolais (CDF)</option>
                            <option value="EUR">Euro (EUR)</option>
                        </select>
                    </Field>
                    <Field label="Format des dates" error={form.errors.date_format} required>
                        <select className="ds-input" value={form.data.date_format} onChange={(e) => form.setData('date_format', e.target.value)}>
                            <option value="d/m/Y">31/12/2026</option>
                            <option value="d.m.Y">31.12.2026</option>
                            <option value="Y-m-d">2026-12-31</option>
                        </select>
                    </Field>
                </div>
                <Field label="Système académique" error={form.errors.academic_system} required>
                    <select className="ds-input" value={form.data.academic_system} onChange={(e) => form.setData('academic_system', e.target.value)}>
                        <option value="LMD">LMD (licence, master, doctorat)</option>
                        <option value="Classique">Classique (graduat, licence)</option>
                    </select>
                </Field>
            </fieldset>
            <Field label="Motif de la modification" error={form.errors.reason ?? form.errors.revision} required>
                <input
                    className="ds-input"
                    required
                    minLength={8}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <Button type="submit" variant="primary" loading={form.processing}>
                Enregistrer la fiche
            </Button>
        </form>
    );
}

function StatusForm({ institution, statuses }: { institution: InstitutionProfile; statuses: Props['statuses'] }) {
    const form = useForm({ status: institution.status, reason: '', revision: institution.revision, sign_out: true });
    const target = form.data.status;
    const closing = target !== 'active';
    const unchanged = target === institution.status;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, revision: institution.revision, sign_out: closing && data.sign_out }));
        form.post('/app/dashboard/platform/institution/status', { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };

    return (
        <form className="pf-form pf-form--narrow" onSubmit={submit}>
            <p className="pf-status-line">
                Statut actuel : <span className={`ds-badge ds-badge--${statusTone[institution.status]}`}>{statuses[institution.status]}</span>
                {institution.status !== 'active' && institution.suspended_at && (
                    <span className="ds-muted">
                        {' '}
                        depuis le {platformDate(institution.suspended_at)} — « {institution.suspension_reason} »
                    </span>
                )}
            </p>
            <Field label="Nouveau statut" error={form.errors.status} required>
                <select className="ds-input" value={target} onChange={(e) => form.setData('status', e.target.value as InstitutionStatusKey)}>
                    {(Object.keys(statuses) as InstitutionStatusKey[]).map((key) => (
                        <option key={key} value={key} disabled={key === institution.status}>
                            {statuses[key]}
                        </option>
                    ))}
                </select>
            </Field>
            {!unchanged && <p className="pf-inline-form__note">{statusEffect[target]} Aucune donnée n’est supprimée.</p>}
            {closing && !unchanged && (
                <label className="pf-check">
                    <input type="checkbox" checked={form.data.sign_out} onChange={(e) => form.setData('sign_out', e.target.checked)} />
                    <span>
                        Déconnecter maintenant les comptes concernés
                        <small className="ds-muted"> Sinon, leurs sessions s’arrêtent à leur prochaine action.</small>
                    </span>
                </label>
            )}
            <Field
                label={unchanged ? 'Motif' : closing ? 'Motif (affiché aux utilisateurs)' : 'Motif de la réactivation'}
                error={form.errors.reason ?? form.errors.revision}
                required
            >
                <input
                    className="ds-input"
                    required
                    minLength={8}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <Button type="submit" variant={target === 'suspended' ? 'danger' : 'primary'} loading={form.processing} disabled={unchanged}>
                {unchanged ? 'Choisissez un nouveau statut' : target === 'active' ? 'Réactiver l’établissement' : `Passer en « ${statuses[target]} »`}
            </Button>
        </form>
    );
}

export default function Institution({ institution, statuses, timezones, statistics }: Props) {
    return (
        <PlatformPage
            title="Établissement"
            description="Fiche, statut et chiffres clés de l’université. Chaque modification est enregistrée avec son motif et signalée dans le rapport de sécurité."
        >
            {statistics && (
                <PlatformSection
                    icon={<BarChart3 size={20} />}
                    title="Chiffres clés"
                    description={`Comptages en base au ${platformDate(statistics.at)}${statistics.year ? ` · année ouverte : ${statistics.year}` : ''}. Aucune donnée nominative.`}
                >
                    <dl className="pf-stats">
                        {[...statistics.structure, ...statistics.people].map((item) => (
                            <div key={item.label}>
                                <dt>{item.label}</dt>
                                <dd>{item.value.toLocaleString('fr-FR')}</dd>
                            </div>
                        ))}
                        <div>
                            <dt>Modules activables</dt>
                            <dd>
                                {statistics.modules.open} ouverts
                                {statistics.modules.maintenance > 0 && ` · ${statistics.modules.maintenance} en maintenance`}
                                {statistics.modules.disabled > 0 && ` · ${statistics.modules.disabled} désactivés`}
                            </dd>
                        </div>
                    </dl>
                </PlatformSection>
            )}
            {institution && (
                <PlatformSection
                    icon={<Power size={20} />}
                    title="Statut de l’établissement"
                    description="Suspendre, mettre en maintenance ou en configuration ferme l’application aux comptes concernés, jamais à vous. Le site public reste en ligne."
                >
                    <StatusForm institution={institution} statuses={statuses} />
                </PlatformSection>
            )}
            <PlatformSection
                icon={<Building2 size={20} />}
                title="Fiche de l’établissement"
                description="Identité, coordonnées et paramètres de l’université."
            >
                <ProfileForm institution={institution} timezones={timezones} />
            </PlatformSection>
        </PlatformPage>
    );
}
