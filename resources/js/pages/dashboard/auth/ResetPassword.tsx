import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { AuthField, AuthPanel, PasswordRules } from '@/components/section/dashboard/auth/AuthFormKit';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, AtSign, KeyRound, LockKeyhole, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';

export default function ResetPassword({ token, email }: { token?: string; email?: string | null }) {
    const { data, setData, post, processing, errors, setError, clearErrors } = useForm({
        token,
        email: email || '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (processing) return;
        if (data.password !== data.password_confirmation) {
            setError('password_confirmation', 'Les mots de passe ne correspondent pas.');
            return;
        }
        clearErrors('password_confirmation');
        post(route('password.update'), { preserveScroll: true, onError: () => setData('password_confirmation', '') });
    };

    return (
        <Dashboard authPage>
            <Head title="Nouveau mot de passe" />
            <AuthPanel title="Nouveau mot de passe" subtitle="Choisissez le mot de passe qui protégera votre espace.">
                <form onSubmit={handleSubmit} className="space-y-5" data-login-feedback="idle">
                    <AuthField
                        id="reset-email"
                        name="email"
                        type="email"
                        label="Adresse email"
                        icon={AtSign}
                        autoComplete="username"
                        required
                        readOnly={Boolean(email)}
                        value={data.email}
                        error={errors.email}
                        onChange={(event) => setData('email', event.target.value)}
                    />
                    <div>
                        <AuthField
                            id="reset-password"
                            name="password"
                            type="password"
                            label="Nouveau mot de passe"
                            icon={LockKeyhole}
                            revealable
                            autoComplete="new-password"
                            autoCapitalize="none"
                            spellCheck={false}
                            required
                            autoFocus={Boolean(email)}
                            value={data.password}
                            error={errors.password}
                            onChange={(event) => setData('password', event.target.value)}
                        />
                        <PasswordRules password={data.password} />
                    </div>
                    <AuthField
                        id="reset-password-confirmation"
                        name="password_confirmation"
                        type="password"
                        label="Confirmer le mot de passe"
                        icon={KeyRound}
                        revealable
                        autoComplete="new-password"
                        autoCapitalize="none"
                        spellCheck={false}
                        required
                        value={data.password_confirmation}
                        error={errors.password_confirmation}
                        onChange={(event) => setData('password_confirmation', event.target.value)}
                    />
                    {errors.token && (
                        <p role="alert" className="text-sm text-red-500">
                            {errors.token}
                        </p>
                    )}
                    <button type="submit" className="usk-login-submit" disabled={processing}>
                        <span className="usk-login-submit-icon" aria-hidden="true">
                            <ShieldCheck />
                        </span>
                        {processing ? 'Enregistrement…' : 'Enregistrer le mot de passe'}
                    </button>
                </form>
                <div className="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <Link href={route('password.request')} className="text-gray-600 transition-colors hover:text-gray-900">
                        Lien expiré ? En demander un autre
                    </Link>
                    <Link
                        href={route('login.show')}
                        className="inline-flex items-center gap-1.5 font-medium text-emerald-600 transition-colors hover:text-emerald-800"
                    >
                        <ArrowLeft size={16} aria-hidden="true" /> Connexion
                    </Link>
                </div>
            </AuthPanel>
        </Dashboard>
    );
}
