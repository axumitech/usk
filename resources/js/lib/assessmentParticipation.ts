/**
 * Tant que l'évaluation individuelle est ouverte, une ligne n'existe que pour une copie remise :
 * on le dit, plutôt que d'afficher « 0 participant » à côté d'étudiants pourtant concernés.
 */
export function participantCaption(
    rows: number,
    summary: { concerned: number | null; frozen: boolean } | null | undefined,
    groupWork: boolean,
    modality = 'submission',
): string {
    const plural = (count: number, word: string) => `${count} ${word}${count > 1 ? 's' : ''}`;
    if (!summary || summary.frozen || groupWork) return `${plural(rows, 'participant')} dans la liste`;
    if (modality === 'in_person') {
        const audience = summary.concerned === null ? '' : `${plural(summary.concerned, 'étudiant')} concerné${summary.concerned > 1 ? 's' : ''}. `;
        return `${audience}La liste est établie à la clôture, à partir des présences de la séance.`;
    }
    const concerned = summary.concerned === null ? '' : ` sur ${plural(summary.concerned, 'étudiant')} concerné${summary.concerned > 1 ? 's' : ''}`;
    return `${plural(rows, 'copie')} remise${rows > 1 ? 's' : ''}${concerned}. Les étudiants sans copie apparaîtront à la clôture.`;
}
