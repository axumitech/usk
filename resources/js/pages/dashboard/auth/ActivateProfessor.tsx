import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { AuthField, AuthNotice, AuthPanel, PasswordRules } from '@/components/section/dashboard/auth/AuthFormKit';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, GraduationCap, KeyRound, LockKeyhole } from 'lucide-react';

type Invitation = { name: string; email: string; action: string };

export default function ActivateProfessor({ invitation }: { invitation: Invitation | null }) {
    const form = useForm({ password: '', password_confirmation: '' });

    return (
        <Dashboard authPage>
            <Head title="Activation du compte enseignant" />
            <AuthPanel
                title="Activer mon espace enseignant"
                subtitle={invitation ? `${invitation.name} · ${invitation.email}` : 'Ce lien d’invitation n’est plus valable.'}
            >
                {invitation ? (
                    <form
                        className="space-y-5"
                        data-login-feedback="idle"
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (!form.processing) form.post(invitation.action);
                        }}
                    >
                        <div>
                            <AuthField
                                id="activation-password"
                                name="password"
                                type="password"
                                label="Mot de passe"
                                icon={LockKeyhole}
                                revealable
                                required
                                minLength={8}
                                autoComplete="new-password"
                                value={form.data.password}
                                error={form.errors.password}
                                onChange={(event) => form.setData('password', event.target.value)}
                            />
                            <PasswordRules password={form.data.password} />
                        </div>
                        <AuthField
                            id="activation-password-confirmation"
                            name="password_confirmation"
                            type="password"
                            label="Confirmer le mot de passe"
                            icon={KeyRound}
                            revealable
                            required
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            error={form.errors.password_confirmation}
                            onChange={(event) => form.setData('password_confirmation', event.target.value)}
                        />
                        {Object.entries(form.errors)
                            .filter(([field]) => field !== 'password' && field !== 'password_confirmation')
                            .map(([field, error]) => (
                                <p className="text-sm text-red-500" role="alert" key={field}>
                                    {error}
                                </p>
                            ))}
                        <button type="submit" className="usk-login-submit" disabled={form.processing}>
                            <span className="usk-login-submit-icon" aria-hidden="true">
                                <GraduationCap />
                            </span>
                            {form.processing ? 'Activation…' : 'Activer mon compte'}
                        </button>
                    </form>
                ) : (
                    <AuthNotice tone="info">
                        Ce lien a expiré ou a déjà été utilisé. Contactez la scolarité pour recevoir une nouvelle invitation.
                    </AuthNotice>
                )}
                <div className="mt-6 text-center">
                    <Link
                        href={route('login.show')}
                        className="inline-flex items-center gap-2 font-medium text-emerald-600 transition-colors duration-200 hover:text-emerald-800"
                    >
                        <ArrowLeft size={16} aria-hidden="true" /> Aller à la connexion
                    </Link>
                </div>
            </AuthPanel>
        </Dashboard>
    );
}
