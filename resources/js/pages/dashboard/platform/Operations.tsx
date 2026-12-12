import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { RefreshCw, ShieldCheck } from 'lucide-react';

export default function Operations() {
    const cache = useForm({ reason: '' });

    return (
        <PlatformPage title="Opérations" description="Opérations de maintenance sans effet sur les données. Chacune est enregistrée avec son motif.">
            <PlatformSection
                icon={<ShieldCheck size={20} />}
                title="Droits d’accès"
                description="À faire après une mise à jour des fonctions ou des permissions, si un compte ne voit pas ce qu’il devrait voir."
            >
                <form
                    className="pf-form pf-form--narrow"
                    onSubmit={(event) => {
                        event.preventDefault();
                        cache.post('/app/dashboard/platform/permission-cache', { preserveScroll: true, onSuccess: () => cache.reset() });
                    }}
                >
                    <Field label="Motif" error={cache.errors.reason} required>
                        <input
                            className="ds-input"
                            required
                            minLength={8}
                            value={cache.data.reason}
                            onChange={(e) => cache.setData('reason', e.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant="secondary" loading={cache.processing}>
                        <RefreshCw size={16} aria-hidden="true" /> Recharger les droits
                    </Button>
                </form>
            </PlatformSection>
        </PlatformPage>
    );
}
