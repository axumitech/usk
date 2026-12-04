export type StudentDocument = {
    id: number;
    uuid: string;
    name: string;
    label?: string;
    preview_url?: string;
    type: string;
    size_human?: string;
    verified: boolean;
    review_status: string;
    review_comment?: string | null;
    can_replace: boolean;
    version: number;
    url: string;
    uploaded_at?: string;
    verified_at?: string | null;
};
export type StudentEnrollment = {
    financial_portal_url?: string | null;
    academic_portal_url?: string | null;
    selected_document_uuid?: string | null;
    id: number;
    uuid: string;
    reference: string;
    matricule?: string | null;
    status: string;
    academic_enrollment_status?: string | null;
    payment_status?: string;
    created_at?: string;
    submitted_at?: string | null;
    requested_program?: string | null;
    updated_at?: string;
    enrolled_at?: string | null;
    admitted_at?: string | null;
    admission_reason?: string | null;
    analysis_completed_at?: string | null;
    analysis_started_at?: string | null;
    corrections_requested_at?: string | null;
    document_upload_max_kb?: number;
    notes?: string | null;
    rejection_reason?: string | null;
    declared_name?: string | null;
    declared_email?: string | null;
    student?: { first_name: string; last_name: string; post_name?: string; email: string };
    level?: { title: string; code?: string; faculty?: { name: string } } | null;
    academic_year?: { title: string; start_date?: string; end_date?: string } | null;
    documents_count?: number;
    accepted_documents_count?: number;
    correction_documents_count?: number;
    missing_documents?: string[];
    documents?: StudentDocument[];
    status_history?: {
        id: number;
        status: string;
        created_at: string;
        notes?: string | null;
        document_name?: string | null;
        verdict?: string | null;
        user?: { name: string };
    }[];
};
export const statusLabels: Record<string, string> = {
    draft: 'Brouillon',
    submitted: 'Dossier transmis',
    pending: 'En analyse',
    validated: 'Admis',
    rejected: 'Refusé',
    cancelled: 'Candidature retirée',
};
export function correctionsRequired(entry: StudentEnrollment) {
    return entry.status === 'pending' && (entry.documents?.some((doc) => doc.can_replace) || (entry.correction_documents_count ?? 0) > 0);
}
export const verdictLabels: Record<string, string> = {
    pending: 'À examiner',
    accepted: 'Acceptée',
    rejected: 'Refusée',
    correction_requested: 'À corriger',
};
export const historyLabels: Record<string, string> = {
    ...statusLabels,
    created: 'Dossier créé',
    draft_saved: 'Brouillon enregistré',
    saved: 'Brouillon enregistré',
    analysis_started: 'Début de l’analyse',
    analysis_completed: 'Vérification des pièces terminée',
    document_reviewed: 'Justificatif examiné',
    corrections_requested: 'Corrections demandées',
    document_replaced: 'Nouvelle version transmise',
};
export const paymentLabels: Record<string, string> = {
    unpaid: 'Non réglé',
    partial: 'Partiellement réglé',
    paid: 'Réglé',
    refunded: 'Remboursé',
    unassessed: 'Tarif à confirmer',
    exempted: 'Exonération',
    overdue: 'Échéance dépassée',
};
export function formatDate(value?: string | null, time = false) {
    if (!value || Number.isNaN(Date.parse(value))) return '—';
    return new Date(value).toLocaleString('fr-FR', {
        timeZone: 'Africa/Kinshasa',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
        ...(time ? { hour: '2-digit', minute: '2-digit' } : {}),
    });
}
export function nextStep(entry: StudentEnrollment) {
    if (entry.status === 'draft') return 'Complétez votre brouillon, puis transmettez-le au service des inscriptions.';
    if (entry.status === 'validated') {
        if (entry.academic_enrollment_status === 'confirmed') return 'Votre inscription académique est confirmée. Consultez votre espace étudiant.';
        if (entry.academic_enrollment_status === 'pending_confirmation')
            return 'Vous êtes admis. Consultez votre première tranche, le seuil d’activation et les versements validés dans votre espace étudiant.';
        return 'Vous êtes admis. Consultez votre espace étudiant ou contactez le service pour connaître l’état de votre inscription.';
    }
    if (entry.status === 'rejected')
        return 'Consultez le motif de la décision dans votre dossier. Le service des inscriptions peut vous apporter des précisions.';
    if (entry.status === 'cancelled') return 'Cette candidature a été retirée. Son historique reste consultable.';
    if (correctionsRequired(entry)) return 'Des corrections sont attendues. Ouvrez vos justificatifs pour transmettre les pièces demandées.';
    if (entry.status === 'pending' && entry.documents?.some((doc) => doc.version > 1 && doc.review_status === 'pending'))
        return 'Vos nouvelles pièces ont été transmises. Le service doit encore les examiner.';
    if (entry.analysis_completed_at)
        return 'Toutes vos pièces ont été examinées. Consultez le compte rendu dans vos justificatifs. La décision finale du service reste à venir.';
    return entry.analysis_started_at
        ? 'Le service examine vos informations et vos justificatifs. Vous serez informé de la décision par email.'
        : 'Votre dossier a été transmis. Le service des inscriptions vous informera du début de son examen.';
}

export type ApplicationStage = { key: string; label: string; state: 'done' | 'current' | 'todo' | 'attention' };

/**
 * Progression d'une candidature à partir des seuls statuts existants du workflow.
 * Aucune étape n'est ajoutée : préparation, transmission, analyse, décision.
 */
export function applicationStages(entry: StudentEnrollment): ApplicationStage[] {
    const order = ['prepare', 'submit', 'review', 'decision'];
    const position = entry.status === 'draft' ? 0 : entry.status === 'submitted' ? 2 : entry.status === 'pending' ? 2 : 4;
    const corrections = correctionsRequired(entry);
    const labels: Record<string, string> = {
        prepare: 'Préparation',
        submit: 'Transmission',
        review: corrections ? 'Corrections demandées' : 'Analyse du dossier',
        decision:
            entry.status === 'validated' ? 'Admis' : entry.status === 'rejected' ? 'Refusé' : entry.status === 'cancelled' ? 'Retirée' : 'Décision',
    };
    return order.map((key, index) => ({
        key,
        label: labels[key],
        state: index < position ? 'done' : index === position ? (key === 'review' && corrections ? 'attention' : 'current') : 'todo',
    }));
}
