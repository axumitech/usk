import Alert from '@/components/design/Alert';
import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { usePagedList } from '@/components/design/ListPager';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link, useForm } from '@inertiajs/react';
import { Archive, CalendarClock, GitCommitHorizontal, RefreshCw, ShieldCheck, Wrench } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { formatAge } from './Monitoring';

type Run = {
    id: number;
    kind: 'backup' | 'check' | 'restore_test';
    trigger: string;
    status: 'queued' | 'running' | 'succeeded' | 'failed';
    by: string | null;
    reason: string | null;
    file: string | null;
    size: number | null;
    sha256: string | null;
    engine: string | null;
    tables: number | null;
    files: number | null;
    encrypted: boolean | null;
    message: string | null;
    duration_ms: number | null;
    at: string | null;
};
type Task = {
    task: string;
    module: string | null;
    expression: string | null;
    status: 'running' | 'succeeded' | 'failed' | null;
    at: string | null;
    duration_ms: number | null;
    message: string | null;
    failures: number;
    next: string | null;
};
type Props = {
    canOperateBackups: boolean;
    backups: {
        latest: { file: string; at: string; size: number; sha256: string | null } | null;
        count: number;
        encryption: boolean;
        maxAgeHours: number;
        runs: Run[];
        pending: boolean;
        lastRestoreTest: string | null;
        restoreTestDays: number;
    };
    tasks: Task[];
    release: {
        commit: string | null;
        environment: string;
        laravel: string;
        php: string;
        scheduler: string | null;
        deployments: { id: number; commit: string; source: string; status: string; actor: string | null; notes: string | null; at: string | null }[];
    };
    maintenance: { status: string; label: string; reason: string | null; modules: { key: string; name: string }[] };
};

const base = '/app/dashboard/platform';
const kinds = { backup: 'Sauvegarde', check: 'Vérification', restore_test: 'Test de restauration' } as const;
const triggers: Record<string, string> = { schedule: 'planifiée', console: 'console', cli: 'serveur', deploy: 'déploiement', report: 'rapport' };
const statuses = {
    queued: ['neutral', 'En attente'],
    running: ['info', 'En cours'],
    succeeded: ['success', 'Réussie'],
    failed: ['danger', 'Échec'],
} as const;
const ageOf = (iso: string | null) => (iso ? Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000) : null);
const megabytes = (bytes: number | null) => (bytes === null ? '—' : `${(bytes / 1048576).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} Mo`);
const seconds = (ms: number | null) =>
    ms === null ? '—' : ms < 1000 ? `${ms} ms` : `${(ms / 1000).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} s`;

function RequestForm({ kind, label, disabled }: { kind: 'backup' | 'check'; label: string; disabled: boolean }) {
    const form = useForm({ kind, reason: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`${base}/backups`, { preserveScroll: true, onSuccess: () => form.reset('reason') });
    };
    return (
        <form className="pf-inline-form" onSubmit={submit}>
            <Field label={`Motif — ${label.toLowerCase()}`} error={form.errors.reason ?? errors.backup} required>
                <input
                    className="ds-input"
                    required
                    minLength={8}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </Field>
            <Button type="submit" variant={kind === 'backup' ? 'primary' : 'secondary'} loading={form.processing} disabled={disabled}>
                {label}
            </Button>
        </form>
    );
}

function RestoreTestForm({ onDone }: { onDone: () => void }) {
    const form = useForm({ file: '', succeeded: '1', tables: '', notes: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, succeeded: data.succeeded === '1', tables: data.tables === '' ? null : Number(data.tables) }));
        form.post(`${base}/backups/restore-tests`, { preserveScroll: true, onSuccess: onDone });
    };
    return (
        <form className="pf-form" onSubmit={submit}>
            <div className="pf-form__row">
                <Field label="Archive testée" error={form.errors.file} required>
                    <input
                        className="ds-input"
                        required
                        placeholder="usk-20261212-020000-ab12cd.tar.uskbk"
                        value={form.data.file}
                        onChange={(e) => form.setData('file', e.target.value)}
                    />
                </Field>
                <Field label="Résultat" error={form.errors.succeeded} required>
                    <select className="ds-input" value={form.data.succeeded} onChange={(e) => form.setData('succeeded', e.target.value)}>
                        <option value="1">Restauration réussie</option>
                        <option value="0">Restauration en échec</option>
                    </select>
                </Field>
                <Field label="Tables restaurées" error={form.errors.tables}>
                    <input
                        className="ds-input"
                        type="number"
                        min={0}
                        value={form.data.tables}
                        onChange={(e) => form.setData('tables', e.target.value)}
                    />
                </Field>
            </div>
            <Field label="Compte rendu (machine, commandes, contrôles)" error={form.errors.notes} required>
                <textarea
                    className="ds-input"
                    required
                    minLength={8}
                    maxLength={2000}
                    rows={3}
                    value={form.data.notes}
                    onChange={(e) => form.setData('notes', e.target.value)}
                />
            </Field>
            <div className="pf-module__actions">
                <Button type="submit" variant="primary" loading={form.processing}>
                    Consigner le test
                </Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Annuler
                </Button>
            </div>
        </form>
    );
}

export default function Operations({ canOperateBackups, backups, tasks, release, maintenance }: Props) {
    const cache = useForm({ reason: '' });
    const [reporting, setReporting] = useState(false);
    const runs = usePagedList(backups.runs, 8);
    const taskPages = usePagedList(tasks, 10);
    const deployments = usePagedList(release.deployments, 5);
    const latestAge = ageOf(backups.latest?.at ?? null);
    const restoreAge = ageOf(backups.lastRestoreTest);
    const restoreDue = restoreAge === null || restoreAge > backups.restoreTestDays * 86400;

    return (
        <PlatformPage
            title="Opérations"
            description="Sauvegardes, tâches planifiées, version déployée et maintenance. Aucune commande système n’est lancée depuis le navigateur : les demandes sont exécutées par le planificateur et chacune est enregistrée avec son motif."
        >
            <PlatformSection
                icon={<Archive size={20} />}
                title="Sauvegardes"
                description="Base et fichiers, chiffrés par clé publique ; la clé secrète reste hors du serveur."
            >
                {!backups.encryption && (
                    <Alert tone="warning" title="Sauvegardes non chiffrées">
                        BACKUP_PUBLIC_KEY est absente : acceptable en développement seulement (php artisan usk:backup-keygen).
                    </Alert>
                )}
                {restoreDue && (
                    <Alert tone="warning" title="Test de restauration à faire">
                        {backups.lastRestoreTest
                            ? `Dernier test réussi ${formatAge(restoreAge)} : un test par trimestre au moins.`
                            : 'Aucun test de restauration consigné : une sauvegarde jamais restaurée n’est pas une sauvegarde.'}{' '}
                        Il se fait sur la machine distante qui détient la clé secrète (usk:backup-open puis usk:restore), puis se consigne ici.
                    </Alert>
                )}
                <dl className="pf-stats">
                    <div className={latestAge === null || latestAge > backups.maxAgeHours * 3600 ? 'pf-metric pf-metric--stale' : 'pf-metric'}>
                        <dt>Dernière sauvegarde</dt>
                        <dd className="pf-stats__text">{backups.latest ? formatAge(latestAge) : 'Aucune'}</dd>
                        <small className="ds-muted">
                            {backups.latest ? `${backups.latest.file} · ${megabytes(backups.latest.size)}` : `Limite : ${backups.maxAgeHours} h`}
                        </small>
                    </div>
                    <div className="pf-metric">
                        <dt>Empreinte SHA-256</dt>
                        <dd className="pf-stats__text">
                            <code title={backups.latest?.sha256 ?? undefined}>
                                {backups.latest?.sha256 ? `${backups.latest.sha256.slice(0, 16)}…` : '—'}
                            </code>
                        </dd>
                        <small className="ds-muted">Contrôlée par la vérification et par la machine distante</small>
                    </div>
                    <div className="pf-metric">
                        <dt>Archives sur le serveur</dt>
                        <dd className="pf-stats__text">{backups.count}</dd>
                        <small className="ds-muted">{backups.encryption ? 'Chiffrées' : 'Non chiffrées'}</small>
                    </div>
                    <div className="pf-metric">
                        <dt>Dernier test de restauration</dt>
                        <dd className="pf-stats__text">{backups.lastRestoreTest ? platformDate(backups.lastRestoreTest) : 'Jamais'}</dd>
                        <small className="ds-muted">Fait hors du serveur, consigné ici</small>
                    </div>
                </dl>

                {canOperateBackups && (
                    <div className="pf-grid">
                        <RequestForm kind="backup" label="Lancer une sauvegarde" disabled={backups.pending} />
                        <RequestForm kind="check" label="Vérifier la dernière sauvegarde" disabled={backups.pending} />
                    </div>
                )}
                {backups.pending && (
                    <p className="pf-inline-form__note">Une demande est en attente ou en cours : le planificateur la traite à la minute suivante.</p>
                )}
                {canOperateBackups &&
                    (reporting ? (
                        <RestoreTestForm onDone={() => setReporting(false)} />
                    ) : (
                        <div className="pf-module__actions pf-spaced">
                            <Button variant="secondary" onClick={() => setReporting(true)}>
                                Consigner un test de restauration
                            </Button>
                        </div>
                    ))}

                {backups.runs.length === 0 ? (
                    <p className="pf-empty">Aucune exécution enregistrée pour l’instant.</p>
                ) : (
                    <>
                        <div className="ds-table-wrap">
                            <table className="ds-table pf-journal">
                                <caption>Historique</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Opération</th>
                                        <th scope="col">État</th>
                                        <th scope="col">Archive</th>
                                        <th scope="col">Détail</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {runs.visible.map((run) => (
                                        <tr key={run.id}>
                                            <td>{platformDate(run.at)}</td>
                                            <td>
                                                {kinds[run.kind]}
                                                <small className="ds-muted pf-journal__device">
                                                    {triggers[run.trigger] ?? run.trigger}
                                                    {run.by ? ` · ${run.by}` : ''}
                                                </small>
                                            </td>
                                            <td>
                                                <span className={`ds-badge ds-badge--${statuses[run.status][0]}`}>{statuses[run.status][1]}</span>
                                                <small className="ds-muted pf-journal__device">{seconds(run.duration_ms)}</small>
                                            </td>
                                            <td>
                                                {run.file ? <code>{run.file}</code> : '—'}
                                                {run.size !== null && <small className="ds-muted pf-journal__device">{megabytes(run.size)}</small>}
                                            </td>
                                            <td>
                                                {run.tables !== null &&
                                                    `${run.tables} tables${run.files !== null ? `, ${run.files} fichiers` : ''}${run.engine ? ` (${run.engine})` : ''}. `}
                                                {run.message ?? run.reason ?? ''}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {runs.pager}
                    </>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<CalendarClock size={20} />}
                title="Tâches planifiées"
                description={`Dernière exécution de chaque tâche et échecs sur 7 jours. Planificateur : ${release.scheduler ? `dernier signal ${formatAge(ageOf(release.scheduler))}` : 'aucun signal'}.`}
            >
                <div className="ds-table-wrap">
                    <table className="ds-table pf-journal">
                        <thead>
                            <tr>
                                <th scope="col">Tâche</th>
                                <th scope="col">Dernière exécution</th>
                                <th scope="col">État</th>
                                <th scope="col">Échecs (7 j)</th>
                                <th scope="col">Prochaine</th>
                            </tr>
                        </thead>
                        <tbody>
                            {taskPages.visible.map((task) => (
                                <tr key={task.task}>
                                    <td>
                                        <code>{task.task}</code>
                                        <small className="ds-muted pf-journal__device">
                                            {task.module ?? 'Hors catalogue'}
                                            {task.expression ? ` · ${task.expression}` : ''}
                                        </small>
                                    </td>
                                    <td>{task.at ? platformDate(task.at) : 'Jamais exécutée'}</td>
                                    <td>
                                        {task.status ? (
                                            <span
                                                className={`ds-badge ds-badge--${statuses[task.status === 'running' ? 'running' : task.status][0]}`}
                                            >
                                                {task.status === 'succeeded' ? 'Réussie' : task.status === 'failed' ? 'Échec' : 'En cours'}
                                            </span>
                                        ) : (
                                            '—'
                                        )}
                                        <small className="ds-muted pf-journal__device">{task.message ?? seconds(task.duration_ms)}</small>
                                    </td>
                                    <td className={task.failures ? 'pf-strong' : undefined}>{task.failures}</td>
                                    <td>{task.next ? platformDate(task.next) : '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {taskPages.pager}
            </PlatformSection>

            <PlatformSection
                icon={<GitCommitHorizontal size={20} />}
                title="Version et déploiements"
                description={`Environnement ${release.environment} · Laravel ${release.laravel} · PHP ${release.php}.`}
            >
                <dl className="pf-stats">
                    <div className="pf-metric">
                        <dt>Version en service</dt>
                        <dd className="pf-stats__text">
                            <code>{release.commit ? release.commit.slice(0, 12) : 'Inconnue'}</code>
                        </dd>
                        <small className="ds-muted">{release.commit ? 'Dossier de la release' : 'Hors déploiement automatisé'}</small>
                    </div>
                </dl>
                {release.deployments.length === 0 ? (
                    <p className="pf-empty">Aucun déploiement inscrit : le prochain déploiement automatique s’inscrira ici.</p>
                ) : (
                    <>
                        <ul className="pf-logs">
                            {deployments.visible.map((deployment) => (
                                <li key={deployment.id}>
                                    <span className={`ds-badge ds-badge--${deployment.status === 'succeeded' ? 'success' : 'danger'}`}>
                                        {deployment.status === 'succeeded' ? 'Déployé' : 'Annulé, version précédente rétablie'}
                                    </span>
                                    <time>{platformDate(deployment.at)}</time>
                                    <code>
                                        {deployment.commit.slice(0, 12)} · {deployment.source === 'ci' ? 'GitHub Actions' : 'manuel'}
                                        {deployment.actor ? ` · ${deployment.actor}` : ''}
                                    </code>
                                </li>
                            ))}
                        </ul>
                        {deployments.pager}
                    </>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<Wrench size={20} />}
                title="Maintenance"
                description="Mise en maintenance de l’établissement ou d’un module, sans arrêt du serveur."
            >
                <dl className="pf-stats">
                    <div className="pf-metric">
                        <dt>Établissement</dt>
                        <dd className="pf-stats__text">
                            <span className={`ds-badge ds-badge--${maintenance.status === 'active' ? 'success' : 'warning'}`}>
                                {maintenance.label}
                            </span>
                        </dd>
                        {maintenance.reason && <small className="ds-muted">{maintenance.reason}</small>}
                    </div>
                    <div className="pf-metric">
                        <dt>Modules en maintenance</dt>
                        <dd className="pf-stats__text">
                            {maintenance.modules.length ? maintenance.modules.map((module) => module.name).join(', ') : 'Aucun'}
                        </dd>
                    </div>
                </dl>
                <div className="pf-module__actions">
                    <Link className="ds-link" href={`${base}/institution`}>
                        Changer le statut de l’établissement
                    </Link>
                    <Link className="ds-link" href={`${base}/modules`}>
                        Mettre un module en maintenance
                    </Link>
                </div>
            </PlatformSection>

            <PlatformSection
                icon={<ShieldCheck size={20} />}
                title="Droits d’accès"
                description="À faire après une mise à jour des fonctions ou des permissions, si un compte ne voit pas ce qu’il devrait voir."
            >
                <form
                    className="pf-form pf-form--narrow"
                    onSubmit={(event) => {
                        event.preventDefault();
                        cache.post(`${base}/permission-cache`, { preserveScroll: true, onSuccess: () => cache.reset() });
                    }}
                >
                    <Field label="Motif" error={cache.errors.reason} required>
                        <input
                            className="ds-input"
                            required
                            minLength={8}
                            value={cache.data.reason}
                            onChange={(e) => cache.setData('reason', e.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant="secondary" loading={cache.processing}>
                        <RefreshCw size={16} aria-hidden="true" /> Recharger les droits
                    </Button>
                </form>
            </PlatformSection>
        </PlatformPage>
    );
}
