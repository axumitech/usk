import { setAppBadge } from '@/lib/push';
import { router } from '@inertiajs/react';
import { useEffect } from 'react';

type BadgeProps = { notificationBadge?: number | null };

/**
 * Tient la pastille de l'icône de l'app à jour avec le nombre de non-lus partagé par le serveur :
 * au chargement, à chaque navigation et à chaque rafraîchissement périodique des cloches.
 * Hors espace connecté (prop absente ou nulle), la pastille est laissée telle quelle.
 */
export default function AppBadgeSync({ initial }: { initial?: number | null }) {
    useEffect(() => {
        setAppBadge(initial);
        return router.on('success', (event) => setAppBadge((event.detail.page.props as BadgeProps).notificationBadge));
    }, [initial]);

    return null;
}
