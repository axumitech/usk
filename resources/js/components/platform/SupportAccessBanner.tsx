import { Link, router, usePage } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';
import { useEffect, useState } from 'react';

export type SupportAccessState =
    | { role: 'requester'; id: number; scope: string; expires_at: string | null; home: string; end: string }
    | { role: 'institution'; pending: number; expires_at: string | null; requester: string | null; manage: string }
    | null;

/** Temps restant lisible (« 1 h 05 min », « 4 min 12 s »), ou null une fois l'accès expiré. */
export function remaining(expiresAt: string | null, now: number): string | null {
    if (!expiresAt) return null;
    const seconds = Math.floor((new Date(expiresAt).getTime() - now) / 1000);
    if (!Number.isFinite(seconds) || seconds <= 0) return null;
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    if (hours > 0) return `${hours} h ${String(minutes).padStart(2, '0')} min`;
    return minutes > 0 ? `${minutes} min ${String(seconds % 60).padStart(2, '0')} s` : `${seconds} s`;
}

/** Bandeau visible pendant un accès d'assistance : compte à rebours, lecture seule, fin anticipée ou révocation. */
export default function SupportAccessBanner() {
    const state = usePage<{ supportAccess?: SupportAccessState }>().props.supportAccess ?? null;
    const [now, setNow] = useState(() => Date.now());
    const expiresAt = state?.expires_at ?? null;

    useEffect(() => {
        if (!expiresAt) return;
        const timer = window.setInterval(() => setNow(Date.now()), 1000);
        return () => window.clearInterval(timer);
    }, [expiresAt]);

    const left = remaining(expiresAt, now);
    useEffect(() => {
        // À l'expiration, la page est rechargée : le serveur ferme l'accès de lui-même.
        if (expiresAt && left === null) router.reload();
    }, [expiresAt, left]);

    if (!state) return null;

    if (state.role === 'requester') {
        if (!left) return null;
        return (
            <div className="usk-support-banner" role="status" aria-live="polite">
                <LifeBuoy size={18} aria-hidden="true" />
                <p>
                    <strong>Accès d’assistance en lecture seule</strong> · fin dans <span className="usk-support-banner__time">{left}</span>. Toute
                    modification est refusée et chaque écran consulté est journalisé.
                </p>
                <Link href={state.home} className="usk-support-banner__link">
                    Espace d’administration
                </Link>
                <Link
                    href={state.end}
                    method="post"
                    as="button"
                    data={{ reason: 'Fin anticipée par le demandeur' }}
                    className="usk-support-banner__link"
                >
                    Terminer maintenant
                </Link>
            </div>
        );
    }

    return (
        <div className="usk-support-banner is-institution" role="status" aria-live="polite">
            <LifeBuoy size={18} aria-hidden="true" />
            <p>
                {left ? (
                    <>
                        <strong>Accès d’assistance en cours</strong>
                        {state.requester ? ` (${state.requester})` : ''}, en lecture seule · fin dans{' '}
                        <span className="usk-support-banner__time">{left}</span>.
                    </>
                ) : (
                    <strong>
                        {state.pending} demande{state.pending > 1 ? 's' : ''} d’accès d’assistance en attente de votre décision.
                    </strong>
                )}
            </p>
            <Link href={state.manage} className="usk-support-banner__link">
                {left ? 'Révoquer ou consulter' : 'Examiner'}
            </Link>
        </div>
    );
}
