import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import PageHeader from '@/components/design/PageHeader';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { FlashToast } from '@/components/admin/toast';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Activity, Building2, FileWarning, PauseCircle, PlayCircle, RefreshCw, ShieldCheck, UserCog } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import '../../../../css/dashboard/platform.css';

type Tone = 'success' | 'warning' | 'danger' | 'neutral';
type Institution = { name: string; code: string; acronym: string | null; revision: number };
type Module = { key: string; name: string; description: string; paused: boolean; reason: string | null; since: string | null; by: string | null };
type LogEntry = { at: string; level: 'error' | 'warning' | 'info'; message: string };
type ActivityRow = { id: number; action: string; actor: string; reason: string | null; at: string | null; platform: boolean };
type Props = {
    institution: Institution | null;
    health: { label: string; value: string; tone: Tone }[];
    modules: Module[];
    logs: LogEntry[];
    logLevel: 'all' | 'error' | 'warning' | 'info';
    activity: ActivityRow[];
};

const base = '/app/dashboard/platform';
const levelLabels: Record<Props['logLevel'], string> = { all: 'Tout', error: 'Erreurs', warning: 'Avertissements', info: 'Informations' };
const levelTone: Record<LogEntry['level'], Tone> = { error: 'danger', warning: 'warning', info: 'neutral' };
const actionLabels: Record<string, string> = {
    academic_structure_university_saved: 'Établissement modifié',
    institutional_admin_granted: 'Administrateur désigné',
    institutional_admin_revoked: 'Administrateur retiré',
    platform_permission_cache_refreshed: 'Droits d’accès rechargés',
    platform_module_paused: 'Module mis en pause',
    platform_module_resumed: 'Module rouvert',
};
const date = (value: string | null) => (value ? new Date(value.replace(' ', 'T')).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—');
const readable = (action: string) => actionLabels[action] ?? action.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

function Section({ icon, title, description, children, actions }: { icon: ReactNode; title: string; description: string; children: ReactNode; actions?: ReactNode }) {
    return (
        <section className="ds-card pf-section">
            <header className="ds-card__header">
                <div className="pf-section__title">
                    <span className="pf-section__icon" aria-hidden="true">
                        {icon}
                    </span>
                    <div>
                        <h2>{title}</h2>
                        <p>{description}</p>
                    </div>
                </div>
                {actions}
            </header>
            {children}
        </section>
    );
}

function ModuleRow({ module }: { module: Module }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ operation: module.paused ? 'resume' : 'pause', reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, operation: module.paused ? 'resume' : 'pause' }));
        form.post(`${base}/modules/${module.key}`, { preserveScroll: true, onSuccess: () => { form.reset(); setOpen(false); } });
    };
    return (
        <li className={`pf-module${module.paused ? ' is-paused' : ''}`}>
            <div className="pf-module__main">
                <div>
                    <strong>{module.name}</strong>
                    <span className="ds-muted">{module.description}</span>
                    {module.paused && (
                        <span className="pf-module__pause">
                            En pause depuis le {date(module.since)}{module.by ? ` · ${module.by}` : ''} — « {module.reason} »
                        </span>
                    )}
                </div>
                <span className={`ds-badge ds-badge--${module.paused ? 'warning' : 'success'}`}>{module.paused ? 'En pause' : 'Ouvert'}</span>
                <Button variant={module.paused ? 'primary' : 'secondary'} size="sm" onClick={() => setOpen((value) => !value)} aria-expanded={open}>
                    {module.paused ? <PlayCircle size={16} aria-hidden="true" /> : <PauseCircle size={16} aria-hidden="true" />}
                    {module.paused ? 'Rouvrir' : 'Mettre en pause'}
                </Button>
            </div>
            {open && (
                <form className="pf-inline-form" onSubmit={submit}>
                    <Field label={module.paused ? 'Motif de la réouverture' : 'Motif de la pause (visible par les utilisateurs)'} error={form.errors.reason} required>
                        <input
                            className="ds-input"
                            minLength={8}
                            required
                            value={form.data.reason}
                            placeholder={module.paused ? 'Ex. : correction terminée et vérifiée' : 'Ex. : correction du calcul des soldes, retour vers 15 h'}
                            onChange={(event) => form.setData('reason', event.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant={module.paused ? 'primary' : 'danger'} loading={form.processing}>
                        {module.paused ? 'Confirmer la réouverture' : 'Confirmer la pause'}
                    </Button>
                    <Button variant="ghost" onClick={() => setOpen(false)}>
                        Annuler
                    </Button>
                </form>
            )}
        </li>
    );
}

export default function Platform({ institution, health, modules, logs, logLevel, activity }: Props) {
    const grants = usePage<{ auth: { user: { permissions: string[] } } }>().props.auth.user.permissions;
    const identity = useForm({ name: institution?.name ?? '', code: institution?.code ?? '', acronym: institution?.acronym ?? '', revision: institution?.revision ?? 0, reason: '' });
    const delegation = useForm({ email: '', operation: 'grant', reason: '', current_password: '' });
    const cache = useForm({ reason: '' });
    const paused = modules.filter((module) => module.paused).length;
    const errors = logs.filter((entry) => entry.level === 'error').length;

    return (
        <Dashboard>
            <Head title="Espace technique" />
            <FlashToast />
            <div className="pf-page">
                <PageHeader
                    eyebrow="Super administrateur"
                    title="Espace technique"
                    description="Surveiller la plateforme, lire les journaux, mettre un module en pause pendant une réparation. La gestion de l’université se fait avec le compte administrateur."
                    actions={
                        <Button variant="secondary" onClick={() => router.reload({ only: ['health', 'logs', 'activity', 'modules'] })}>
                            <RefreshCw size={16} aria-hidden="true" /> Actualiser
                        </Button>
                    }
                />

                <dl className="pf-health" aria-label="État de la plateforme">
                    {health.map((item) => (
                        <div key={item.label} className={`pf-health__item is-${item.tone}`}>
                            <dt>{item.label}</dt>
                            <dd>{item.value}</dd>
                        </div>
                    ))}
                    <div className={`pf-health__item is-${paused ? 'warning' : 'success'}`}>
                        <dt>Modules en pause</dt>
                        <dd>{paused}</dd>
                    </div>
                </dl>

                <div className="pf-grid">
                    <Section icon={<PauseCircle size={20} />} title="Modules" description="Une pause ferme les pages du module à tous les comptes, sauf au vôtre. Les données ne sont pas touchées. Le motif s’affiche aux utilisateurs.">
                        <ul className="pf-modules">
                            {modules.map((module) => (
                                <ModuleRow key={module.key} module={module} />
                            ))}
                        </ul>
                    </Section>

                    <Section
                        icon={<FileWarning size={20} />}
                        title="Journal technique"
                        description={errors ? `${errors} erreur(s) dans les dernières entrées affichées.` : 'Les 60 dernières entrées, les plus récentes en premier.'}
                    >
                        <nav className="ds-tabs pf-tabs" aria-label="Filtrer le journal">
                            {(Object.keys(levelLabels) as Props['logLevel'][]).map((key) => (
                                <Link key={key} href={`${base}?level=${key}`} preserveScroll aria-current={logLevel === key ? 'page' : undefined}>
                                    {levelLabels[key]}
                                </Link>
                            ))}
                        </nav>
                        {logs.length ? (
                            <ol className="pf-logs">
                                {logs.map((entry, index) => (
                                    <li key={`${entry.at}-${index}`}>
                                        <span className={`ds-badge ds-badge--${levelTone[entry.level]}`}>{levelLabels[entry.level]}</span>
                                        <time>{date(entry.at)}</time>
                                        <code>{entry.message}</code>
                                    </li>
                                ))}
                            </ol>
                        ) : (
                            <p className="pf-empty">Aucune entrée{logLevel !== 'all' ? ' de ce type' : ''} dans le journal.</p>
                        )}
                    </Section>
                </div>

                <Section icon={<Activity size={20} />} title="Activité récente" description="Les 40 dernières actions enregistrées dans l’application, par qui et pourquoi.">
                    <div className="ds-table-wrap">
                        <table className="ds-table pf-activity">
                            <thead>
                                <tr>
                                    <th scope="col">Date</th>
                                    <th scope="col">Action</th>
                                    <th scope="col">Par</th>
                                    <th scope="col">Motif</th>
                                </tr>
                            </thead>
                            <tbody>
                                {activity.map((row) => (
                                    <tr key={row.id} className={row.platform ? 'is-platform' : undefined}>
                                        <td>{date(row.at)}</td>
                                        <td>{readable(row.action)}</td>
                                        <td>{row.actor}</td>
                                        <td className="ds-muted">{row.reason ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Section>

                <div className="pf-grid pf-grid--three">
                    {grants.includes('configure platform institution') && (
                        <Section icon={<Building2 size={20} />} title="Établissement" description="Nom officiel, code et sigle de l’université.">
                            <form
                                className="pf-form"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    identity.transform((data) => ({ ...data, revision: institution?.revision ?? 0 }));
                                    identity.put(base + '/institution', { preserveScroll: true, onSuccess: () => identity.reset('reason') });
                                }}
                            >
                                <Field label="Nom de l’établissement" error={identity.errors.name} required>
                                    <input className="ds-input" required value={identity.data.name} onChange={(e) => identity.setData('name', e.target.value)} />
                                </Field>
                                <div className="pf-form__row">
                                    <Field label="Code" error={identity.errors.code} required>
                                        <input className="ds-input" required value={identity.data.code} onChange={(e) => identity.setData('code', e.target.value)} />
                                    </Field>
                                    <Field label="Sigle" error={identity.errors.acronym}>
                                        <input className="ds-input" value={identity.data.acronym} onChange={(e) => identity.setData('acronym', e.target.value)} />
                                    </Field>
                                </div>
                                <Field label="Motif de la modification" error={identity.errors.reason ?? identity.errors.revision} required>
                                    <input className="ds-input" required minLength={8} value={identity.data.reason} onChange={(e) => identity.setData('reason', e.target.value)} />
                                </Field>
                                <Button type="submit" variant="primary" loading={identity.processing}>
                                    Enregistrer l’établissement
                                </Button>
                            </form>
                        </Section>
                    )}
                    {grants.includes('delegate institutional administration') && (
                        <Section icon={<UserCog size={20} />} title="Administrateur de l’université" description="Désigner ou retirer le compte qui gère l’université au quotidien.">
                            <form
                                className="pf-form"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    delegation.post(base + '/administrators', { preserveScroll: true, onFinish: () => delegation.reset('current_password') });
                                }}
                            >
                                <Field label="Adresse e-mail du compte (vérifié)" error={delegation.errors.email} required>
                                    <input type="email" className="ds-input" required value={delegation.data.email} onChange={(e) => delegation.setData('email', e.target.value)} />
                                </Field>
                                <Field label="Opération" error={delegation.errors.operation} required>
                                    <select className="ds-input" value={delegation.data.operation} onChange={(e) => delegation.setData('operation', e.target.value)}>
                                        <option value="grant">Désigner comme administrateur</option>
                                        <option value="revoke">Retirer le rôle d’administrateur</option>
                                    </select>
                                </Field>
                                <Field label="Motif" error={delegation.errors.reason} required>
                                    <input className="ds-input" required minLength={8} value={delegation.data.reason} onChange={(e) => delegation.setData('reason', e.target.value)} />
                                </Field>
                                <Field label="Votre mot de passe" error={delegation.errors.current_password} required>
                                    <input
                                        type="password"
                                        autoComplete="current-password"
                                        className="ds-input"
                                        required
                                        value={delegation.data.current_password}
                                        onChange={(e) => delegation.setData('current_password', e.target.value)}
                                    />
                                </Field>
                                <Button type="submit" variant="primary" loading={delegation.processing}>
                                    Confirmer
                                </Button>
                            </form>
                        </Section>
                    )}
                    {grants.includes('maintain permission cache') && (
                        <Section icon={<ShieldCheck size={20} />} title="Droits d’accès" description="À faire après une mise à jour des fonctions ou des permissions, si un compte ne voit pas ce qu’il devrait voir.">
                            <form
                                className="pf-form"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    cache.post(base + '/permission-cache', { preserveScroll: true, onSuccess: () => cache.reset() });
                                }}
                            >
                                <Field label="Motif" error={cache.errors.reason} required>
                                    <input className="ds-input" required minLength={8} value={cache.data.reason} onChange={(e) => cache.setData('reason', e.target.value)} />
                                </Field>
                                <Button type="submit" variant="secondary" loading={cache.processing}>
                                    <RefreshCw size={16} aria-hidden="true" /> Recharger les droits
                                </Button>
                            </form>
                        </Section>
                    )}
                </div>
            </div>
        </Dashboard>
    );
}
