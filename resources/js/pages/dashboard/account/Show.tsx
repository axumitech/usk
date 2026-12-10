import TwoFactorPanel, { type TwoFactorState } from '@/components/account/TwoFactorPanel';
import FeedbackToast from '@/components/admin/FeedbackToast';
import PageHeading from '@/components/admin/PageHeading';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';

type Account = {
    name: string;
    email: string;
    phone: string | null;
    role: string;
    roles: string[];
    affiliation: string | null;
    initials: string;
};

export default function AccountShow({ account, success, warning, twoFactor }: { account: Account; success?: string; warning?: string; twoFactor: TwoFactorState }) {
    const [notice, setNotice] = useState<string | null>(success ?? null);
    useEffect(() => setNotice(success ?? null), [success]);
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/app/dashboard/account/password', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    return (
        <Dashboard>
            <Head title="Mon compte" />
            {notice && <FeedbackToast feedback={{ id: 0, tone: 'success', message: notice }} onDismiss={() => setNotice(null)} />}
            <PageHeading title="Mon compte" description="Vos informations, votre mot de passe et la vérification en deux étapes." />
            {warning && (
                <p className="account-alert" role="alert">
                    {warning}
                </p>
            )}
            <div className="account-page">
                <section className="ds-card account-card">
                    <span className="usk-user-menu__avatar is-large" aria-hidden="true">
                        {account.initials}
                    </span>
                    <div>
                        <h2>{account.name}</h2>
                        <div className="usk-user-menu__badges">
                            {account.roles.map((role) => (
                                <span key={role}>{role}</span>
                            ))}
                        </div>
                        <dl>
                            <div>
                                <dt>Adresse de connexion</dt>
                                <dd>{account.email}</dd>
                            </div>
                            {account.affiliation && (
                                <div>
                                    <dt>Rattachement</dt>
                                    <dd>{account.affiliation}</dd>
                                </div>
                            )}
                            {account.phone && (
                                <div>
                                    <dt>Téléphone</dt>
                                    <dd>{account.phone}</dd>
                                </div>
                            )}
                        </dl>
                        <p className="account-note">Pour changer votre nom ou votre fonction, adressez-vous à l’administrateur.</p>
                    </div>
                </section>
                <form className="ds-card account-card account-password" onSubmit={submit}>
                    <h2>
                        <KeyRound size={19} aria-hidden="true" /> Changer le mot de passe
                    </h2>
                    {(['current_password', 'password', 'password_confirmation'] as const).map((field) => (
                        <label key={field}>
                            {field === 'current_password'
                                ? 'Mot de passe actuel'
                                : field === 'password'
                                  ? 'Nouveau mot de passe'
                                  : 'Confirmer le nouveau'}
                            <input
                                type="password"
                                required
                                autoComplete={field === 'current_password' ? 'current-password' : 'new-password'}
                                value={form.data[field]}
                                onChange={(event) => form.setData(field, event.target.value)}
                                aria-invalid={Boolean(form.errors[field]) || undefined}
                            />
                            {form.errors[field] && <small className="account-error">{form.errors[field]}</small>}
                        </label>
                    ))}
                    <p className="account-note">8 caractères minimum, avec des lettres et des chiffres.</p>
                    <button className="ds-btn ds-btn--primary" disabled={form.processing}>
                        {form.processing ? 'Enregistrement…' : 'Enregistrer le mot de passe'}
                    </button>
                </form>
                <TwoFactorPanel state={twoFactor} />
            </div>
        </Dashboard>
    );
}
