import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';

/**
 * En-tête unique des pages opérationnelles : retour, repère, titre, description, actions.
 */
export default function PageHeader({
    title,
    description,
    eyebrow,
    back,
    actions,
    children,
}: {
    title: ReactNode;
    description?: ReactNode;
    eyebrow?: string;
    back?: { href: string; label: string };
    actions?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <header className="ds-page-header">
            <div>
                {back && (
                    <Link className="ds-back" href={back.href}>
                        <ArrowLeft size={16} aria-hidden="true" /> {back.label}
                    </Link>
                )}
                {eyebrow && <span className="ds-eyebrow">{eyebrow}</span>}
                <h1>{title}</h1>
                {description && <p>{description}</p>}
                {children}
            </div>
            {actions && <div className="ds-page-header__actions">{actions}</div>}
        </header>
    );
}
