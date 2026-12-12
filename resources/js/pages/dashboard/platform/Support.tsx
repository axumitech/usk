import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import SupportAccessTable from '@/components/platform/SupportAccessTable';
import { hours, type SupportGrant } from '@/components/platform/supportAccess';
import { Link, useForm } from '@inertiajs/react';
import { History, LifeBuoy, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';

type Props = {
    enabled: boolean;
    durations: number[];
    active: { id: number; expires_at: string | null } | null;
    history: SupportGrant[];
    approvers: number;
};

function RequestForm({ durations }: { durations: number[] }) {
    const form = useForm({ reason: '', duration: durations[0] ?? 60, password: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/app/dashboard/platform/support', { preserveScroll: true, onSuccess: () => form.reset(), onError: () => form.reset('password') });
    };

    return (
        <form className="pf-form pf-form--narrow" onSubmit={submit}>
            <Field
                label="Motif de la demande"
                help="Ce que vous devez diagnostiquer ; il est transmis à l’université avec la demande."
                error={form.errors.reason}
                required
            >
                <textarea
                    className="ds-input"
                    rows={3}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(event) => form.setData('reason', event.target.value)}
                />
            </Field>
            <Field label="Durée" error={form.errors.duration} required>
                <select className="ds-input" value={form.data.duration} onChange={(event) => form.setData('duration', Number(event.target.value))}>
                    {durations.map((minutes) => (
                        <option key={minutes} value={minutes}>
                            {hours(minutes)}
                        </option>
                    ))}
                </select>
            </Field>
            <Field label="Mot de passe" help="Confirmation exigée pour toute demande d’accès." error={form.errors.password} required>
                <input
                    className="ds-input"
                    type="password"
                    autoComplete="current-password"
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.target.value)}
                />
            </Field>
            <Button type="submit" disabled={form.processing || form.data.reason.trim().length < 8 || form.data.password === ''}>
                Envoyer la demande
            </Button>
        </form>
    );
}

export default function Support({ enabled, durations, active, history, approvers }: Props) {
    const pending = history.find((grant) => grant.status === 'pending');

    return (
        <PlatformPage
            title="Accès d’assistance"
            description="Consulter l’espace d’administration de l’université pour diagnostiquer un problème, en lecture seule, après approbation par son administrateur. L’accès expire seul ; l’université peut le révoquer à tout moment."
        >
            {!enabled && (
                <p className="pf-notice is-warning" role="status">
                    Fonctionnalité désactivée sur ce serveur (SUPPORT_ACCESS_ENABLED=false) en attendant la validation de la procédure par
                    l’université.
                </p>
            )}

            <PlatformSection
                icon={<LifeBuoy size={20} />}
                title={active ? 'Accès en cours' : pending ? 'Demande en attente' : 'Nouvelle demande'}
                description={
                    active
                        ? 'Lecture seule : toute modification, tout fichier et tout export restent refusés ; chaque écran consulté est journalisé.'
                        : 'Rien n’est ouvert avant l’approbation d’un administrateur de l’université.'
                }
            >
                {active ? (
                    <div className="pf-actions">
                        <p className="pf-spaced">Jusqu’à {platformDate(active.expires_at)}.</p>
                        <Link href="/app/dashboard?espace=administration" className="ds-btn ds-btn--primary">
                            Ouvrir l’espace d’administration
                        </Link>
                        <Link
                            href={`/app/dashboard/platform/support/${active.id}/end`}
                            method="post"
                            as="button"
                            data={{ reason: 'Fin anticipée par le demandeur' }}
                            className="ds-btn ds-btn--secondary"
                        >
                            Terminer maintenant
                        </Link>
                    </div>
                ) : pending ? (
                    <div className="pf-actions">
                        <p className="pf-spaced">
                            Demande du {platformDate(pending.requested_at)} pour {hours(pending.minutes)}, en attente de l’université.
                        </p>
                        <Link
                            href={`/app/dashboard/platform/support/${pending.id}/end`}
                            method="post"
                            as="button"
                            data={{ reason: 'Demande annulée par son auteur' }}
                            className="ds-btn ds-btn--secondary"
                        >
                            Annuler la demande
                        </Link>
                    </div>
                ) : enabled ? (
                    <>
                        {approvers === 0 && (
                            <p className="pf-notice is-danger" role="status">
                                Aucun administrateur de l’université ne peut approuver : désignez-en un dans « Administrateurs ».
                            </p>
                        )}
                        <RequestForm durations={durations} />
                    </>
                ) : (
                    <p className="pf-empty">Les demandes seront possibles une fois la fonctionnalité activée.</p>
                )}
            </PlatformSection>

            <PlatformSection icon={<ShieldCheck size={20} />} title="Règles" description="Procédure : docs/platform/ACCES-ASSISTANCE.md.">
                <ul className="pf-bullets">
                    <li>Motif obligatoire et mot de passe confirmé ; l’université approuve ou refuse, avec un motif en cas de refus.</li>
                    <li>Durée de {durations.map(hours).join(', ')} au choix ; l’accès se ferme seul à l’échéance.</li>
                    <li>Lecture seule des écrans d’administration ; pièces justificatives, fichiers et exports exclus.</li>
                    <li>Demande, approbation, refus, révocation et chaque écran consulté sont journalisés.</li>
                </ul>
            </PlatformSection>

            <PlatformSection icon={<History size={20} />} title="Mes demandes" description="Les vingt dernières.">
                <SupportAccessTable grants={history} />
            </PlatformSection>
        </PlatformPage>
    );
}
