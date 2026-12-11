import { showToast } from '@/components/admin/toast';
import { disablePush, enablePush, pushState, resyncPush, type PushState } from '@/lib/push';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

type PushProps = { auth?: { user?: { id: number } | null }; push?: { public_key: string } | null };

/** État et bascule des notifications push pour l'utilisateur connecté. null : push non configuré sur le serveur. */
export function usePushNotifications() {
    const { auth, push } = usePage<PushProps>().props;
    const userId = auth?.user?.id;
    const publicKey = push?.public_key;
    const [state, setState] = useState<PushState>();
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!userId || !publicKey) return;
        let active = true;
        void resyncPush(userId, publicKey)
            .catch(() => {})
            .then(() => pushState(userId))
            .then((next) => active && setState(next));
        return () => {
            active = false;
        };
    }, [userId, publicKey]);

    const toggle = useCallback(async () => {
        if (!userId || !publicKey || busy) return;
        setBusy(true);
        try {
            if (state === 'enabled') {
                await disablePush(userId);
                setState('disabled');
                showToast('Cet appareil ne recevra plus les notifications.', 'info');
            } else {
                const next = await enablePush(userId, publicKey);
                setState(next);
                if (next === 'enabled') showToast('Cet appareil recevra les notifications, même application fermée.', 'success');
                else if (next === 'denied')
                    showToast('Notifications bloquées : autorisez-les dans les réglages du navigateur pour ce site.', 'warning');
            }
        } catch (error) {
            console.warn('USK : notifications push indisponibles', error);
            showToast('Les notifications n’ont pas pu être activées sur cet appareil. Réessayez dans un instant.', 'error');
            setState(await pushState(userId));
        } finally {
            setBusy(false);
        }
    }, [busy, publicKey, state, userId]);

    if (!userId || !publicKey || state === undefined || state === 'unsupported') return null;

    return { state, busy, toggle };
}
