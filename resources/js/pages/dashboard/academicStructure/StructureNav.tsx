import { Link } from '@inertiajs/react';
import { BookOpen, Building2, CalendarRange, ChevronRight, Layers3, Network } from 'lucide-react';
import '../../../../css/dashboard/academic-structure.css';

type Tab = 'institution' | 'programs' | 'curriculum';
type Current = Tab | 'faculties' | 'years';

/**
 * Navigation commune de la structure académique : chaque entité est atteignable depuis toutes les vues,
 * dans l'ordre de la hiérarchie (établissement → facultés et départements → programmes et niveaux → maquettes),
 * avec les années académiques en accès direct. Aucune donnée n'est dupliquée : chaque lien ouvre l'écran existant.
 */
export default function StructureNav({
    current,
    onTab,
    canViewInstitution = true,
}: {
    current: Current;
    /** Présent sur la page Structure : les onglets changent sans rechargement. Ailleurs, ce sont des liens. */
    onTab?: (tab: Tab) => void;
    canViewInstitution?: boolean;
}) {
    const tabButton = (id: Tab, label: string, Icon: typeof Building2) => (
        <li>
            {onTab ? (
                <button type="button" aria-current={current === id ? 'page' : undefined} onClick={() => onTab(id)}>
                    <Icon size={17} aria-hidden="true" />
                    {label}
                </button>
            ) : (
                <Link href={route('dashboard.admin.academic-structure.index', { tab: id })} aria-current={current === id ? 'page' : undefined}>
                    <Icon size={17} aria-hidden="true" />
                    {label}
                </Link>
            )}
        </li>
    );

    return (
        <nav className="as-structure-nav" aria-label="Structure académique">
            <ul>
                {canViewInstitution && tabButton('institution', 'Établissement', Building2)}
                <li>
                    <Link href={route('dashboard.admin.faculties.index')} aria-current={current === 'faculties' ? 'page' : undefined}>
                        <Network size={17} aria-hidden="true" />
                        Facultés et départements
                    </Link>
                </li>
                {tabButton('programs', 'Programmes et niveaux', Layers3)}
                {tabButton('curriculum', 'Maquettes', BookOpen)}
                <li>
                    <Link href={route('dashboard.admin.academic-years.index')} aria-current={current === 'years' ? 'page' : undefined}>
                        <CalendarRange size={17} aria-hidden="true" />
                        Années académiques
                    </Link>
                </li>
            </ul>
            <p className="as-hierarchy" aria-label="Hiérarchie académique">
                {['Établissement', 'Faculté', 'Département', 'Programme', 'Niveau', 'Promotion', 'Groupe'].map((step, index) => (
                    <span key={step}>
                        {index > 0 && <ChevronRight size={13} aria-hidden="true" />}
                        {step}
                    </span>
                ))}
            </p>
        </nav>
    );
}
