import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { UserCog } from 'lucide-react';

export default function Administrators() {
    const delegation = useForm({ email: '', operation: 'grant', reason: '', current_password: '' });

    return (
        <PlatformPage
            title="Administrateurs"
            description="Désigner ou retirer le compte qui gère l’université au quotidien. Le compte doit être dédié, vérifié, sans rôle académique ni dossier étudiant."
        >
            <PlatformSection
                icon={<UserCog size={20} />}
                title="Administrateur de l’université"
                description="Au moins un administrateur institutionnel est toujours conservé."
            >
                <form
                    className="pf-form pf-form--narrow"
                    onSubmit={(event) => {
                        event.preventDefault();
                        delegation.post('/app/dashboard/platform/administrators', {
                            preserveScroll: true,
                            onFinish: () => delegation.reset('current_password'),
                        });
                    }}
                >
                    <Field label="Adresse e-mail du compte (vérifié)" error={delegation.errors.email} required>
                        <input
                            type="email"
                            className="ds-input"
                            required
                            value={delegation.data.email}
                            onChange={(e) => delegation.setData('email', e.target.value)}
                        />
                    </Field>
                    <Field label="Opération" error={delegation.errors.operation} required>
                        <select
                            className="ds-input"
                            value={delegation.data.operation}
                            onChange={(e) => delegation.setData('operation', e.target.value)}
                        >
                            <option value="grant">Désigner comme administrateur</option>
                            <option value="revoke">Retirer le rôle d’administrateur</option>
                        </select>
                    </Field>
                    <Field label="Motif" error={delegation.errors.reason} required>
                        <input
                            className="ds-input"
                            required
                            minLength={8}
                            value={delegation.data.reason}
                            onChange={(e) => delegation.setData('reason', e.target.value)}
                        />
                    </Field>
                    <Field label="Votre mot de passe" error={delegation.errors.current_password} required>
                        <input
                            type="password"
                            autoComplete="current-password"
                            className="ds-input"
                            required
                            value={delegation.data.current_password}
                            onChange={(e) => delegation.setData('current_password', e.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant="primary" loading={delegation.processing}>
                        Confirmer
                    </Button>
                </form>
            </PlatformSection>
        </PlatformPage>
    );
}
