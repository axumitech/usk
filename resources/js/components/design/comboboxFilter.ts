export type ComboboxItem = { value: string | number; label: string; hint?: string; disabled?: boolean };

export const MAX_VISIBLE_OPTIONS = 200;

/** Minuscules, sans accents : « Élève » et « eleve » se trouvent l'un l'autre. */
export const normalizeSearch = (value: string) =>
    value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();

/**
 * Filtre les options d'après la saisie. Chaque mot saisi doit apparaître dans le libellé ou l'indication,
 * dans n'importe quel ordre (« kimbangu simon » trouve « Simon Kimbangu »).
 * Au plus MAX_VISIBLE_OPTIONS options sont rendues pour garder la liste fluide.
 */
export function filterComboboxItems(items: ComboboxItem[], query: string): { visible: ComboboxItem[]; hidden: number } {
    const words = normalizeSearch(query).split(' ').filter(Boolean);
    const matches = words.length
        ? items.filter((item) => {
              const haystack = normalizeSearch(`${item.label} ${item.hint ?? ''}`);
              return words.every((word) => haystack.includes(word));
          })
        : items;

    return { visible: matches.slice(0, MAX_VISIBLE_OPTIONS), hidden: Math.max(0, matches.length - MAX_VISIBLE_OPTIONS) };
}

/** Vrai si une liste de recherche est ouverte dans ce conteneur (utilisé par les dialogues pour Échap). */
export const hasOpenCombobox = (container: ParentNode | null | undefined) =>
    Boolean(container?.querySelector('[role="combobox"][aria-expanded="true"]'));

/**
 * Échap dans un dialogue : ferme la liste ouverte au lieu du dialogue.
 * Le dialogue doit annuler sa propre fermeture (preventDefault), ce qui empêche aussi la liste de traiter Échap :
 * on la referme donc par son bouton. Renvoie vrai si une liste a été fermée.
 */
export function closeOpenCombobox(container: ParentNode | null | undefined): boolean {
    const input = container?.querySelector<HTMLElement>('[role="combobox"][aria-expanded="true"]');
    if (!input) return false;
    input.closest('.ds-combobox')?.querySelector<HTMLElement>('.ds-combobox__toggle')?.click();
    input.focus();
    return true;
}
