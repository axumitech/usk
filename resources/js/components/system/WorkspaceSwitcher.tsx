import { Link, usePage } from '@inertiajs/react';
import '../../../css/dashboard/workspaces.css';

type Workspace = { key: string; label: string; href: string };

/** Visible seulement pour une personne cumulant plusieurs fonctions. */
export default function WorkspaceSwitcher() {
    const { props, url } = usePage<{ workspaces?: Workspace[] }>();
    const spaces = props.workspaces ?? [];
    if (spaces.length < 2) return null;
    const current = currentWorkspace(spaces, url);
    return (
        <nav className="workspace-switcher" aria-label="Mes espaces">
            <span>Mes espaces</span>
            {spaces.map((space) => (
                <Link key={space.key} href={space.href} aria-current={space.key === current ? 'page' : undefined}>
                    {space.label}
                </Link>
            ))}
        </nav>
    );
}

export function currentWorkspace(spaces: Workspace[], url: string): string | undefined {
    const keys = new Set(spaces.map((space) => space.key));
    if (url.startsWith('/app/dashboard/teacher')) return 'teaching';
    if (url.startsWith('/app/dashboard/student')) return 'student';
    if (url.startsWith('/app/dashboard/delegation')) return keys.has('direction') && !url.includes('vue=promotion') ? 'direction' : 'representation';
    if (url.startsWith('/app/dashboard/admin/academic-results') && keys.has('jury')) return 'jury';
    return keys.has('administration') ? 'administration' : undefined;
}
