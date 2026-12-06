import FeedbackToast, { type ToastFeedback, type ToastTone } from '@/components/admin/FeedbackToast';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

// Un seul système de messages pour toute l'application : même place, même durée, 4 variantes, rouge seulement pour une vraie erreur.
const EVENT = 'usk:toast';
let sequence = 0;

export function showToast(message: string, tone: ToastTone = 'success', title?: string) {
    if (typeof window === 'undefined' || !message?.trim()) return;
    window.dispatchEvent(new CustomEvent<ToastFeedback>(EVENT, { detail: { id: ++sequence, message, tone, title } }));
}

/** Monté une fois à la racine : affiche le dernier message envoyé par showToast. */
export function ToastHost() {
    const [feedback, setFeedback] = useState<ToastFeedback | null>(null);
    useEffect(() => {
        const listener = (event: Event) => setFeedback((event as CustomEvent<ToastFeedback>).detail);
        window.addEventListener(EVENT, listener);
        return () => window.removeEventListener(EVENT, listener);
    }, []);
    const dismiss = useCallback(() => setFeedback(null), []);
    return feedback ? <FeedbackToast key={feedback.id} feedback={feedback} onDismiss={dismiss} /> : null;
}

/** Affiche le message de réussite renvoyé par le serveur (flash « success ») sous forme de toast. */
export function FlashToast({ when }: { when?: (message: string) => boolean }) {
    const flash = usePage<{ flash?: { success?: string | null } }>().props.flash;
    const message = flash?.success;
    useEffect(() => {
        if (message && (!when || when(message))) showToast(message, 'success');
        // Chaque réponse du serveur apporte un nouvel objet flash : le même texte peut donc réapparaître.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [flash]);
    return null;
}
