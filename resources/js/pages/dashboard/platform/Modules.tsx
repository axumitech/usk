import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { useForm, usePage } from '@inertiajs/react';
import { Boxes, History, Lock, PauseCircle, PlayCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { ModuleChange, ModuleImpact, PlatformModule } from './types';

type Props = { modules: PlatformModule[]; impact: Record<string, ModuleImpact>; history: ModuleChange[] };

const stateLabels: Record<string, string> = { enabled: 'Ouvert', maintenance: 'Maintenance', disabled: 'Désactivé' };
const plural = (count: number, one: string, many: string) => `${count} ${count > 1 ? many : one}`;

function names(keys: string[], labels: Record<string, string>) {
    return keys.map((key) => labels[key] ?? key).join(', ');
}

function ImpactPreview({ impact, labels }: { impact: ModuleImpact; labels: Record<string, string> }) {
    return (
        <details className="pf-impact">
            <summary>
                Aperçu d’impact : {plural(impact.pages, 'page', 'pages')}, {plural(impact.actions, 'action', 'actions')},{' '}
                {plural(impact.tasks.length, 'tâche planifiée', 'tâches planifiées')},{' '}
                {plural(impact.notifications.length, 'notification', 'notifications')}
            </summary>
            <dl>
                {impact.dependents.length > 0 && (
                    <>
                        <dt>Modules qui en dépendent</dt>
                        <dd>{names(impact.dependents, labels)}</dd>
                    </>
                )}
                <dt>Tâches planifiées</dt>
                <dd>{impact.tasks.length ? impact.tasks.map((task) => <code key={task}>{task}</code>) : 'Aucune'}</dd>
                <dt>Notifications</dt>
                <dd>{impact.notifications.length ? impact.notifications.map((name) => <code key={name}>{name}</code>) : 'Aucune'}</dd>
                <dt>Exemples de pages</dt>
                <dd>{impact.sample.length ? impact.sample.map((uri) => <code key={uri}>{uri}</code>) : 'Aucune'}</dd>
            </dl>
        </details>
    );
}

function ModuleRow({ module, impact, labels }: { module: PlatformModule; impact?: ModuleImpact; labels: Record<string, string> }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ operation: module.paused ? 'resume' : 'pause', reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, operation: module.paused ? 'resume' : 'pause' }));
        form.post(`/app/dashboard/platform/modules/${module.key}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };
    return (
        <li className={`pf-module${module.paused ? 'is-paused' : ''}`}>
            <div className="pf-module__main">
                <div>
                    <strong>{module.name}</strong>
                    <span className="ds-muted">{module.description}</span>
                    {module.depends.length > 0 && <span className="pf-module__meta">Dépend de : {names(module.depends, labels)}</span>}
                    {module.paused && (
                        <span className="pf-module__pause">
                            En maintenance depuis le {platformDate(module.since)}
                            {module.by ? ` · ${module.by}` : ''} — « {module.reason} »
                        </span>
                    )}
                </div>
                {module.essential ? (
                    <span className="ds-badge">
                        <Lock size={12} aria-hidden="true" /> Socle
                    </span>
                ) : (
                    <span className={`ds-badge ds-badge--${module.paused ? 'warning' : 'success'}`}>{module.paused ? 'Maintenance' : 'Ouvert'}</span>
                )}
                {!module.essential && (
                    <Button
                        variant={module.paused ? 'primary' : 'secondary'}
                        size="sm"
                        onClick={() => setOpen((value) => !value)}
                        aria-expanded={open}
                    >
                        {module.paused ? <PlayCircle size={16} aria-hidden="true" /> : <PauseCircle size={16} aria-hidden="true" />}
                        {module.paused ? 'Rouvrir' : 'Mettre en maintenance'}
                    </Button>
                )}
            </div>
            {impact && <ImpactPreview impact={impact} labels={labels} />}
            {open && (
                <form className="pf-inline-form" onSubmit={submit}>
                    <Field
                        label={module.paused ? 'Motif de la réouverture' : 'Motif de la maintenance (visible par les utilisateurs)'}
                        error={form.errors.reason}
                        required
                    >
                        <input
                            className="ds-input"
                            minLength={8}
                            required
                            value={form.data.reason}
                            placeholder={
                                module.paused ? 'Ex. : correction terminée et vérifiée' : 'Ex. : correction du calcul des soldes, retour vers 15 h'
                            }
                            onChange={(event) => form.setData('reason', event.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant={module.paused ? 'primary' : 'danger'} loading={form.processing}>
                        {module.paused ? 'Confirmer la réouverture' : 'Confirmer la maintenance'}
                    </Button>
                    <Button variant="ghost" onClick={() => setOpen(false)}>
                        Annuler
                    </Button>
                </form>
            )}
        </li>
    );
}

export default function Modules({ modules, impact, history }: Props) {
    const errors = usePage().props.errors as Record<string, string> | undefined;
    const labels = Object.fromEntries(modules.map((module) => [module.key, module.name]));
    const optional = modules.filter((module) => !module.essential);
    const essential = modules.filter((module) => module.essential);
    return (
        <PlatformPage
            title="Modules"
            description="Le catalogue des modules de l’application, ce que chacun sert, et la maintenance pendant une réparation. Les données ne sont jamais touchées."
        >
            {errors?.module && (
                <p className="ds-alert ds-alert--danger" role="alert">
                    {errors.module}
                </p>
            )}
            <PlatformSection
                icon={<PauseCircle size={20} />}
                title={`Modules activables (${optional.length})`}
                description="Une maintenance ferme les pages du module à tous les comptes, sauf au vôtre. Le motif s’affiche aux utilisateurs."
            >
                <ul className="pf-modules">
                    {optional.map((module) => (
                        <ModuleRow key={module.key} module={module} impact={impact[module.key]} labels={labels} />
                    ))}
                </ul>
            </PlatformSection>
            <PlatformSection
                icon={<Boxes size={20} />}
                title={`Socles (${essential.length})`}
                description="Ces modules portent la connexion, la structure, les notifications, le site et cette console : ils restent toujours ouverts."
            >
                <ul className="pf-modules">
                    {essential.map((module) => (
                        <ModuleRow key={module.key} module={module} impact={impact[module.key]} labels={labels} />
                    ))}
                </ul>
            </PlatformSection>
            <PlatformSection
                icon={<History size={20} />}
                title="Derniers changements"
                description="Chaque mise en maintenance et chaque réouverture, avec son motif."
            >
                {history.length === 0 ? (
                    <p className="ds-muted">Aucun changement enregistré.</p>
                ) : (
                    <ul className="pf-history">
                        {history.map((change, index) => (
                            <li key={`${change.module}-${change.at}-${index}`}>
                                <time>{platformDate(change.at)}</time>
                                <span>
                                    <strong>{labels[change.module] ?? change.module}</strong> : {stateLabels[change.from] ?? change.from} →{' '}
                                    {stateLabels[change.to] ?? change.to}
                                    {change.by ? ` · ${change.by}` : ''} — « {change.reason} »
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </PlatformSection>
        </PlatformPage>
    );
}
