import { Inbox, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** État vide : ce qui manque, pourquoi, et la prochaine action lorsqu'elle existe. */
export default function EmptyState({ title, children, icon: Icon = Inbox, action }: { title: string; children?: ReactNode; icon?: LucideIcon; action?: ReactNode }) {
    return (
        <div className="ds-empty">
            <Icon aria-hidden="true" />
            <strong>{title}</strong>
            {children && <p>{children}</p>}
            {action}
        </div>
    );
}
