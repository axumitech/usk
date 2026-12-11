/*
 * Notifications push web (Whasend) côté navigateur.
 *
 * Aucune clé API ici : le navigateur parle uniquement à notre serveur (/app/push/subscription),
 * qui ajoute la clé et l'identifiant de l'utilisateur connecté avant d'appeler Whasend.
 * Le service worker est celui de la PWA (/app/sw.js) : un seul worker par portée.
 */

const SUBSCRIPTION_URL = '/app/push/subscription';
const WORKER_URL = '/app/sw.js';
const WORKER_SCOPE = '/app/';

export type PushState = 'unsupported' | 'denied' | 'disabled' | 'enabled';

/** Choix mémorisé par compte : sur un poste partagé, le push n'est réactivé que pour qui l'a demandé. */
const optInKey = (userId: number) => `usk-push-user-${userId}`;

export function isPushSupported(): boolean {
    return (
        typeof window !== 'undefined' && window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window
    );
}

async function registration(): Promise<ServiceWorkerRegistration> {
    const existing = await navigator.serviceWorker.getRegistration(WORKER_SCOPE);
    if (existing) return existing;
    await navigator.serviceWorker.register(WORKER_URL, { scope: WORKER_SCOPE, updateViaCache: 'none' });
    return navigator.serviceWorker.ready;
}

async function currentSubscription(): Promise<PushSubscription | null> {
    const existing = await navigator.serviceWorker.getRegistration(WORKER_SCOPE);
    return (await existing?.pushManager.getSubscription()) ?? null;
}

async function send(method: 'POST' | 'DELETE', body: unknown): Promise<Response> {
    return fetch(SUBSCRIPTION_URL, {
        method,
        credentials: 'include',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(body),
    });
}

export async function pushState(userId: number): Promise<PushState> {
    if (!isPushSupported()) return 'unsupported';
    if (Notification.permission === 'denied') return 'denied';
    if (Notification.permission !== 'granted' || localStorage.getItem(optInKey(userId)) !== 'on') return 'disabled';
    return (await currentSubscription()) ? 'enabled' : 'disabled';
}

/** À appeler depuis un clic : les navigateurs refusent sinon la demande d'autorisation. */
export async function enablePush(userId: number, publicKey: string): Promise<PushState> {
    if (!isPushSupported()) return 'unsupported';
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'disabled';

    const worker = await registration();
    const subscription =
        (await worker.pushManager.getSubscription()) ??
        (await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) }));

    const response = await send('POST', subscription);
    if (!response.ok) throw new Error(`Enregistrement de l’abonnement refusé (${response.status})`);
    localStorage.setItem(optInKey(userId), 'on');

    return 'enabled';
}

/** Désactivation volontaire depuis le menu du compte. */
export async function disablePush(userId: number): Promise<void> {
    localStorage.removeItem(optInKey(userId));
    await unsubscribeBrowser();
}

/**
 * À la déconnexion : ce navigateur cesse de recevoir les notifications du compte,
 * mais le choix de l'utilisateur est conservé et l'abonnement est recréé à sa prochaine connexion.
 */
export async function releasePushOnLogout(): Promise<void> {
    setAppBadge(0);
    if (!isPushSupported()) return;
    await Promise.race([unsubscribeBrowser().catch(() => {}), new Promise((resolve) => setTimeout(resolve, 2500))]);
}

/**
 * Au chargement de l'espace : si l'utilisateur a activé le push sur ce navigateur, l'abonnement est
 * (re)transmis au serveur. Couvre la reconnexion après une déconnexion et un abonnement renouvelé hors ligne.
 */
export async function resyncPush(userId: number, publicKey: string): Promise<void> {
    if (!isPushSupported() || Notification.permission !== 'granted' || localStorage.getItem(optInKey(userId)) !== 'on') return;
    const marker = `usk-push-synced-${userId}`;
    if (sessionStorage.getItem(marker)) return;
    const worker = await registration();
    const subscription =
        (await worker.pushManager.getSubscription()) ??
        (await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) }));
    if ((await send('POST', subscription)).ok) sessionStorage.setItem(marker, '1');
}

async function unsubscribeBrowser(): Promise<void> {
    if (!isPushSupported()) return;
    const subscription = await currentSubscription();
    for (const key of Object.keys(sessionStorage)) if (key.startsWith('usk-push-synced-')) sessionStorage.removeItem(key);
    if (!subscription) return;
    await send('DELETE', { endpoint: subscription.endpoint }).catch(() => {});
    await subscription.unsubscribe();
}

function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const raw = atob((base64String + padding).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, (char) => char.charCodeAt(0));
}

/** Pastille de l'icône de l'app installée (API Badging) ; sans effet là où elle n'existe pas. */
export function setAppBadge(count: number | null | undefined): void {
    if (typeof navigator === 'undefined' || !('setAppBadge' in navigator) || typeof count !== 'number') return;
    const update = count > 0 ? navigator.setAppBadge(count) : navigator.clearAppBadge();
    void update.catch(() => {});
}
