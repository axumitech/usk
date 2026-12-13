import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { usePagedList } from '@/components/design/ListPager';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { Boxes, History, Lock, PauseCircle, PlayCircle, PowerOff } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { ModuleChange, ModuleImpact, ModuleState, PlatformModule } from './types';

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

const actions: Record<
    ModuleState,
    { to: ModuleState; label: string; confirm: string; field: string; placeholder: string; tone: 'primary' | 'secondary' | 'danger' }[]
> = {
    enabled: [
        {
            to: 'maintenance',
            label: 'Mettre en maintenance',
            confirm: 'Confirmer la maintenance',
            field: 'Motif de la maintenance (visible par les utilisateurs)',
            placeholder: 'Ex. : correction du calcul des soldes, retour vers 15 h',
            tone: 'secondary',
        },
        {
            to: 'disabled',
            label: 'Désactiver',
            confirm: 'Confirmer la désactivation',
            field: 'Motif de la désactivation',
            placeholder: 'Ex. : module non utilisé par l’établissement cette année',
            tone: 'danger',
        },
    ],
    maintenance: [
        {
            to: 'enabled',
            label: 'Rouvrir',
            confirm: 'Confirmer la réouverture',
            field: 'Motif de la réouverture',
            placeholder: 'Ex. : correction terminée et vérifiée',
            tone: 'primary',
        },
        {
            to: 'disabled',
            label: 'Désactiver',
            confirm: 'Confirmer la désactivation',
            field: 'Motif de la désactivation',
            placeholder: 'Ex. : module non utilisé par l’établissement cette année',
            tone: 'danger',
        },
    ],
    disabled: [
        {
            to: 'enabled',
            label: 'Réactiver',
            confirm: 'Confirmer la réactivation',
            field: 'Motif de la réactivation',
            placeholder: 'Ex. : reprise des inscriptions pour la nouvelle année',
            tone: 'primary',
        },
    ],
};
const stateTone: Record<ModuleState, string> = { enabled: 'success', maintenance: 'warning', disabled: 'danger' };
const stateIcon = { enabled: PlayCircle, maintenance: PauseCircle, disabled: PowerOff };

function ModuleRow({ module, impact, labels }: { module: PlatformModule; impact?: ModuleImpact; labels: Record<string, string> }) {
    const [target, setTarget] = useState<ModuleState | null>(null);
    const form = useForm({ state: module.state as ModuleState, reason: '', revision: module.revision });
    const action = actions[module.state].find((candidate) => candidate.to === target);
    const choose = (to: ModuleState) => {
        setTarget((current) => (current === to ? null : to));
        form.clearErrors();
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (!target) return;
        form.transform((data) => ({ ...data, state: target, revision: module.revision }));
        form.post(`/app/dashboard/platform/modules/${module.key}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setTarget(null);
            },
        });
    };
    const since = module.state === 'disabled' ? 'Désactivé depuis le' : 'En maintenance depuis le';
    return (
        <li className={`pf-module is-${module.state}`}>
            <div className="pf-module__main">
                <div>
                    <strong>{module.name}</strong>
                    <span className="ds-muted">{module.description}</span>
                    {module.depends.length > 0 && <span className="pf-module__meta">Dépend de : {names(module.depends, labels)}</span>}
                    {module.state !== 'enabled' && (
                        <span className="pf-module__pause">
                            {since} {platformDate(module.since)}
                            {module.by ? ` · ${module.by}` : ''} — « {module.reason} »
                        </span>
                    )}
                </div>
                {module.essential ? (
                    <span className="ds-badge">
                        <Lock size={12} aria-hidden="true" /> Socle
                    </span>
                ) : (
                    <span className={`ds-badge ds-badge--${stateTone[module.state]}`}>{stateLabels[module.state]}</span>
                )}
                {!module.essential && (
                    <div className="pf-module__actions">
                        {actions[module.state].map((candidate) => {
                            const Icon = stateIcon[candidate.to];
                            return (
                                <Button
                                    key={candidate.to}
                                    variant={candidate.tone === 'danger' ? 'secondary' : candidate.tone}
                                    size="sm"
                                    onClick={() => choose(candidate.to)}
                                    aria-expanded={target === candidate.to}
                                >
                                    <Icon size={16} aria-hidden="true" />
                                    {candidate.label}
                                </Button>
                            );
                        })}
                    </div>
                )}
            </div>
            {impact && <ImpactPreview impact={impact} labels={labels} />}
            {action && (
                <form className="pf-inline-form" onSubmit={submit}>
                    <Field label={action.field} error={form.errors.reason} required>
                        <input
                            className="ds-input"
                            minLength={8}
                            required
                            value={form.data.reason}
                            placeholder={action.placeholder}
                            onChange={(event) => form.setData('reason', event.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant={action.tone === 'secondary' ? 'danger' : action.tone} loading={form.processing}>
                        {action.confirm}
                    </Button>
                    <Button variant="ghost" onClick={() => setTarget(null)}>
                        Annuler
                    </Button>
                    {(form.errors as Record<string, string>).module && (
                        <p className="ds-alert ds-alert--danger pf-inline-form__note" role="alert">
                            {(form.errors as Record<string, string>).module}
                        </p>
                    )}
                    {action.to === 'disabled' && (
                        <p className="pf-inline-form__note">
                            Pages, actions, téléchargements, menus, tâches planifiées et notifications du module sont coupés pour tous les comptes.
                            Aucune donnée n’est supprimée : la réactivation rend le module à l’identique.
                        </p>
                    )}
                </form>
            )}
        </li>
    );
}

export default function Modules({ modules, impact, history }: Props) {
    const changes = usePagedList(history, 8);
    const labels = Object.fromEntries(modules.map((module) => [module.key, module.name]));
    const optional = modules.filter((module) => !module.essential);
    const essential = modules.filter((module) => module.essential);
    return (
        <PlatformPage
            title="Modules"
            description="Le catalogue des modules de l’application, ce que chacun sert, sa maintenance pendant une réparation et sa désactivation. Les données ne sont jamais touchées."
        >
            <PlatformSection
                icon={<PauseCircle size={20} />}
                title={`Modules activables (${optional.length})`}
                description="La maintenance ferme les pages du module à tous les comptes sauf au vôtre, et affiche le motif. La désactivation coupe le module pour tous ; elle suit l’ordre des dépendances."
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
                    <>
                        <ul className="pf-history">
                            {changes.visible.map((change, index) => (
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
                        {changes.pager}
                    </>
                )}
            </PlatformSection>
        </PlatformPage>
    );
}
