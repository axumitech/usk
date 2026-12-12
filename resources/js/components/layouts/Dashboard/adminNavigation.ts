import {
    BookOpen,
    CalendarDays,
    ClipboardCheck,
    FileText,
    GraduationCap,
    Landmark,
    LayoutDashboard,
    Megaphone,
    NotebookPen,
    Settings,
    Wallet,
    type LucideIcon,
} from 'lucide-react';

type Destination = { href: string; anyPermission?: string[]; institutionWide?: boolean };
type Entry = [label: string, destination: Destination];
type AdminGroup = { id: string; title: string; shortLabel: string; icon: LucideIcon; items: Entry[] };
type AdminActor = { permissions?: string[]; hasAcademicFacultyScope?: boolean; delegatedAreas?: string[] | null };

const dashboard = '/app/dashboard';
const admin = `${dashboard}/admin`;
const access = 'manage academic access';
const publish = 'publish academic content';
const finance = 'manage academic finance';
const settings = 'configure settings';
const destination = (path: string, ...anyPermission: string[]): Destination => ({ href: `${admin}/${path}`, anyPermission });
const institutionWide = (path: string, ...anyPermission: string[]): Destination => ({
    ...destination(path, ...anyPermission),
    institutionWide: true,
});
const studentPermissions = [access, finance, publish];

/**
 * The menu follows the order in which the university is set up and then run:
 * structure → academic year → fees → admissions → students → teaching → results → documents.
 * Each person only sees the entries their permissions open (see visibleAdminNavigation).
 */
export const adminNavigation: AdminGroup[] = [
    {
        id: 'tableau-de-bord',
        title: 'Tableau de bord',
        shortLabel: 'Accueil',
        icon: LayoutDashboard,
        items: [['Vue d’ensemble', { href: dashboard }]],
    },
    {
        id: 'structure',
        title: 'Établissement',
        shortLabel: 'Structure',
        icon: Landmark,
        items: [
            ['Établissement', institutionWide('academic-structure?tab=institution', access, publish)],
            ['Facultés et départements', destination('faculties', access, publish, 'faculties.create', 'faculties.update')],
            ['Programmes et niveaux', destination('academic-structure?tab=programs', access, publish)],
        ],
    },
    {
        id: 'preparation',
        title: 'Année académique',
        shortLabel: 'Année',
        icon: CalendarDays,
        items: [
            ['Années académiques', destination('academic-years', access, publish)],
            ['Semestres et périodes', destination('academic-years/semesters', publish)],
            ['Calendrier académique', destination('academic-years/calendar', publish)],
            ['Catalogue des cours', destination('course-catalog', access, publish)],
            ['Cours de chaque niveau (maquettes)', destination('academic-structure?tab=curriculum', access, publish)],
            ['Salles', institutionWide('schedule/resources', publish)],
            ['Horaires et séances', destination('schedule', publish)],
        ],
    },
    {
        id: 'finances',
        title: 'Frais et paiements',
        shortLabel: 'Finances',
        icon: Wallet,
        items: [
            ['Barèmes des frais', destination('finance/tariffs', finance)],
            ['Comptes et paiements', destination('finance', finance)],
            ['Justificatifs de paiement', destination('finance/payment-proofs', finance)],
            ['Confirmations d’inscription', destination('finance/confirmations', finance)],
        ],
    },
    {
        id: 'admissions',
        title: 'Admissions',
        shortLabel: 'Admissions',
        icon: ClipboardCheck,
        items: [
            ['Campagnes d’admission', destination('enrollments/campaigns', access)],
            ['Suivi des admissions', destination('enrollments/overview', access)],
            ['Toutes les candidatures', destination('enrollments', access)],
        ],
    },
    {
        id: 'etudiants',
        title: 'Étudiants',
        shortLabel: 'Étudiants',
        icon: GraduationCap,
        items: [
            ['Dossiers étudiants', destination('student-academic?tab=students', ...studentPermissions)],
            ['Inscriptions de l’année', destination('student-academic/administration', ...studentPermissions)],
            ['Dossiers à compléter', destination('student-academic/interventions', access)],
            ['Demandes des étudiants', destination('student-academic?tab=requests', access)],
            ['Agenda des rendez-vous', destination('student-academic/requests/agenda', access)],
            ['Réinscriptions', destination('student-academic/renewals', ...studentPermissions)],
            ['Clôture de l’année', institutionWide('student-academic/administration/closure', access)],
        ],
    },
    {
        id: 'enseignement',
        title: 'Enseignement',
        shortLabel: 'Cours',
        icon: BookOpen,
        items: [
            ['Enseignants', destination('professors', publish, 'manage users')],
            ['Cours de l’année', destination('teaching', access, publish)],
            ['Supports pédagogiques', destination('teaching/resources', publish)],
            ['Présences', destination('schedule/reports', access, publish)],
            ['Justifications d’absence', destination('schedule/absences', access)],
        ],
    },
    {
        id: 'evaluations',
        title: 'Évaluations et résultats',
        shortLabel: 'Résultats',
        icon: NotebookPen,
        items: [
            ['Évaluations et corrections', destination('assessments', publish)],
            ['Notes envoyées au jury', destination('assessments/handoff', publish)],
            [
                'Délibérations et résultats',
                destination('academic-results', 'manage academic results', 'deliberate academic results', 'publish official results'),
            ],
            [
                'Passage en année supérieure',
                destination('progression', access, publish, 'manage academic progression', 'approve academic progression'),
            ],
        ],
    },
    {
        id: 'documents',
        title: 'Documents et cartes',
        shortLabel: 'Documents',
        icon: FileText,
        items: [
            [
                'Documents officiels',
                destination('official-documents', 'manage official documents', 'approve official documents', 'issue official documents'),
            ],
            ['Cartes étudiantes', destination('card-requests', access)],
        ],
    },
    {
        id: 'communication',
        title: 'Communication',
        shortLabel: 'Annonces',
        icon: Megaphone,
        items: [
            ['Annonces aux étudiants', destination('student-academic?tab=teaching', publish)],
            ['Actualités du site', institutionWide('posts', 'manage content')],
        ],
    },
    {
        id: 'systeme',
        title: 'Administration système',
        shortLabel: 'Système',
        icon: Settings,
        items: [
            ['Comptes et fonctions', institutionWide('accounts', 'manage users')],
            ['Accès d’assistance', institutionWide('support-access', 'manage users')],
            ['Accès aux services étudiants', destination('student-academic?tab=rules', access)],
            ['Paramètres du site', institutionWide('site', settings, 'manage content')],
            ['Référencement et pages légales', institutionWide('seo', settings, 'manage content')],
        ],
    },
];

export function visibleAdminNavigation(actor?: AdminActor | null): AdminGroup[] {
    const permissions = new Set(actor?.permissions);
    const permitsArea = (href: string) => {
        if (!actor?.delegatedAreas || href === dashboard) return true;
        const path = href.split('?')[0].slice(admin.length + 1);
        const area = path.startsWith('teaching/resources') ? 'learning' : path.split('/')[0];
        return actor.delegatedAreas.includes(area === 'academic-results' ? 'results' : area);
    };

    return adminNavigation
        .map((group) => ({
            ...group,
            items: group.items.filter(
                ([, item]) =>
                    permitsArea(item.href) &&
                    (!item.institutionWide || !actor?.hasAcademicFacultyScope) &&
                    (!item.anyPermission?.length || item.anyPermission.some((permission) => permissions.has(permission))),
            ),
        }))
        .filter((group) => group.items.length > 0);
}

function navigationContext(pageUrl: string): URL {
    const url = new URL(pageUrl, 'https://navigation.invalid');
    url.pathname = url.pathname.replace(/\/$/, '');
    const tab = url.searchParams.get('tab');

    if (url.pathname === `${admin}/academic-structure` && !tab) {
        url.searchParams.set('tab', url.searchParams.get('version') ? 'curriculum' : 'programs');
    }
    if (url.pathname === `${admin}/student-academic`) {
        if (!tab) url.searchParams.set('tab', 'students');
        if (tab === 'finance') url.pathname = `${admin}/finance`;
    }
    if (url.pathname.startsWith(`${admin}/student-academic/`)) {
        const detail = url.pathname.slice(`${admin}/student-academic/`.length);
        if (/^\d+$/.test(detail) || /^requests\/\d+$/.test(detail)) {
            url.pathname = `${admin}/student-academic`;
            url.searchParams.set('tab', detail.startsWith('requests/') ? 'requests' : 'students');
        } else if (detail === 'requests/availability') {
            url.pathname = `${admin}/student-academic/requests/agenda`;
        }
    }
    // Level sheets (public information, admission conditions) are opened from « Programmes et niveaux ».
    if (url.pathname === `${admin}/levels` || url.pathname.startsWith(`${admin}/levels/`)) {
        url.pathname = `${admin}/academic-structure`;
        url.search = '';
        url.searchParams.set('tab', 'programs');
    }
    // The five card pages form one flow, reached from a single entry.
    if (/^\/app\/dashboard\/admin\/card-(templates|issuance)(\/|$)/.test(url.pathname)) url.pathname = `${admin}/card-requests`;
    // Work queues are opened from the admissions follow-up page.
    if (url.pathname === `${admin}/enrollments` && (url.searchParams.get('queue') || url.searchParams.get('reexamination'))) {
        url.pathname = `${admin}/enrollments/overview`;
        url.search = '';
    }
    if (url.pathname === `${admin}/enrollments`) {
        const queue = url.searchParams.get('queue') ?? '';
        if (url.searchParams.get('reexamination') === '1' || ['review', 'corrections', 'reexamined'].includes(queue))
            url.searchParams.set('queue', 'new');
        if (['admitted', 'refused'].includes(queue)) url.searchParams.set('queue', 'decisions');
    }

    return url;
}

export function activeAdminDestination(groups: AdminGroup[], pageUrl?: string): { groupId: string; href: string } | null {
    if (!pageUrl) return null;
    const current = navigationContext(pageUrl);
    let best: { groupId: string; href: string; specificity: number } | undefined;

    for (const group of groups) {
        for (const [, item] of group.items) {
            const target = new URL(item.href, current);
            const pathMatches =
                target.pathname === current.pathname || (target.pathname !== dashboard && current.pathname.startsWith(`${target.pathname}/`));
            const queryMatches = Array.from(target.searchParams).every(([key, value]) => current.searchParams.get(key) === value);
            if (!pathMatches || !queryMatches) continue;

            const specificity = target.pathname.length + target.searchParams.size;
            if (!best || specificity > best.specificity) best = { groupId: group.id, href: item.href, specificity };
        }
    }

    return best ? { groupId: best.groupId, href: best.href } : null;
}
