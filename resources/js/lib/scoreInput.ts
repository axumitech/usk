/**
 * Contrôle immédiat d'une note saisie, avant l'envoi au serveur qui reste juge.
 * `maximum` est exprimé en centièmes, comme les barèmes reçus du serveur.
 */
export function scoreError(value: string, maximum: number | null | undefined): string | null {
    const text = value.trim().replace(',', '.');
    if (text === '') return null;
    if (!/^\d+(\.\d{1,2})?$/.test(text)) return 'Saisissez un nombre, avec deux décimales au plus.';
    const hundredths = Math.round(Number(text) * 100);
    if (maximum != null && hundredths > maximum) return `La note ne peut pas dépasser ${(maximum / 100).toLocaleString('fr-FR')}.`;
    return null;
}
