import { FlashToast } from '@/components/admin/toast';
import PageHeader from '@/components/design/PageHeader';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import '../../../css/dashboard/platform.css';

/** Gabarit commun des pages de la console plateforme : layout du tableau de bord, titre, messages, en-tête. */
export function PlatformPage({
    title,
    description,
    actions,
    children,
}: {
    title: string;
    description: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    return (
        <Dashboard>
            <Head title={`${title} · Plateforme`} />
            <FlashToast />
            <div className="pf-page">
                <PageHeader eyebrow="Super administrateur" title={title} description={description} actions={actions} />
                {children}
            </div>
        </Dashboard>
    );
}

export function PlatformSection({
    icon,
    title,
    description,
    children,
    actions,
}: {
    icon: ReactNode;
    title: string;
    description: string;
    children: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <section className="ds-card pf-section">
            <header className="ds-card__header">
                <div className="pf-section__title">
                    <span className="pf-section__icon" aria-hidden="true">
                        {icon}
                    </span>
                    <div>
                        <h2>{title}</h2>
                        <p>{description}</p>
                    </div>
                </div>
                {actions}
            </header>
            {children}
        </section>
    );
}

export const platformDate = (value: string | null) =>
    value ? new Date(value.replace(' ', 'T')).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—';
