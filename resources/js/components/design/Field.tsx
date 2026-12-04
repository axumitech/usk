import { AlertCircle } from 'lucide-react';
import { useId, type ReactElement, type ReactNode, cloneElement } from 'react';

/**
 * Champ de formulaire : libellé, aide, erreur près du champ, liaisons ARIA automatiques.
 */
export default function Field({
    label,
    help,
    error,
    required = false,
    className = '',
    children,
}: {
    label: ReactNode;
    help?: ReactNode;
    error?: string;
    required?: boolean;
    className?: string;
    children: ReactElement<Record<string, unknown>>;
}) {
    const id = useId();
    const controlId = (children.props.id as string | undefined) ?? `${id}-control`;
    const describedBy = [help && `${id}-help`, error && `${id}-error`].filter(Boolean).join(' ') || undefined;
    return (
        <div className={`ds-field ${className}`}>
            <label htmlFor={controlId}>
                {label}
                {required && (
                    <span className="ds-required" aria-hidden="true">
                        *
                    </span>
                )}
            </label>
            {cloneElement(children, {
                id: controlId,
                required: required || undefined,
                'aria-invalid': error ? true : undefined,
                'aria-describedby': describedBy,
            })}
            {help && (
                <span className="ds-help" id={`${id}-help`}>
                    {help}
                </span>
            )}
            {error && (
                <span className="ds-error" id={`${id}-error`} role="alert">
                    <AlertCircle size={15} aria-hidden="true" /> {error}
                </span>
            )}
        </div>
    );
}
