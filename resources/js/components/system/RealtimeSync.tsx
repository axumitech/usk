import { createRealtimeSync, realtimeConfig, type Subscription } from '@/lib/realtime';
import { router } from '@inertiajs/react';
import axios from 'axios';
import { useEffect } from 'react';

type EchoInstance = {
    private(channel: string): { listen(event: string, callback: () => void): unknown };
    leave(channel: string): void;
};

let echo: Promise<EchoInstance> | null = null;

/** La bibliothèque n'est téléchargée qu'une fois l'utilisateur connecté, et seulement si le temps réel est configuré. */
function loadEcho(config: NonNullable<ReturnType<typeof realtimeConfig>>): Promise<EchoInstance> {
    echo ??= Promise.all([import('laravel-echo'), import('pusher-js')]).then(([{ default: Echo }, { default: Pusher }]) => {
        return new Echo({
            broadcaster: 'reverb',
            key: config.key,
            wsHost: config.host,
            wsPort: config.port,
            wssPort: config.port,
            forceTLS: config.scheme === 'https',
            enabledTransports: ['ws', 'wss'],
            Pusher,
            // axios joint le jeton XSRF à jour, même après une reconnexion sans rechargement complet.
            channelAuthorization: {
                endpoint: '/broadcasting/auth',
                transport: 'ajax',
                customHandler: (
                    { socketId, channelName }: { socketId: string; channelName: string },
                    callback: (error: Error | null, data: { auth: string; channel_data?: string } | null) => void,
                ) => {
                    axios
                        .post<{ auth: string; channel_data?: string }>('/broadcasting/auth', { socket_id: socketId, channel_name: channelName })
                        .then((response) => callback(null, response.data))
                        .catch((error: Error) => callback(error, null));
                },
            },
        }) as unknown as EchoInstance;
    });

    return echo;
}

function userIdOf(props: Record<string, unknown> | undefined): number | null {
    const id = (props?.auth as { user?: { id?: unknown } | null } | undefined)?.user?.id;
    return typeof id === 'number' ? id : null;
}

/** Recharge la page ouverte dès que le serveur signale un changement pour l'utilisateur connecté. */
export default function RealtimeSync() {
    useEffect(() => {
        const config = realtimeConfig(import.meta.env, window.location);
        if (!config) return; // pas de serveur temps réel : le rafraîchissement périodique existant reste en place

        let visiting = false;
        const sync = createRealtimeSync({
            subscribe(userId, onChange): Subscription {
                const channel = `App.Models.User.${userId}`;
                let stopped = false;
                loadEcho(config)
                    .then((instance) => {
                        if (!stopped) instance.private(channel).listen('.data.changed', onChange);
                    })
                    .catch(() => {});

                return {
                    stop() {
                        stopped = true;
                        void echo?.then((instance) => instance.leave(channel)).catch(() => {});
                    },
                };
            },
            reload: () => router.reload({ preserveUrl: true }),
            isHidden: () => document.visibilityState === 'hidden',
            isBusy: () => visiting || document.querySelector('.swal2-container') !== null,
            schedule: (callback, delay) => window.setTimeout(callback, delay),
            cancel: (handle) => window.clearTimeout(handle as number),
        });

        const initial = document.getElementById('app')?.dataset.page;
        if (initial) {
            try {
                sync.setUser(userIdOf(JSON.parse(initial).props));
            } catch {
                // page initiale illisible : la prochaine navigation fournira l'utilisateur
            }
        }
        const offNavigate = router.on('navigate', (event) => sync.setUser(userIdOf(event.detail.page.props)));
        const offStart = router.on('start', () => {
            visiting = true;
        });
        const offFinish = router.on('finish', () => {
            visiting = false;
        });
        const onVisible = () => {
            if (document.visibilityState === 'visible') sync.resume();
        };
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            offNavigate();
            offStart();
            offFinish();
            document.removeEventListener('visibilitychange', onVisible);
            sync.stop();
        };
    }, []);

    return null;
}
