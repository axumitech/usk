import { useEffect, useState, type ReactNode } from 'react';

/**
 * Découpe une liste déjà chargée en pages (Précédent / Suivant), pour les listes longues
 * qui ne sont pas paginées par le serveur. Revient à la première page quand la liste change.
 */
export function usePagedList<T>(items: T[], size = 10): { visible: T[]; pager: ReactNode } {
    const pages = Math.max(1, Math.ceil(items.length / size));
    const [page, setPage] = useState(1);
    useEffect(() => setPage(1), [items.length]);
    const current = Math.min(page, pages);
    const visible = items.slice((current - 1) * size, current * size);
    const pager =
        pages > 1 ? (
            <nav className="admin-pagination ds-list-pager" aria-label="Pagination">
                <button type="button" disabled={current === 1} onClick={() => setPage(current - 1)}>
                    Précédent
                </button>
                <span aria-live="polite">
                    Page {current} sur {pages} · {items.length} éléments
                </span>
                <button type="button" disabled={current === pages} onClick={() => setPage(current + 1)}>
                    Suivant
                </button>
            </nav>
        ) : null;

    return { visible, pager };
}
