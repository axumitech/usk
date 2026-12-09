/**
 * Mise à jour en temps réel : quand le serveur signale qu'une donnée de l'utilisateur a changé
 * (paiement validé, justificatif déposé, résultats publiés…), la page ouverte se recharge seule.
 *
 * Ce module ne contient que la logique (qui écouter, quand recharger) : la connexion réelle
 * est fournie par l'appelant, ce qui le rend testable sans serveur.
 */

export type Subscription = { stop(): void };

export type RealtimeDeps = {
    /** Ouvre l'écoute du canal privé d'un utilisateur ; appelle `onChange` à chaque signal. */
    subscribe(userId: number, onChange: () => void): Subscription;
    /** Recharge les données de la page ouverte. */
    reload(): void;
    /** La page est-elle masquée (onglet en arrière-plan, téléphone verrouillé) ? */
    isHidden(): boolean;
    /** Une navigation ou un envoi de formulaire est-il en cours ? */
    isBusy(): boolean;
    schedule(callback: () => void, delay: number): unknown;
    cancel(handle: unknown): void;
};

/** Plusieurs signaux rapprochés (une validation notifie souvent plusieurs fois) donnent un seul rechargement. */
export const RELOAD_DELAY_MS = 700;

export function createRealtimeSync(deps: RealtimeDeps) {
    let userId: number | null = null;
    let subscription: Subscription | null = null;
    let timer: unknown = null;
    let pending = false;

    const flush = () => {
        timer = null;
        if (deps.isHidden()) return; // rechargé au retour sur la page
        if (deps.isBusy()) {
            timer = deps.schedule(flush, RELOAD_DELAY_MS);
            return;
        }
        pending = false;
        deps.reload();
    };

    const onChange = () => {
        pending = true;
        if (timer !== null) deps.cancel(timer);
        timer = deps.schedule(flush, RELOAD_DELAY_MS);
    };

    return {
        /** À appeler à chaque page affichée, avec l'utilisateur connecté (ou null). */
        setUser(next: number | null) {
            if (next === userId) return;
            subscription?.stop();
            subscription = null;
            if (timer !== null) deps.cancel(timer);
            timer = null;
            pending = false;
            userId = next;
            if (next !== null) subscription = deps.subscribe(next, onChange);
        },
        /** À appeler quand la page redevient visible : rattrape un changement survenu entre-temps. */
        resume() {
            if (pending && timer === null) flush();
        },
        stop() {
            this.setUser(null);
        },
    };
}

export type RealtimeConfig = { key: string; host: string; port: number; scheme: 'http' | 'https' };

/** Lit la configuration Reverb fournie au build ; null si le temps réel n'est pas configuré. */
export function realtimeConfig(env: Record<string, string | undefined>, location: { hostname: string; protocol: string }): RealtimeConfig | null {
    const key = env.VITE_REVERB_APP_KEY?.trim();
    if (!key) return null;
    const scheme = (env.VITE_REVERB_SCHEME?.trim() || location.protocol.replace(':', '')) === 'https' ? 'https' : 'http';
    const port = Number(env.VITE_REVERB_PORT) || (scheme === 'https' ? 443 : 80);

    return { key, host: env.VITE_REVERB_HOST?.trim() || location.hostname, port, scheme };
}
