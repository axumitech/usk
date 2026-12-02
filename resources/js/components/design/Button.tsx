import { Link, type InertiaLinkProps } from '@inertiajs/react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'danger-outline';
type Common = { variant?: ButtonVariant; size?: 'md' | 'sm'; icon?: boolean; block?: boolean; className?: string; children?: ReactNode };

export function buttonClass({ variant = 'secondary', size = 'md', icon = false, block = false, className = '' }: Omit<Common, 'children'> = {}) {
    return ['ds-btn', `ds-btn--${variant}`, size === 'sm' && 'ds-btn--sm', icon && 'ds-btn--icon', block && 'ds-btn--block', className]
        .filter(Boolean)
        .join(' ');
}

/**
 * Bouton du design system. `loading` bloque la double soumission et annonce l'état.
 */
export function Button({
    variant,
    size,
    icon,
    block,
    className,
    loading = false,
    disabled,
    type = 'button',
    children,
    ...props
}: Common & ButtonHTMLAttributes<HTMLButtonElement> & { loading?: boolean }) {
    return (
        <button
            {...props}
            type={type}
            className={buttonClass({ variant, size, icon, block, className })}
            disabled={disabled || loading}
            aria-busy={loading || undefined}
        >
            {children}
        </button>
    );
}

/** Lien de navigation Inertia ayant l'apparence d'un bouton. */
export function ButtonLink({ variant, size, icon, block, className, children, ...props }: Common & InertiaLinkProps) {
    return (
        <Link {...props} className={buttonClass({ variant, size, icon, block, className })}>
            {children}
        </Link>
    );
}
