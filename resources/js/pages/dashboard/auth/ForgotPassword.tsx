import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { AuthField, AuthNotice, AuthPanel } from '@/components/section/dashboard/auth/AuthFormKit';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, AtSign, Send } from 'lucide-react';
import type { FormEvent } from 'react';

export default function ForgotPassword({ status }: { status?: string }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        if (processing) return;
        post(route('password.email'), { preserveScroll: true });
    };

    return (
        <Dashboard authPage>
            <Head title="Mot de passe oublié" />
            <AuthPanel
                title="Mot de passe oublié"
                subtitle="Saisissez votre adresse email : nous vous enverrons un lien pour choisir un nouveau mot de passe."
            >
                {status && !errors.email && <AuthNotice>{status}</AuthNotice>}
                <form onSubmit={handleSubmit} className="space-y-5" data-login-feedback="idle">
                    <AuthField
                        id="reset-request-email"
                        name="email"
                        type="email"
                        label="Adresse email"
                        icon={AtSign}
                        autoComplete="email"
                        required
                        autoFocus
                        value={data.email}
                        error={errors.email}
                        onChange={(event) => setData('email', event.target.value)}
                    />
                    <button type="submit" className="usk-login-submit" disabled={processing}>
                        <span className="usk-login-submit-icon" aria-hidden="true">
                            <Send />
                        </span>
                        {processing ? 'Envoi en cours…' : status ? 'Renvoyer le lien' : 'Envoyer le lien'}
                    </button>
                </form>
                <p className="mt-6 text-center text-xs leading-relaxed text-gray-500">
                    Le lien est valable 60 minutes. Sans email reçu, vérifiez vos courriers indésirables.
                </p>
                <div className="mt-6 text-center">
                    <Link
                        href={route('login.show')}
                        className="inline-flex items-center gap-2 font-medium text-emerald-600 transition-colors duration-200 hover:text-emerald-800"
                    >
                        <ArrowLeft size={16} aria-hidden="true" /> Retour à la connexion
                    </Link>
                </div>
            </AuthPanel>
        </Dashboard>
    );
}
