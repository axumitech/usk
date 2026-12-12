/** Rapport de contraste WCAG 2 entre deux couleurs #rrggbb (1 à 21), identique au contrôle du serveur. */
export function contrastRatio(first: string, second: string): number {
    const luminance = (hex: string) => {
        const value = hex.replace('#', '');
        const channel = (offset: number) => {
            const c = parseInt(value.slice(offset, offset + 2), 16) / 255;
            return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * channel(0) + 0.7152 * channel(2) + 0.0722 * channel(4);
    };
    const [a, b] = [luminance(first), luminance(second)];
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

export const isHexColor = (value: string) => /^#[0-9a-fA-F]{6}$/.test(value);
