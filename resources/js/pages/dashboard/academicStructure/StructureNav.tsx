import { Link } from '@inertiajs/react';
import { BookOpen, Building2, CalendarRange, Layers3, Network } from 'lucide-react';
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
    const tabButton = (id: Tab, step: number, label: string, Icon: typeof Building2) => (
        <li>
            {onTab ? (
                <button type="button" aria-current={current === id ? 'page' : undefined} onClick={() => onTab(id)}>
                    <span className="as-step" aria-label={`Étape ${step}`}>{step}</span>
                    <Icon size={17} aria-hidden="true" />
                    {label}
                </button>
            ) : (
                <Link href={route('dashboard.admin.academic-structure.index', { tab: id })} aria-current={current === id ? 'page' : undefined}>
                    <span className="as-step" aria-label={`Étape ${step}`}>{step}</span>
                    <Icon size={17} aria-hidden="true" />
                    {label}
                </Link>
            )}
        </li>
    );

    return (
        <nav className="as-structure-nav" aria-label="Structure académique">
            <ul>
                {canViewInstitution && tabButton('institution', 1, 'Établissement', Building2)}
                <li>
                    <Link href={route('dashboard.admin.faculties.index')} aria-current={current === 'faculties' ? 'page' : undefined}>
                        <span className="as-step" aria-label="Étape 2">2</span>
                        <Network size={17} aria-hidden="true" />
                        Facultés et départements
                    </Link>
                </li>
                {tabButton('programs', 3, 'Programmes et niveaux', Layers3)}
                <li>
                    <Link href={route('dashboard.admin.academic-years.index')} aria-current={current === 'years' ? 'page' : undefined}>
                        <span className="as-step" aria-label="Étape 5">5</span>
                        <CalendarRange size={17} aria-hidden="true" />
                        Année et semestres
                    </Link>
                </li>
                {tabButton('curriculum', 6, 'Cours de chaque niveau', BookOpen)}
            </ul>
            <p className="as-hierarchy">
                Une université a des <strong>facultés</strong> ; chaque faculté a des <strong>départements</strong> et des <strong>programmes</strong> (Licence, Master) ;
                chaque programme a ses <strong>niveaux</strong> (L1, L2, L3…) ; chaque année, chaque niveau a sa <strong>liste de cours</strong> (la maquette). Les
                numéros suivent le guide de démarrage de l’accueil.
            </p>
        </nav>
    );
}
