import Alert from '@/components/design/Alert';
import { PlatformPage, PlatformSection } from '@/components/platform/PlatformPage';
import { Link } from '@inertiajs/react';
import { Activity, BellRing, Cpu, Database, Layers } from 'lucide-react';
import type { ReactNode } from 'react';

type Period = '1h' | '24h' | '7d' | '30d';
type Sample = { value: number; at: string; age: number; stale: boolean; meta: Record<string, unknown> | null };
type Heartbeat = { at: string | null; age: number | null };
type RouteRow = { route: string; count: number; ms: number };
type Rule = { id: string; title: string; severity: 'warning' | 'critical'; threshold: string; state: 'ok' | 'alert' | 'unknown'; message: string };
type Props = {
    enabled: boolean;
    period: Period;
    staleMinutes: number;
    latest: Partial<Record<string, Sample>>;
    live: {
        database: { up: boolean; latency_ms: number | null; driver: string };
        queue: { pending: number; failed: number; oldest_s: number | null; connection: string } | null;
        scheduler: Heartbeat;
        worker: Heartbeat;
        collector: Heartbeat;
        sessions: number | null;
    };
    traffic: {
        requests: number;
        client_errors: number;
        server_errors: number;
        error_rate: number;
        avg_ms: number | null;
        p95_ms: number | null;
        p99_ms: number | null;
        exceptions: number;
        top: RouteRow[];
        slow: RouteRow[];
        classes: { class: string; count: number }[];
    } | null;
    series: Record<string, [number, number][]>;
    rules: Rule[];
};

const base = '/app/dashboard/platform/monitoring';
const periods: Record<Period, string> = { '1h': '1 heure', '24h': '24 heures', '7d': '7 jours', '30d': '30 jours' };
const steps: Record<Period, number> = { '1h': 60_000, '24h': 60_000, '7d': 3_600_000, '30d': 3_600_000 };
const number = (value: number, digits = 0) => value.toLocaleString('fr-FR', { maximumFractionDigits: digits });

export function formatAge(seconds: number | null): string {
    if (seconds === null) return 'jamais';
    if (seconds < 90) return 'à l’instant';
    if (seconds < 3600) return `il y a ${Math.round(seconds / 60)} min`;
    if (seconds < 172800) return `il y a ${Math.round(seconds / 3600)} h`;
    return `il y a ${Math.round(seconds / 86400)} j`;
}

/** Carte d'une mesure : valeur, nature (temps réel, dernière minute, période) et fraîcheur ; absente = « Indisponible ». */
function Metric({
    label,
    value,
    nature,
    age,
    stale,
    hint,
}: {
    label: string;
    value: ReactNode | null;
    nature: string;
    age?: number | null;
    stale?: boolean;
    hint?: ReactNode;
}) {
    const missing = value === null || value === undefined;
    return (
        <div className={`pf-metric${stale ? 'pf-metric--stale' : ''}`}>
            <dt>{label}</dt>
            <dd>{missing ? <span className="pf-metric__missing">Indisponible</span> : value}</dd>
            <small className="ds-muted">
                {nature}
                {age !== undefined && !missing ? ` · ${formatAge(age)}` : ''}
                {stale ? ' · mesure ancienne' : ''}
            </small>
            {hint && <small className="ds-muted">{hint}</small>}
        </div>
    );
}

/** Courbe compacte ; un intervalle sans mesure laisse un trou (jamais un zéro). */
function Sparkline({
    label,
    points,
    step,
    unit = '',
    digits = 0,
}: {
    label: string;
    points: [number, number][];
    step: number;
    unit?: string;
    digits?: number;
}) {
    if (points.length === 0) {
        return (
            <figure className="pf-spark">
                <figcaption>{label}</figcaption>
                <p className="pf-empty">Aucune mesure sur la période.</p>
            </figure>
        );
    }
    const width = 320;
    const height = 72;
    const xs = points.map((p) => p[0]);
    const ys = points.map((p) => p[1]);
    const [x0, x1] = [Math.min(...xs), Math.max(...xs)];
    const top = Math.max(...ys, 0) || 1;
    const x = (t: number) => (x1 === x0 ? width / 2 : ((t - x0) / (x1 - x0)) * width);
    const y = (v: number) => height - 4 - (v / top) * (height - 8);
    let d = '';
    points.forEach(([t, v], i) => {
        const gap = i === 0 || t - points[i - 1][0] > step * 1.5;
        d += `${gap ? 'M' : 'L'}${x(t).toFixed(1)},${y(v).toFixed(1)} `;
    });
    const last = points[points.length - 1][1];
    return (
        <figure className="pf-spark">
            <figcaption>
                {label}
                <strong>
                    {number(last, digits)}
                    {unit}
                </strong>
            </figcaption>
            <svg
                viewBox={`0 0 ${width} ${height}`}
                preserveAspectRatio="none"
                role="img"
                aria-label={`${label} : dernière valeur ${number(last, digits)}${unit}, maximum ${number(top, digits)}${unit}`}
            >
                <line x1="0" x2={width} y1={height - 4} y2={height - 4} className="pf-spark__axis" />
                <path d={d} className="pf-spark__line" vectorEffect="non-scaling-stroke" />
            </svg>
            <small className="ds-muted">
                max {number(top, digits)}
                {unit} · {points.length} mesure(s)
            </small>
        </figure>
    );
}

function RouteTable({ caption, rows, sortBy }: { caption: string; rows: RouteRow[]; sortBy: 'count' | 'ms' }) {
    return (
        <div className="ds-table-wrap">
            <table className="ds-table pf-journal">
                <caption>{caption}</caption>
                <thead>
                    <tr>
                        <th scope="col">Route</th>
                        <th scope="col">Requêtes</th>
                        <th scope="col">Durée moyenne</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={3}>Aucune requête mesurée.</td>
                        </tr>
                    ) : (
                        rows.map((row) => (
                            <tr key={row.route}>
                                <td>
                                    <code>{row.route}</code>
                                </td>
                                <td className={sortBy === 'count' ? 'pf-strong' : undefined}>{number(row.count)}</td>
                                <td className={sortBy === 'ms' ? 'pf-strong' : undefined}>{number(row.ms, 1)} ms</td>
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}

const stateBadge = { ok: ['success', 'Normal'], alert: ['danger', 'En alerte'], unknown: ['neutral', 'Non mesuré'] } as const;

export default function Monitoring({ enabled, period, latest, live, traffic, series, rules }: Props) {
    const step = steps[period];
    const sample = (metric: string) => latest[metric];
    const load = sample('system.load1');
    const memory = sample('system.memory_pct');
    const disk = sample('system.disk_pct');
    const cores = load?.meta && typeof load.meta.cores === 'number' ? load.meta.cores : null;
    const alerting = rules.filter((rule) => rule.state === 'alert');

    return (
        <PlatformPage
            title="Monitoring"
            description="État du serveur, de l’application, de la base et des files. Chaque mesure indique sa nature et sa fraîcheur ; une mesure absente s’affiche « Indisponible », jamais zéro."
        >
            {!enabled && (
                <Alert tone="warning" title="Collecte désactivée">
                    OPERATIONS_METRICS=false : seules les valeurs lues en temps réel sont à jour.
                </Alert>
            )}
            {alerting.length > 0 && (
                <Alert tone="danger" title={`${alerting.length} règle(s) en alerte`} role="alert">
                    {alerting.map((rule) => rule.title).join(' · ')}. Chaque alerte ouvre un incident dans le Centre de sécurité.
                </Alert>
            )}

            <nav className="ds-tabs pf-tabs" aria-label="Période">
                {(Object.keys(periods) as Period[]).map((key) => (
                    <Link key={key} href={base} data={{ period: key }} preserveScroll aria-current={period === key ? 'page' : undefined}>
                        {periods[key]}
                    </Link>
                ))}
            </nav>

            <PlatformSection
                icon={<BellRing size={20} />}
                title="Règles d’alerte"
                description="Évaluées chaque minute. Une règle en alerte ouvre un incident et prévient l’équipe ; il se résout seul au retour à la normale."
            >
                <ul className="pf-rules">
                    {rules.map((rule) => (
                        <li key={rule.id}>
                            <span className={`ds-badge ds-badge--${stateBadge[rule.state][0]}`}>{stateBadge[rule.state][1]}</span>
                            <div>
                                <strong>{rule.title}</strong>
                                <small className="ds-muted">
                                    Seuil : {rule.threshold} · {rule.severity === 'critical' ? 'critique' : 'avertissement'}
                                </small>
                            </div>
                            <span className="ds-muted">{rule.message}</span>
                        </li>
                    ))}
                </ul>
            </PlatformSection>

            <PlatformSection icon={<Cpu size={20} />} title="Système" description="Relevé chaque minute sur le serveur.">
                <dl className="pf-stats">
                    <Metric
                        label="Charge (1 min)"
                        value={load ? number(load.value, 2) : null}
                        nature="Dernière minute"
                        age={load?.age}
                        stale={load?.stale}
                        hint={cores ? `${cores} cœur(s) : saturé au-delà de ${cores}` : undefined}
                    />
                    <Metric
                        label="Mémoire utilisée"
                        value={memory ? `${number(memory.value, 1)} %` : null}
                        nature="Dernière minute"
                        age={memory?.age}
                        stale={memory?.stale}
                        hint={
                            memory?.meta
                                ? `${number(Number(memory.meta.available_mb))} Mo libres sur ${number(Number(memory.meta.total_mb))} Mo`
                                : 'Disponible sur le serveur Linux'
                        }
                    />
                    <Metric
                        label="Disque utilisé"
                        value={disk ? `${number(disk.value, 1)} %` : null}
                        nature="Dernière minute"
                        age={disk?.age}
                        stale={disk?.stale}
                        hint={
                            disk?.meta
                                ? `${number(Number(disk.meta.free_gb), 1)} Go libres sur ${number(Number(disk.meta.total_gb), 1)} Go`
                                : undefined
                        }
                    />
                </dl>
                <div className="pf-sparks">
                    <Sparkline label="Charge" points={series['system.load1'] ?? []} step={step} digits={2} />
                    <Sparkline label="Mémoire" points={series['system.memory_pct'] ?? []} step={step} unit=" %" digits={1} />
                    <Sparkline label="Disque" points={series['system.disk_pct'] ?? []} step={step} unit=" %" digits={1} />
                </div>
            </PlatformSection>

            <PlatformSection icon={<Activity size={20} />} title="Application" description={`Requêtes HTTP et exceptions sur ${periods[period]}.`}>
                {traffic === null ? (
                    <p className="pf-empty">Aucune mesure des requêtes sur la période : la collecte minute ne tourne pas, ou vient de démarrer.</p>
                ) : (
                    <>
                        <dl className="pf-stats">
                            <Metric label="Requêtes" value={number(traffic.requests)} nature="Période" />
                            <Metric
                                label="Erreurs serveur (5xx)"
                                value={`${number(traffic.server_errors)} · ${number(traffic.error_rate, 2)} %`}
                                nature="Période"
                            />
                            <Metric label="Erreurs client (4xx)" value={number(traffic.client_errors)} nature="Période" />
                            <Metric
                                label="Durée moyenne"
                                value={traffic.avg_ms === null ? null : `${number(traffic.avg_ms, 1)} ms`}
                                nature="Période"
                            />
                            <Metric
                                label="P95 (pire minute)"
                                value={traffic.p95_ms === null ? null : `${number(traffic.p95_ms)} ms`}
                                nature="Période"
                            />
                            <Metric
                                label="P99 (pire minute)"
                                value={traffic.p99_ms === null ? null : `${number(traffic.p99_ms)} ms`}
                                nature="Période"
                            />
                            <Metric label="Exceptions" value={number(traffic.exceptions)} nature="Période" />
                        </dl>
                        <div className="pf-sparks">
                            <Sparkline
                                label={step === 60_000 ? 'Requêtes par minute' : 'Requêtes par heure'}
                                points={series['http.requests'] ?? []}
                                step={step}
                            />
                            <Sparkline label="Erreurs 5xx" points={series['http.5xx'] ?? []} step={step} />
                            <Sparkline label="P95" points={series['http.p95_ms'] ?? []} step={step} unit=" ms" />
                        </div>
                        <div className="pf-grid">
                            <RouteTable caption="Routes les plus sollicitées" rows={traffic.top} sortBy="count" />
                            <RouteTable caption="Routes les plus lentes" rows={traffic.slow} sortBy="ms" />
                        </div>
                        {traffic.classes.length > 0 && (
                            <ul className="pf-logs">
                                {traffic.classes.map((row) => (
                                    <li key={row.class}>
                                        <span className="ds-badge ds-badge--danger">{number(row.count)}</span>
                                        <code>{row.class}</code>
                                        <span />
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="pf-inline-form__note">
                            Routes et exceptions : détail conservé 48 heures. Le journal technique donne le message de chaque erreur.
                        </p>
                    </>
                )}
            </PlatformSection>

            <PlatformSection icon={<Database size={20} />} title="Base de données" description={`Pilote ${live.database.driver}.`}>
                <dl className="pf-stats">
                    <Metric label="État" value={live.database.up ? 'Disponible' : 'Inaccessible'} nature="Temps réel" />
                    <Metric
                        label="Latence (select 1)"
                        value={live.database.latency_ms === null ? null : `${number(live.database.latency_ms, 2)} ms`}
                        nature="Temps réel"
                    />
                    <Metric
                        label="Taille"
                        value={sample('db.size_mb') ? `${number(sample('db.size_mb')!.value, 1)} Mo` : null}
                        nature="Dernière minute"
                        age={sample('db.size_mb')?.age}
                        stale={sample('db.size_mb')?.stale}
                    />
                    <Metric
                        label="Connexions actives"
                        value={sample('db.connections') ? number(sample('db.connections')!.value) : null}
                        nature="Dernière minute"
                        age={sample('db.connections')?.age}
                        hint={live.database.driver !== 'pgsql' ? 'Mesurée sur PostgreSQL' : undefined}
                    />
                    <Metric
                        label="Verrous en attente"
                        value={sample('db.locks_waiting') ? number(sample('db.locks_waiting')!.value) : null}
                        nature="Dernière minute"
                        age={sample('db.locks_waiting')?.age}
                        hint={live.database.driver !== 'pgsql' ? 'Mesurés sur PostgreSQL' : undefined}
                    />
                </dl>
                <div className="pf-sparks">
                    <Sparkline label="Latence" points={series['db.latency_ms'] ?? []} step={step} unit=" ms" digits={2} />
                </div>
            </PlatformSection>

            <PlatformSection icon={<Layers size={20} />} title="Files, planificateur et sessions" description="Lus à l’ouverture de la page.">
                <dl className="pf-stats">
                    <Metric
                        label="Tâches en attente"
                        value={live.queue ? number(live.queue.pending) : null}
                        nature="Temps réel"
                        hint={live.queue ? `File ${live.queue.connection}` : undefined}
                    />
                    <Metric label="Tâches en échec" value={live.queue ? number(live.queue.failed) : null} nature="Temps réel" />
                    <Metric
                        label="Plus ancienne en attente"
                        value={live.queue ? (live.queue.oldest_s === null ? 'Aucune' : formatAge(live.queue.oldest_s).replace('il y a ', '')) : null}
                        nature="Temps réel"
                    />
                    <Metric
                        label="Planificateur"
                        value={live.scheduler.age === null ? null : formatAge(live.scheduler.age)}
                        nature="Dernier signal"
                        stale={live.scheduler.age !== null && live.scheduler.age > 300}
                    />
                    <Metric
                        label="Worker de file"
                        value={live.worker.age === null ? null : formatAge(live.worker.age)}
                        nature="Dernier signal"
                        stale={live.worker.age !== null && live.worker.age > 300}
                    />
                    <Metric
                        label="Collecte des métriques"
                        value={live.collector.age === null ? null : formatAge(live.collector.age)}
                        nature="Dernière collecte"
                        stale={live.collector.age !== null && live.collector.age > 300}
                    />
                    <Metric label="Sessions actives (15 min)" value={live.sessions === null ? null : number(live.sessions)} nature="Temps réel" />
                </dl>
                <div className="pf-sparks">
                    <Sparkline label="Tâches en attente" points={series['queue.pending'] ?? []} step={step} />
                    <Sparkline label="Sessions actives" points={series['sessions.active'] ?? []} step={step} />
                </div>
            </PlatformSection>
        </PlatformPage>
    );
}
