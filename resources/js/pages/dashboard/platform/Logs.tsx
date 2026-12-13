import { usePagedList } from '@/components/design/ListPager';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link } from '@inertiajs/react';
import { FileWarning } from 'lucide-react';
import { levelLabels, levelTone, type LogEntry, type LogLevel } from './types';

export default function Logs({ logs, logLevel }: { logs: LogEntry[]; logLevel: LogLevel }) {
    const errors = logs.filter((entry) => entry.level === 'error').length;
    return (
        <PlatformPage
            title="Journal technique"
            description="Les 60 dernières entrées du journal de l’application, les plus récentes en premier. Lecture seule."
        >
            <PlatformSection
                icon={<FileWarning size={20} />}
                title="Entrées du journal"
                description={errors ? `${errors} erreur(s) dans les entrées affichées.` : 'Aucune erreur dans les entrées affichées.'}
            >
                <nav className="ds-tabs pf-tabs" aria-label="Filtrer le journal">
                    {(Object.keys(levelLabels) as LogLevel[]).map((key) => (
                        <Link
                            key={key}
                            href={`/app/dashboard/platform/logs?level=${key}`}
                            preserveScroll
                            aria-current={logLevel === key ? 'page' : undefined}
                        >
                            {levelLabels[key]}
                        </Link>
                    ))}
                </nav>
                <LogList logs={logs} empty={`Aucune entrée${logLevel !== 'all' ? ' de ce type' : ''} dans le journal.`} />
            </PlatformSection>
        </PlatformPage>
    );
}

export function LogList({ logs, empty }: { logs: LogEntry[]; empty: string }) {
    const { visible, pager } = usePagedList(logs, 15);
    return logs.length ? (
        <>
            <ol className="pf-logs">
                {visible.map((entry, index) => (
                    <li key={`${entry.at}-${index}`}>
                        <span className={`ds-badge ds-badge--${levelTone[entry.level]}`}>{levelLabels[entry.level]}</span>
                        <time>{platformDate(entry.at)}</time>
                        <code>{entry.message}</code>
                    </li>
                ))}
            </ol>
            {pager}
        </>
    ) : (
        <p className="pf-empty">{empty}</p>
    );
}
