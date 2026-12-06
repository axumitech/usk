import { CheckCircle2, CircleAlert, Info, TriangleAlert, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import '../../../css/dashboard/feedback-toast.css';
export type ToastTone = 'success' | 'info' | 'warning' | 'error';
export type ToastFeedback = { id: number; message: string; tone: ToastTone; title?: string };
// One look for every confirmation: same place, same duration, red only for a real failure.
const variants: Record<ToastTone, { icon: typeof Info; title: string; role: 'status' | 'alert' }> = {
    success: { icon: CheckCircle2, title: 'C’est fait', role: 'status' },
    info: { icon: Info, title: 'Information', role: 'status' },
    warning: { icon: TriangleAlert, title: 'Attention', role: 'status' },
    error: { icon: CircleAlert, title: 'Action impossible', role: 'alert' },
};
export default function FeedbackToast({ feedback, onDismiss }: { feedback: ToastFeedback; onDismiss: () => void }) {
    const [paused, setPaused] = useState(false);
    useEffect(() => {
        if (paused) return;
        const timeout = window.setTimeout(onDismiss, feedback.tone === 'error' ? 9000 : 5500);
        return () => window.clearTimeout(timeout);
    }, [feedback.id, feedback.tone, paused, onDismiss]);
    if (typeof document === 'undefined') return null;
    const variant = variants[feedback.tone] ?? variants.info;
    const Icon = variant.icon;
    return createPortal(
        <div
            className={`dashboard-feedback-toast is-${feedback.tone}`}
            role={variant.role}
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
            onFocusCapture={() => setPaused(true)}
            onBlurCapture={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) setPaused(false);
            }}
        >
            <span className="feedback-toast-icon">
                <Icon size={22} strokeWidth={1.6} />
            </span>
            <div>
                <strong>{feedback.title ?? variant.title}</strong>
                <p>{feedback.message}</p>
            </div>
            <button type="button" onClick={onDismiss} aria-label="Fermer le message">
                <X size={17} />
            </button>
        </div>,
        document.body,
    );
}
