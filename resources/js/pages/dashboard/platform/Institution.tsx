import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import type { Institution as InstitutionData } from './types';

export default function Institution({ institution }: { institution: InstitutionData | null }) {
    const identity = useForm({
        name: institution?.name ?? '',
        code: institution?.code ?? '',
        acronym: institution?.acronym ?? '',
        revision: institution?.revision ?? 0,
        reason: '',
    });

    return (
        <PlatformPage
            title="Établissement"
            description="Identité officielle de l’université. Chaque modification est enregistrée avec son motif et signalée dans le rapport de sécurité."
        >
            <PlatformSection icon={<Building2 size={20} />} title="Identité officielle" description="Nom officiel, code et sigle de l’université.">
                <form
                    className="pf-form pf-form--narrow"
                    onSubmit={(event) => {
                        event.preventDefault();
                        identity.transform((data) => ({ ...data, revision: institution?.revision ?? 0 }));
                        identity.put('/app/dashboard/platform/institution', { preserveScroll: true, onSuccess: () => identity.reset('reason') });
                    }}
                >
                    <Field label="Nom de l’établissement" error={identity.errors.name} required>
                        <input className="ds-input" required value={identity.data.name} onChange={(e) => identity.setData('name', e.target.value)} />
                    </Field>
                    <div className="pf-form__row">
                        <Field label="Code" error={identity.errors.code} required>
                            <input
                                className="ds-input"
                                required
                                value={identity.data.code}
                                onChange={(e) => identity.setData('code', e.target.value)}
                            />
                        </Field>
                        <Field label="Sigle" error={identity.errors.acronym}>
                            <input className="ds-input" value={identity.data.acronym} onChange={(e) => identity.setData('acronym', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Motif de la modification" error={identity.errors.reason ?? identity.errors.revision} required>
                        <input
                            className="ds-input"
                            required
                            minLength={8}
                            value={identity.data.reason}
                            onChange={(e) => identity.setData('reason', e.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant="primary" loading={identity.processing}>
                        Enregistrer l’établissement
                    </Button>
                </form>
            </PlatformSection>
        </PlatformPage>
    );
}
