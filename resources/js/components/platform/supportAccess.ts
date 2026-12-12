export type SupportGrant = {
    id: number;
    status: 'pending' | 'active' | 'expired' | 'refused' | 'revoked' | 'stale';
    scope: string;
    reason: string;
    minutes: number;
    requester: string | null;
    requested_at: string | null;
    expires_at: string | null;
    approved_by: string | null;
    refused_by: string | null;
    revoked_by: string | null;
    decision_reason: string | null;
};

export const STATUS: Record<SupportGrant['status'], { label: string; tone: string }> = {
    pending: { label: 'En attente', tone: 'warning' },
    active: { label: 'En cours', tone: 'success' },
    expired: { label: 'Expiré', tone: 'info' },
    refused: { label: 'Refusé', tone: 'danger' },
    revoked: { label: 'Révoqué', tone: 'danger' },
    stale: { label: 'Demande expirée', tone: 'info' },
};

export const hours = (minutes: number) => (minutes % 60 === 0 ? `${minutes / 60} h` : `${minutes} min`);

/** Décision lisible : qui a approuvé, refusé ou révoqué, et pourquoi. */
export function decision(grant: SupportGrant): string {
    const parts = [
        grant.approved_by && `Approuvé par ${grant.approved_by}`,
        grant.refused_by && `Refusé par ${grant.refused_by}`,
        grant.revoked_by && `Révoqué par ${grant.revoked_by}`,
        grant.decision_reason && `« ${grant.decision_reason} »`,
    ].filter(Boolean);
    return parts.join(' · ') || '—';
}
