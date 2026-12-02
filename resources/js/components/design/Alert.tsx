import { AlertTriangle, CheckCircle2, Info, XCircle } from 'lucide-react';
import type { ReactNode } from 'react';

const icons = { info: Info, success: CheckCircle2, warning: AlertTriangle, danger: XCircle };

export default function Alert({ tone = 'info', title, children, role }: { tone?: keyof typeof icons; title?: ReactNode; children?: ReactNode; role?: 'alert' | 'status' }) {
    const Icon = icons[tone];
    return (
        <div className={`ds-alert ds-alert--${tone}`} role={role}>
            <Icon aria-hidden="true" />
            <div>
                {title && <strong>{title}</strong>}
                {children}
            </div>
        </div>
    );
}
