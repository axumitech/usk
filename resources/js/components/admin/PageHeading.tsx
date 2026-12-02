import type { ReactNode } from 'react';

/** En-tête des pages d'administration ; repose sur l'en-tête commun du design system. */
export default function PageHeading({ title, description, action }: { title: string; description: string; action?: ReactNode }) {
    return (
        <header className="admin-page-heading ds-page-header">
            <div>
                <h1>{title}</h1>
                <p>{description}</p>
            </div>
            {action && <div className="ds-page-header__actions">{action}</div>}
        </header>
    );
}
