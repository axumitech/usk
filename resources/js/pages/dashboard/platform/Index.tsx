import { Button } from '@/components/design/Button';
import { visiblePlatformSections } from '@/components/platform/platformNavigation';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link, router, usePage } from '@inertiajs/react';
import { Activity, FileWarning, RefreshCw } from 'lucide-react';
import { LogList } from './Logs';
import type { ActivityRow, Institution, LogEntry, PlatformModule, Tone } from './types';

type Props = {
    institution: Institution | null;
    health: { label: string; value: string; tone: Tone }[];
    modules: PlatformModule[];
    logs: LogEntry[];
    activity: ActivityRow[];
};

const actionLabels: Record<string, string> = {
    academic_structure_university_saved: 'Établissement modifié',
    institutional_admin_granted: 'Administrateur désigné',
    institutional_admin_revoked: 'Administrateur retiré',
    platform_permission_cache_refreshed: 'Droits d’accès rechargés',
    platform_module_paused: 'Module mis en maintenance',
    platform_module_resumed: 'Module rouvert',
    platform_module_disabled: 'Module désactivé',
    platform_institution_status_changed: 'Statut de l’établissement modifié',
};
const readable = (action: string) => actionLabels[action] ?? action.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

export default function Overview({ institution, health, modules, logs, activity }: Props) {
    const permissions = usePage<{ auth: { user: { permissions: string[] } } }>().props.auth.user.permissions;
    const sections = visiblePlatformSections(permissions).filter((section) => section.id !== 'overview');
    const closed = modules.filter((module) => module.state !== 'enabled').length;

    return (
        <PlatformPage
            title="Vue d’ensemble"
            description={`Surveiller ${institution?.name ?? 'la plateforme'}, lire les journaux, fermer un module pendant une réparation. La gestion de l’université se fait avec le compte administrateur.`}
            actions={
                <Button variant="secondary" onClick={() => router.reload({ only: ['health', 'logs', 'activity', 'modules'] })}>
                    <RefreshCw size={16} aria-hidden="true" /> Actualiser
                </Button>
            }
        >
            <dl className="pf-health" aria-label="État de la plateforme">
                {health.map((item) => (
                    <div key={item.label} className={`pf-health__item is-${item.tone}`}>
                        <dt>{item.label}</dt>
                        <dd>{item.value}</dd>
                    </div>
                ))}
                <div className={`pf-health__item is-${closed ? 'warning' : 'success'}`}>
                    <dt>Modules fermés</dt>
                    <dd>
                        <Link href="/app/dashboard/platform/modules">{closed}</Link>
                    </dd>
                </div>
            </dl>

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
                            <Link className="ds-link" href="/app/dashboard/platform/logs">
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
                    description="Les 40 dernières actions enregistrées dans l’application, par qui et pourquoi."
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
                                {activity.map((row) => (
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
                </PlatformSection>
            </div>
        </PlatformPage>
    );
}
