import { Button } from '@/components/design/Button';
import { usePagedList } from '@/components/design/ListPager';
import { OverviewChart, type ChartData } from '@/components/platform/OverviewChart';
import { visiblePlatformSections } from '@/components/platform/platformNavigation';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link, router, usePage } from '@inertiajs/react';
import { Activity, BellRing, ChartLine, FileWarning, RefreshCw, Server } from 'lucide-react';
import { LogList } from './Logs';
import { readableAction as readable, type ActivityRow, type Institution, type LogEntry, type Tone } from './types';

type Period = '24h' | '7d' | '30d' | '90d';
type Source = { label: string; href: string; permission: string };
type Indicator = { key: string; label: string; value: string | null; detail: string | null; tone: Tone; source: string };
type ConsolidatedAlert = { severity: 'critical' | 'warning'; title: string; detail: string; source: string; since: string | null };
type Overview = {
    period: Period;
    at: string;
    since: string;
    unit: 'hour' | 'day';
    sources: Record<string, Source>;
    indicators: Indicator[];
    charts: { logins: ChartData | null; traffic: ChartData | null; activity: ChartData | null };
    alerts: ConsolidatedAlert[];
};
type Props = {
    institution: Institution | null;
    overview: Overview;
    health: { label: string; value: string; tone: Tone }[];
    logs: LogEntry[];
    activity: ActivityRow[];
};

const periods: Record<Period, string> = { '24h': '24 h', '7d': '7 jours', '30d': '30 jours', '90d': '90 jours' };
const base = '/app/dashboard/platform';

export default function Overview({ institution, overview, health, logs, activity }: Props) {
    const recent = usePagedList(activity, 8);
    const permissions = usePage<{ auth: { user: { permissions: string[] } } }>().props.auth.user.permissions;
    const sections = visiblePlatformSections(permissions).filter((section) => section.id !== 'overview');
    const read = new Date(overview.at).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    const source = (key: string) => {
        const entry = overview.sources[key];
        if (!entry) return null;
        return permissions.includes(entry.permission) ? (
            <Link className="ds-link" href={entry.href}>
                {entry.label}
            </Link>
        ) : (
            entry.label
        );
    };
    const critical = overview.alerts.filter((alert) => alert.severity === 'critical').length;

    return (
        <PlatformPage
            title="Vue d’ensemble"
            description={`Indicateurs, courbes et alertes de ${institution?.name ?? 'la plateforme'}. Chaque chiffre renvoie à l’écran qui le détaille ; une source illisible s’affiche « Indisponible », jamais zéro.`}
            actions={
                <Button variant="secondary" onClick={() => router.reload({ only: ['overview', 'health', 'logs', 'activity'] })}>
                    <RefreshCw size={16} aria-hidden="true" /> Actualiser
                </Button>
            }
        >
            <nav className="ds-tabs pf-tabs" aria-label="Période">
                {(Object.keys(periods) as Period[]).map((key) => (
                    <Link key={key} href={base} data={{ period: key }} preserveScroll aria-current={overview.period === key ? 'page' : undefined}>
                        {periods[key]}
                    </Link>
                ))}
            </nav>
            <p className="ds-muted pf-overview__read">
                Période du {platformDate(overview.since)} au {platformDate(overview.at)} · lu à {read}
            </p>

            <dl className="pf-kpis" aria-label="Indicateurs">
                {overview.indicators.map((indicator) => (
                    <div key={indicator.key} className={`pf-kpi is-${indicator.value === null ? 'neutral' : indicator.tone}`}>
                        <dt>{indicator.label}</dt>
                        <dd className={indicator.value === null ? 'pf-kpi__missing' : 'pf-kpi__value'}>{indicator.value ?? 'Indisponible'}</dd>
                        {indicator.detail && <dd className="ds-muted">{indicator.detail}</dd>}
                        <dd className="pf-kpi__source">
                            Source : {source(indicator.source)} · {read}
                        </dd>
                    </div>
                ))}
            </dl>

            <PlatformSection
                icon={<BellRing size={20} />}
                title="Alertes à traiter"
                description={
                    overview.alerts.length
                        ? `${overview.alerts.length} alerte(s), dont ${critical} critique(s). Chacune renvoie à l’écran où la traiter.`
                        : 'Règles de santé, incidents ouverts, établissement, modules, comptes de secours et sauvegardes.'
                }
            >
                {overview.alerts.length === 0 ? (
                    <p className="pf-empty">Aucune alerte : tout est normal ou non mesuré.</p>
                ) : (
                    <ul className="pf-rules" role={critical ? 'alert' : undefined}>
                        {overview.alerts.map((alert, index) => (
                            <li key={`${alert.source}-${index}`}>
                                <span className={`ds-badge ds-badge--${alert.severity === 'critical' ? 'danger' : 'warning'}`}>
                                    {alert.severity === 'critical' ? 'Critique' : 'Attention'}
                                </span>
                                <div>
                                    <strong>{alert.title}</strong>
                                    <small className="ds-muted">
                                        {source(alert.source)}
                                        {alert.since ? ` · depuis le ${platformDate(alert.since)}` : ''}
                                    </small>
                                </div>
                                <span className="ds-muted">{alert.detail}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<ChartLine size={20} />}
                title="Évolution sur la période"
                description={`Regroupement par ${overview.unit === 'hour' ? 'heure' : 'jour'}. Survolez une courbe pour lire une valeur ; « Voir les données » donne le tableau.`}
            >
                <div className="pf-charts">
                    <OverviewChart
                        title="Connexions"
                        unit={overview.unit}
                        data={overview.charts.logins}
                        series={[
                            { key: 'succeeded', label: 'Réussies' },
                            { key: 'failed', label: 'Échouées' },
                        ]}
                    />
                    <OverviewChart
                        title="Requêtes servies"
                        unit={overview.unit}
                        data={overview.charts.traffic}
                        unavailable="la collecte des métriques n’a rien enregistré sur la période."
                        series={[
                            { key: 'requests', label: 'Requêtes' },
                            { key: 'errors', label: 'Erreurs 5xx' },
                        ]}
                    />
                    <OverviewChart
                        title="Actions administratives"
                        unit={overview.unit}
                        data={overview.charts.activity}
                        series={[
                            { key: 'platform', label: 'Console' },
                            { key: 'other', label: 'Application' },
                        ]}
                    />
                </div>
                <p className="ds-muted pf-spaced">
                    Sources : {source('security')} (connexions), {source('monitoring')} (requêtes), journal d’audit (actions) · lu à {read}
                </p>
            </PlatformSection>

            <PlatformSection icon={<Server size={20} />} title="Environnement" description="Lu en direct à l’ouverture de la page.">
                <dl className="pf-health" aria-label="État de la plateforme">
                    {health.map((item) => (
                        <div key={item.label} className={`pf-health__item is-${item.tone}`}>
                            <dt>{item.label}</dt>
                            <dd>{item.value}</dd>
                        </div>
                    ))}
                </dl>
            </PlatformSection>

            <nav className="pf-shortcuts" aria-label="Sections de la console">
                {sections.map((section) => (
                    <Link key={section.id} href={section.href} className="pf-shortcut">
                        <section.icon size={20} aria-hidden="true" />
                        <span>
                            <strong>{section.label}</strong>
                            <span className="ds-muted">{section.description}</span>
                        </span>
                    </Link>
                ))}
            </nav>

            <div className="pf-grid">
                <PlatformSection
                    icon={<FileWarning size={20} />}
                    title="Dernières erreurs"
                    description="Les 5 erreurs les plus récentes du journal technique."
                    actions={
                        permissions.includes('view platform monitoring') ? (
                            <Link className="ds-link" href={`${base}/logs`}>
                                Tout le journal
                            </Link>
                        ) : undefined
                    }
                >
                    <LogList logs={logs} empty="Aucune erreur récente dans le journal." />
                </PlatformSection>

                <PlatformSection
                    icon={<Activity size={20} />}
                    title="Activité récente"
                    description="Les 15 dernières actions enregistrées dans l’application, par qui et pourquoi."
                >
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
                                {recent.visible.map((row) => (
                                    <tr key={row.id} className={row.platform ? 'is-platform' : undefined}>
                                        <td>{platformDate(row.at)}</td>
                                        <td>{readable(row.action)}</td>
                                        <td>{row.actor}</td>
                                        <td className="ds-muted">{row.reason ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {recent.pager}
                </PlatformSection>
            </div>
        </PlatformPage>
    );
}
