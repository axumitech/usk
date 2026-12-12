import { FlashToast } from '@/components/admin/toast';
import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import PageHeader from '@/components/design/PageHeader';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import SupportAccessTable from '@/components/platform/SupportAccessTable';
import { hours, type SupportGrant } from '@/components/platform/supportAccess';
import { Head, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import '../../../../css/dashboard/platform.css';

type Decision = 'approve' | 'refuse' | 'revoke';
const LABELS: Record<Decision, { title: string; button: string; required: boolean }> = {
    approve: { title: 'Approuver en lecture seule', button: 'Approuver', required: false },
    refuse: { title: 'Refuser la demande', button: 'Refuser', required: true },
    revoke: { title: 'Révoquer l’accès', button: 'Révoquer maintenant', required: true },
};

function DecisionForm({ grant, decision, onDone }: { grant: SupportGrant; decision: Decision; onDone: () => void }) {
    const form = useForm({ reason: '' });
    const label = LABELS[decision];
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/app/dashboard/admin/support-access/${grant.id}/${decision}`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form className="pf-form" onSubmit={submit}>
            <Field label={label.required ? 'Motif' : 'Commentaire (facultatif)'} error={form.errors.reason} required={label.required}>
                <input
                    className="ds-input"
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) => form.setData('reason', event.target.value)}
                />
            </Field>
            <div className="pf-actions">
                <Button type="submit" disabled={form.processing || (label.required && form.data.reason.trim().length < 8)}>
                    {label.button}
                </Button>
                <button type="button" className="pf-link-button" onClick={onDone}>
                    Annuler
                </button>
            </div>
        </form>
    );
}

export default function SupportAccessIndex({ enabled, grants }: { enabled: boolean; grants: SupportGrant[] }) {
    const [open, setOpen] = useState<{ id: number; decision: Decision } | null>(null);

    return (
        <Dashboard>
            <Head title="Accès d’assistance" />
            <FlashToast />
            <div className="pf-page">
                <PageHeader
                    eyebrow="Administration système"
                    title="Accès d’assistance"
                    description="L’équipe technique de la plateforme peut demander à consulter cet espace pour diagnostiquer un problème. Vous décidez : l’accès est en lecture seule, limité dans le temps, révocable à tout moment, et chaque écran consulté est journalisé."
                />
                {!enabled && (
                    <p className="pf-notice is-warning" role="status">
                        Fonctionnalité désactivée sur ce serveur : aucune demande ne peut être faite ni approuvée.
                    </p>
                )}
                <section className="ds-card pf-section">
                    <SupportAccessTable
                        grants={grants}
                        actions={(grant) => {
                            const decisions: Decision[] =
                                grant.status === 'pending'
                                    ? enabled
                                        ? ['approve', 'refuse']
                                        : ['refuse']
                                    : grant.status === 'active'
                                      ? ['revoke']
                                      : [];
                            if (decisions.length === 0) return <span className="ds-muted">—</span>;
                            if (open?.id === grant.id) {
                                return (
                                    <div>
                                        <strong>{LABELS[open.decision].title}</strong>
                                        {open.decision === 'approve' && (
                                            <p className="ds-muted">L’accès s’ouvre maintenant pour {hours(grant.minutes)}.</p>
                                        )}
                                        <DecisionForm grant={grant} decision={open.decision} onDone={() => setOpen(null)} />
                                    </div>
                                );
                            }
                            return (
                                <div className="pf-actions">
                                    {decisions.map((decision) => (
                                        <button
                                            key={decision}
                                            type="button"
                                            className="pf-link-button"
                                            onClick={() => setOpen({ id: grant.id, decision })}
                                        >
                                            {LABELS[decision].button}
                                        </button>
                                    ))}
                                </div>
                            );
                        }}
                    />
                </section>
            </div>
        </Dashboard>
    );
}
