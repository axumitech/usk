import { Eye, EyeOff, type LucideIcon } from 'lucide-react';
import { useState, type InputHTMLAttributes, type ReactNode } from 'react';
import '../../../../../css/dashboard/login-motion.css';

/**
 * Pièces communes aux écrans d'authentification (connexion, mot de passe oublié, nouveau mot de passe,
 * activation) : même logo, même titre, mêmes champs soulignés que la page de connexion.
 */
export function AuthPanel({ title, subtitle, children }: { title: string; subtitle?: ReactNode; children: ReactNode }) {
    return (
        <div className="usk-auth-form flex w-full items-center justify-center font-sans">
            <div className="usk-auth-panel w-full min-w-0">
                <div className="mb-6 flex justify-center">
                    <div className="flex h-20 w-20 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500 via-emerald-600 to-teal-600">
                        <img src="/assets/usk/logo.png" alt="Université Simon Kimbangu" className="h-full w-full object-contain p-1" />
                    </div>
                </div>
                <div className="mb-6 text-center">
                    <h1 className="mb-1 text-2xl font-bold text-gray-800">{title}</h1>
                    {subtitle && <p className="leading-relaxed text-gray-600">{subtitle}</p>}
                </div>
                {children}
            </div>
        </div>
    );
}

type FieldProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'className'> & {
    id: string;
    label: string;
    icon: LucideIcon;
    error?: string;
    revealable?: boolean;
};

export function AuthField({ id, label, icon: Icon, error, revealable = false, type = 'text', ...input }: FieldProps) {
    const [focused, setFocused] = useState(false);
    const [visible, setVisible] = useState(false);
    const errorId = `${id}-error`;

    return (
        <div>
            <div className={`relative ${revealable ? 'usk-login-password' : ''}`}>
                <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4">
                    <Icon
                        size={22}
                        strokeWidth={1.5}
                        aria-hidden="true"
                        className={`transition-colors duration-300 ${focused ? 'text-emerald-500' : 'text-gray-400'}`}
                    />
                </div>
                <label htmlFor={id} className="sr-only">
                    {label}
                </label>
                <input
                    id={id}
                    type={revealable && visible ? 'text' : type}
                    placeholder={label}
                    aria-invalid={Boolean(error)}
                    aria-describedby={error ? errorId : undefined}
                    {...input}
                    onFocus={() => setFocused(true)}
                    onBlur={() => setFocused(false)}
                    className={`w-full bg-transparent py-3.5 pl-12 text-gray-700 placeholder-gray-400 transition-all duration-300 outline-none ${
                        revealable ? 'pr-14' : 'pr-4'
                    } ${focused ? 'border-b-2 border-emerald-500' : 'border-b border-gray-300'}`}
                />
                {revealable && (
                    <button
                        type="button"
                        className="usk-login-eye"
                        aria-controls={id}
                        aria-label={visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                        onClick={() => setVisible(!visible)}
                    >
                        {visible ? <EyeOff key="hide" aria-hidden="true" /> : <Eye key="show" aria-hidden="true" />}
                    </button>
                )}
            </div>
            {error && (
                <p id={errorId} className="mt-1 text-sm text-red-500">
                    {error}
                </p>
            )}
        </div>
    );
}

export function AuthNotice({ tone = 'success', children }: { tone?: 'success' | 'info'; children: ReactNode }) {
    return (
        <p
            role="status"
            className={`mb-4 rounded-lg p-3 text-sm ${tone === 'success' ? 'bg-emerald-50 text-emerald-900' : 'bg-slate-100 text-slate-700'}`}
        >
            {children}
        </p>
    );
}

/** Indicateur de robustesse aligné sur la règle serveur : 8 caractères, une lettre, un chiffre. */
export function PasswordRules({ password }: { password: string }) {
    const rules = [
        { label: '8 caractères minimum', ok: password.length >= 8 },
        { label: 'Au moins une lettre', ok: /[A-Za-z]/.test(password) },
        { label: 'Au moins un chiffre', ok: /\d/.test(password) },
    ];

    return (
        <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs" aria-label="Règles du mot de passe">
            {rules.map((rule) => (
                <li key={rule.label} className={`flex items-center gap-1.5 ${rule.ok ? 'text-emerald-700' : 'text-gray-500'}`}>
                    <span aria-hidden="true" className={`inline-block h-1.5 w-1.5 rounded-full ${rule.ok ? 'bg-emerald-500' : 'bg-gray-300'}`} />
                    {rule.label}
                    <span className="sr-only">{rule.ok ? ' : respecté' : ' : à respecter'}</span>
                </li>
            ))}
        </ul>
    );
}
