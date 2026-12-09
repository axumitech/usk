import { ChevronDown, type LucideIcon } from 'lucide-react';
import type { SelectHTMLAttributes } from 'react';

type LineSelectProps = SelectHTMLAttributes<HTMLSelectElement> & {
    icon: LucideIcon;
    value: string;
};

/** Underlined select matching the sign-up text fields: icon on the left, chevron on the right, emerald on focus. */
export default function LineSelect({ icon: Icon, value, className = '', children, ...props }: LineSelectProps) {
    return (
        <div className="group relative">
            <Icon
                className="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-gray-400 transition-colors duration-300 group-focus-within:text-emerald-500"
                strokeWidth={1.5}
                aria-hidden="true"
            />
            <select
                {...props}
                value={value}
                data-field-style="line"
                className={`w-full cursor-pointer appearance-none truncate border-0 border-b border-gray-300 bg-transparent py-3 pr-10 pl-11 transition-all duration-300 outline-none focus:border-b-2 focus:border-emerald-500 [&>option]:text-gray-700 ${value ? 'text-gray-700' : 'text-gray-400'} ${className}`}
            >
                {children}
            </select>
            <ChevronDown
                className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-gray-400 transition-colors duration-300 group-focus-within:text-emerald-500"
                aria-hidden="true"
            />
        </div>
    );
}
