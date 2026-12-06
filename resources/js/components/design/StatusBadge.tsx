import { AlertTriangle, Archive, Check, CircleDashed, Clock, FileEdit, Send, X, type LucideIcon } from 'lucide-react';

export type StatusTone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'brand';

/**
 * Correspondance centrale entre états métier, libellé, ton et icône.
 * L'icône et le texte accompagnent toujours la couleur.
 */
const statuses: Record<string, { label: string; tone: StatusTone; icon: LucideIcon }> = {
    active: { label: 'Actif', tone: 'success', icon: Check },
    inactive: { label: 'Inactif', tone: 'neutral', icon: CircleDashed },
    disabled: { label: 'Désactivé', tone: 'neutral', icon: CircleDashed },
    pending: { label: 'En attente', tone: 'warning', icon: Clock },
    pending_confirmation: { label: 'À confirmer', tone: 'warning', icon: Clock },
    to_process: { label: 'À traiter', tone: 'warning', icon: AlertTriangle },
    confirmed: { label: 'Confirmée', tone: 'success', icon: Check },
    admitted: { label: 'Admis', tone: 'success', icon: Check },
    approved: { label: 'Approuvé', tone: 'success', icon: Check },
    validated: { label: 'Validé', tone: 'success', icon: Check },
    accepted: { label: 'Accepté', tone: 'success', icon: Check },
    cleared: { label: 'Solde réglé', tone: 'success', icon: Check },
    refused: { label: 'Refusé', tone: 'danger', icon: X },
    rejected: { label: 'Refusé', tone: 'danger', icon: X },
    cancelled: { label: 'Annulé', tone: 'neutral', icon: X },
    abandoned: { label: 'Abandonné', tone: 'neutral', icon: X },
    overdue: { label: 'Échéance dépassée', tone: 'danger', icon: AlertTriangle },
    correction_required: { label: 'Correction requise', tone: 'danger', icon: AlertTriangle },
    submitted: { label: 'Soumis', tone: 'warning', icon: Send },
    under_review: { label: 'En vérification', tone: 'warning', icon: Clock },
    prepared: { label: 'Préparé', tone: 'info', icon: FileEdit },
    open: { label: 'Ouvert', tone: 'brand', icon: CircleDashed },
    draft: { label: 'Brouillon', tone: 'neutral', icon: FileEdit },
    published: { label: 'Publié', tone: 'success', icon: Send },
    closed: { label: 'Clôturé', tone: 'neutral', icon: Archive },
    archived: { label: 'Archivé', tone: 'neutral', icon: Archive },
    partial: { label: 'Paiement partiel', tone: 'warning', icon: Clock },
    unpaid: { label: 'Non réglé', tone: 'danger', icon: AlertTriangle },
};

export function statusOf(status: string) {
    return statuses[status];
}

export default function StatusBadge({ status, label, tone }: { status?: string; label?: string; tone?: StatusTone }) {
    const known = status ? statuses[status] : undefined;
    const Icon = known?.icon;
    const resolvedTone = tone ?? known?.tone ?? 'neutral';
    return (
        <span className={`ds-badge${resolvedTone === 'neutral' ? '' : ` ds-badge--${resolvedTone}`}`}>
            {Icon && <Icon aria-hidden="true" />}
            {label ?? known?.label ?? status}
        </span>
    );
}
