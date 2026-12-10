import PageHeading from '@/components/admin/PageHeading';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, Link, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { type FormEvent } from 'react';

/** Revalidation avant une opération sensible (lot E). */
export default function TwoFactorConfirm({ warning }: { warning?: string | null }) {
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (processing) return;
        post(route('dashboard.account.two-factor.verify.store'), { onError: () => setData('code', '') });
    };

    return (
        <Dashboard>
            <Head title="Confirmer votre identité" />
            <PageHeading
                title="Confirmer votre identité"
                description="Les opérations sensibles demandent un code récent de votre application d’authentification."
            />
            {warning && (
                <p className="account-alert" role="alert">
                    {warning}
                </p>
            )}
            <div className="account-page">
                <section className="ds-card account-card account-password account-two-factor" aria-labelledby="step-up-title">
                    <h2 id="step-up-title">
                        <ShieldCheck size={19} aria-hidden="true" /> Code de vérification
                    </h2>
                    <form onSubmit={submit} className="account-two-factor__form">
                        <label>
                            Code à 6 chiffres (ou code de secours)
                            <input
                                name="code"
                                autoFocus
                                inputMode="text"
                                autoComplete="one-time-code"
                                required
                                maxLength={32}
                                value={data.code}
                                onChange={(event) => setData('code', event.target.value)}
                                aria-invalid={Boolean(errors.code) || undefined}
                            />
                            {errors.code && <small className="account-error">{errors.code}</small>}
                        </label>
                        <div className="account-two-factor__actions">
                            <button className="ds-btn ds-btn--primary" disabled={processing}>
                                {processing ? 'Vérification…' : 'Confirmer'}
                            </button>
                            <Link href={route('dashboard.index')} className="ds-btn">
                                Annuler
                            </Link>
                        </div>
                        <p className="account-note">
                            Après confirmation, vous revenez à la page précédente : relancez l’opération. La confirmation vaut quelques minutes.
                        </p>
                    </form>
                </section>
            </div>
        </Dashboard>
    );
}
