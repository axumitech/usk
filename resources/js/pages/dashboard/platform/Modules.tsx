import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { useForm } from '@inertiajs/react';
import { PauseCircle, PlayCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { PlatformModule } from './types';

function ModuleRow({ module }: { module: PlatformModule }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ operation: module.paused ? 'resume' : 'pause', reason: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, operation: module.paused ? 'resume' : 'pause' }));
        form.post(`/app/dashboard/platform/modules/${module.key}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };
    return (
        <li className={`pf-module${module.paused ? 'is-paused' : ''}`}>
            <div className="pf-module__main">
                <div>
                    <strong>{module.name}</strong>
                    <span className="ds-muted">{module.description}</span>
                    {module.paused && (
                        <span className="pf-module__pause">
                            En pause depuis le {platformDate(module.since)}
                            {module.by ? ` · ${module.by}` : ''} — « {module.reason} »
                        </span>
                    )}
                </div>
                <span className={`ds-badge ds-badge--${module.paused ? 'warning' : 'success'}`}>{module.paused ? 'En pause' : 'Ouvert'}</span>
                <Button variant={module.paused ? 'primary' : 'secondary'} size="sm" onClick={() => setOpen((value) => !value)} aria-expanded={open}>
                    {module.paused ? <PlayCircle size={16} aria-hidden="true" /> : <PauseCircle size={16} aria-hidden="true" />}
                    {module.paused ? 'Rouvrir' : 'Mettre en pause'}
                </Button>
            </div>
            {open && (
                <form className="pf-inline-form" onSubmit={submit}>
                    <Field
                        label={module.paused ? 'Motif de la réouverture' : 'Motif de la pause (visible par les utilisateurs)'}
                        error={form.errors.reason}
                        required
                    >
                        <input
                            className="ds-input"
                            minLength={8}
                            required
                            value={form.data.reason}
                            placeholder={
                                module.paused ? 'Ex. : correction terminée et vérifiée' : 'Ex. : correction du calcul des soldes, retour vers 15 h'
                            }
                            onChange={(event) => form.setData('reason', event.target.value)}
                        />
                    </Field>
                    <Button type="submit" variant={module.paused ? 'primary' : 'danger'} loading={form.processing}>
                        {module.paused ? 'Confirmer la réouverture' : 'Confirmer la pause'}
                    </Button>
                    <Button variant="ghost" onClick={() => setOpen(false)}>
                        Annuler
                    </Button>
                </form>
            )}
        </li>
    );
}

export default function Modules({ modules }: { modules: PlatformModule[] }) {
    return (
        <PlatformPage
            title="Modules"
            description="Mettre un module en pause pendant une réparation, puis le rouvrir. Les données ne sont jamais touchées."
        >
            <PlatformSection
                icon={<PauseCircle size={20} />}
                title="Modules de l’application"
                description="Une pause ferme les pages du module à tous les comptes, sauf au vôtre. Le motif s’affiche aux utilisateurs."
            >
                <ul className="pf-modules">
                    {modules.map((module) => (
                        <ModuleRow key={module.key} module={module} />
                    ))}
                </ul>
            </PlatformSection>
        </PlatformPage>
    );
}
