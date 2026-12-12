import { usePage } from '@inertiajs/react';

/**
 * Modules désactivés depuis la console plateforme (prop partagée « moduleAccess »).
 * Les chemins du catalogue ne sont envoyés que lorsqu'un module est désactivé ; sinon tout est ouvert.
 * Même règle que ModuleCatalog::match côté serveur : « =chemin » exact, « * » hors de app/, le préfixe le plus long l'emporte.
 */
export type ModuleAccess = { disabled: string[]; paths?: Record<string, string> } | null | undefined;

function pathOf(href: string): string {
    const pathname = new URL(href, 'https://modules.invalid').pathname;
    return pathname.replace(/^\/+|\/+$/g, '');
}

export function moduleForPath(href: string, paths: Record<string, string>): string | null {
    const path = pathOf(href);
    let best: string | null = null;
    let length = -1;
    for (const [declared, module] of Object.entries(paths)) {
        const exact = declared.startsWith('=');
        const prefix = exact ? declared.slice(1) : declared;
        const hit = declared === '*' ? !(path === 'app' || path.startsWith('app/')) : path === prefix || (!exact && path.startsWith(`${prefix}/`));
        const size = declared === '*' ? 0 : prefix.length;
        if (hit && size > length) {
            best = module;
            length = size;
        }
    }
    return best;
}

/** Faux si l'adresse appartient à un module désactivé. */
export function isPathOpen(href: string | undefined | null, access: ModuleAccess): boolean {
    if (!href || !Array.isArray(access?.disabled) || !access.disabled.length || !access.paths) return true;
    const module = moduleForPath(href, access.paths);
    return module === null || !access.disabled.includes(module);
}

/** Prédicat lié à la page courante : `const isOpen = useModuleAccess(); items.filter((item) => isOpen(item.href))`. */
export function useModuleAccess(): (href: string | undefined | null) => boolean {
    const access = usePage<{ moduleAccess?: ModuleAccess }>().props.moduleAccess;
    return (href) => isPathOpen(href, access);
}
