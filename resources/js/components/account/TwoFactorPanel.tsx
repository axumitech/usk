import { useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';

export type TwoFactorState = {
    enabled: boolean;
    required: boolean;
    qrCode: string | null;
    secret: string | null;
    remainingRecoveryCodes: number;
    recoveryCodes: string[] | null;
};

const BASE = '/app/dashboard/account/two-factor';

function PasswordField({ value, onChange, error }: { value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <label>
            Mot de passe actuel
            <input
                type="password"
                required
                autoComplete="current-password"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={Boolean(error) || undefined}
            />
            {error && <small className="account-error">{error}</small>}
        </label>
    );
}

function CodeField({ label, value, onChange, error }: { label: string; value: string; onChange: (value: string) => void; error?: string }) {
    return (
        <label>
            {label}
            <input
                inputMode="text"
                autoComplete="one-time-code"
                required
                maxLength={32}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={Boolean(error) || undefined}
            />
            {error && <small className="account-error">{error}</small>}
        </label>
    );
}

export default function TwoFactorPanel({ state }: { state: TwoFactorState }) {
    const [action, setAction] = useState<'codes' | 'disable' | null>(null);
    const begin = useForm({ current_password: '' });
    const confirm = useForm({ code: '' });
    const codes = useForm({ current_password: '' });
    const disable = useForm({ current_password: '', code: '' });
    const options = { preserveScroll: true };

    const submitBegin = (event: FormEvent) => {
        event.preventDefault();
        begin.post(BASE, { ...options, onSuccess: () => begin.reset() });
    };
    const submitConfirm = (event: FormEvent) => {
        event.preventDefault();
        confirm.post(`${BASE}/confirm`, { ...options, onSuccess: () => confirm.reset() });
    };
    const submitCodes = (event: FormEvent) => {
        event.preventDefault();
        codes.post(`${BASE}/recovery-codes`, { ...options, onSuccess: () => (codes.reset(), setAction(null)) });
    };
    const submitDisable = (event: FormEvent) => {
        event.preventDefault();
        disable.delete(BASE, { ...options, onSuccess: () => (disable.reset(), setAction(null)) });
    };

    return (
        <section className="ds-card account-card account-password account-two-factor" aria-labelledby="two-factor-title">
            <h2 id="two-factor-title">
                <ShieldCheck size={19} aria-hidden="true" /> Vérification en deux étapes
            </h2>
            <p className="account-note">
                {state.enabled
                    ? 'Active : à chaque connexion, un code de votre application d’authentification est demandé après le mot de passe.'
                    : 'Protège votre compte même si votre mot de passe est volé. Utilisez une application d’authentification (Google Authenticator, Microsoft Authenticator, FreeOTP…).'}
            </p>
            {state.required && !state.enabled && (
                <p className="account-alert" role="alert">
                    Votre fonction exige cette protection pour accéder au tableau de bord.
                </p>
            )}

            {state.recoveryCodes && (
                <div className="account-recovery" role="status">
                    <strong>Codes de secours : notez-les maintenant, ils ne seront plus affichés.</strong>
                    <p className="account-note">Chaque code ne sert qu’une fois, si vous n’avez plus votre téléphone. Conservez-les hors de l’ordinateur.</p>
                    <ol>
                        {state.recoveryCodes.map((code) => (
                            <li key={code}>
                                <code>{code}</code>
                            </li>
                        ))}
                    </ol>
                </div>
            )}

            {!state.enabled && !state.qrCode && (
                <form onSubmit={submitBegin} className="account-two-factor__form">
                    <PasswordField value={begin.data.current_password} onChange={(value) => begin.setData('current_password', value)} error={begin.errors.current_password} />
                    <button className="ds-btn ds-btn--primary" disabled={begin.processing}>
                        {begin.processing ? 'Préparation…' : 'Activer'}
                    </button>
                </form>
            )}

            {!state.enabled && state.qrCode && (
                <form onSubmit={submitConfirm} className="account-two-factor__form">
                    <p>1. Scannez ce QR code avec votre application d’authentification.</p>
                    <img className="account-two-factor__qr" src={state.qrCode} width={220} height={220} alt="QR code de configuration de l’application d’authentification" />
                    {state.secret && (
                        <p className="account-note">
                            Impossible de scanner ? Saisissez cette clé : <code className="account-two-factor__secret">{state.secret.match(/.{1,4}/g)?.join(' ')}</code>
                        </p>
                    )}
                    <CodeField label="2. Saisissez le code à 6 chiffres affiché" value={confirm.data.code} onChange={(value) => confirm.setData('code', value)} error={confirm.errors.code} />
                    <button className="ds-btn ds-btn--primary" disabled={confirm.processing}>
                        {confirm.processing ? 'Vérification…' : 'Confirmer et activer'}
                    </button>
                </form>
            )}

            {state.enabled && (
                <>
                    <p className="account-note">Codes de secours restants : {state.remainingRecoveryCodes}</p>
                    <div className="account-two-factor__actions">
                        <button type="button" className="ds-btn" onClick={() => setAction(action === 'codes' ? null : 'codes')}>
                            Nouveaux codes de secours
                        </button>
                        <button type="button" className="ds-btn" onClick={() => setAction(action === 'disable' ? null : 'disable')}>
                            {state.required ? 'Changer de téléphone' : 'Désactiver'}
                        </button>
                    </div>
                    {action === 'codes' && (
                        <form onSubmit={submitCodes} className="account-two-factor__form">
                            <PasswordField value={codes.data.current_password} onChange={(value) => codes.setData('current_password', value)} error={codes.errors.current_password} />
                            <button className="ds-btn ds-btn--primary" disabled={codes.processing}>
                                Générer de nouveaux codes
                            </button>
                        </form>
                    )}
                    {action === 'disable' && (
                        <form onSubmit={submitDisable} className="account-two-factor__form">
                            <PasswordField value={disable.data.current_password} onChange={(value) => disable.setData('current_password', value)} error={disable.errors.current_password} />
                            <CodeField label="Code de l’application ou code de secours" value={disable.data.code} onChange={(value) => disable.setData('code', value)} error={disable.errors.code} />
                            {state.required && <p className="account-note">Votre fonction l’exige : vous devrez configurer le nouveau téléphone aussitôt après.</p>}
                            <button className="ds-btn ds-btn--danger" disabled={disable.processing}>
                                Désactiver la vérification en deux étapes
                            </button>
                        </form>
                    )}
                </>
            )}
        </section>
    );
}
