import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, Link, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import '../../../../css/dashboard/login-motion.css';

export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (processing) return;
        post(route('two-factor.verify'), { onError: () => setData('code', '') });
    };

    return (
        <Dashboard authPage>
            <Head title="Vérification en deux étapes" />
            <div className="usk-auth-form flex w-full items-center justify-center font-sans">
                <div className="usk-auth-panel w-full min-w-0">
                    <div className="mb-6 flex justify-center">
                        <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-emerald-500 via-emerald-600 to-teal-600 text-white">
                            <ShieldCheck size={30} aria-hidden="true" />
                        </div>
                    </div>
                    <div className="mb-6 text-center">
                        <h1 className="mb-1 text-2xl font-bold text-gray-800">Vérification en deux étapes</h1>
                        <p className="text-gray-600">
                            {recovery
                                ? 'Saisissez l’un de vos codes de secours. Il ne pourra plus être réutilisé.'
                                : 'Saisissez le code à 6 chiffres affiché par votre application d’authentification.'}
                        </p>
                    </div>
                    <form onSubmit={submit} className="space-y-5">
                        <div>
                            <label htmlFor="two-factor-code" className="mb-2 block text-sm font-medium text-gray-700">
                                {recovery ? 'Code de secours' : 'Code de vérification'}
                            </label>
                            <input
                                key={recovery ? 'recovery' : 'totp'}
                                id="two-factor-code"
                                name="code"
                                autoFocus
                                required
                                maxLength={32}
                                inputMode={recovery ? 'text' : 'numeric'}
                                autoComplete="one-time-code"
                                placeholder={recovery ? 'xxxxx-xxxxx' : '123456'}
                                value={data.code}
                                onChange={(event) => setData('code', event.target.value)}
                                aria-invalid={Boolean(errors.code) || undefined}
                                aria-describedby={errors.code ? 'two-factor-error' : undefined}
                                className="h-12 w-full rounded-xl border-2 border-gray-200 bg-gray-50 px-4 text-center text-lg font-semibold tracking-widest outline-none focus:border-emerald-500 focus:bg-white"
                            />
                            {errors.code && (
                                <p id="two-factor-error" className="mt-2 text-sm text-red-600" role="alert">
                                    {errors.code}
                                </p>
                            )}
                        </div>
                        <button type="submit" className="usk-login-submit" disabled={processing}>
                            {processing ? 'Vérification…' : 'Valider'}
                        </button>
                    </form>
                    <div className="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
                        <button
                            type="button"
                            className="text-emerald-700 hover:text-emerald-900"
                            onClick={() => {
                                setRecovery(!recovery);
                                setData('code', '');
                            }}
                        >
                            {recovery ? 'Utiliser l’application' : 'Utiliser un code de secours'}
                        </button>
                        <Link href={route('login.show')} className="text-gray-600 hover:text-gray-900">
                            Retour à la connexion
                        </Link>
                    </div>
                    <p className="mt-6 text-xs text-gray-500">Téléphone et codes de secours perdus ? Contactez l’administration de l’université pour faire vérifier votre identité.</p>
                </div>
            </div>
        </Dashboard>
    );
}
