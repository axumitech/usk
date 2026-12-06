import Alert from '@/components/design/Alert';
import { Button, ButtonLink } from '@/components/design/Button';
import EmptyState from '@/components/design/EmptyState';
import Field from '@/components/design/Field';
import PageHeader from '@/components/design/PageHeader';
import StatusBadge from '@/components/design/StatusBadge';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, useForm, usePage } from '@inertiajs/react';
import { GraduationCap, Send } from 'lucide-react';
import RectorDashboard, { type RectorProps } from './RectorDashboard';

type Props = {
    title: string;
    programs?: { id: number; code: string; name: string; is_active: boolean; students: number }[];
    promotions?: { id: number; name: string }[];
} & Partial<RectorProps>;

export default function Delegation({ title, indicators, years, report, programs, promotions }: Props) {
    const form = useForm({ promotion: promotions?.[0]?.id ?? 0, message: '' });
    const flash = (usePage().props as { flash?: { success?: string | null } }).flash?.success;
    return (
        <Dashboard>
            <Head title={title} />
            {indicators && years ? (
                <RectorDashboard indicators={indicators} years={years} report={report ?? null} />
            ) : (
                <div className="ds-page delegation-page">
                    <PageHeader
                        eyebrow={programs ? 'Direction de département' : 'Représentation de promotion'}
                        title={programs ? 'Programmes de vos départements' : 'Message à votre promotion'}
                        description={
                            programs
                                ? 'Programmes où vos départements sont proposés, et vos étudiants de l’année en cours.'
                                : 'Transmettez une information aux étudiants confirmés de votre promotion. Votre espace étudiant reste accessible à tout moment.'
                        }
                        actions={
                            promotions && (
                                <ButtonLink href="/app/dashboard/student" variant="secondary">
                                    <GraduationCap size={17} aria-hidden="true" /> Mon espace étudiant
                                </ButtonLink>
                            )
                        }
                    />
                    {programs && (
                        <section className="ds-card" aria-labelledby="department-programs">
                            <div className="ds-card__header">
                                <h2 id="department-programs">
                                    {programs.length} programme{programs.length > 1 ? 's' : ''}
                                </h2>
                            </div>
                            {programs.length ? (
                                <ul className="ds-list">
                                    {programs.map((program) => (
                                        <li key={program.id}>
                                            <div className="ds-list__body">
                                                <strong>{program.name}</strong>
                                                <span className="ds-list__meta">
                                                    {program.students} étudiant{program.students > 1 ? 's' : ''} de votre département cette année
                                                </span>
                                            </div>
                                            <StatusBadge status={program.is_active ? 'active' : 'inactive'} />
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <EmptyState title="Aucun programme rattaché">
                                    Aucun programme ne propose encore vos départements. Le décanat les ajoute aux niveaux où l’étudiant choisit son département.
                                </EmptyState>
                            )}
                        </section>
                    )}
                    {promotions && (
                        <section className="ds-card" aria-labelledby="promotion-message">
                            <div className="ds-card__header">
                                <h2 id="promotion-message">Nouveau message</h2>
                            </div>
                            {flash && (
                                <Alert tone="success" role="status">
                                    {flash}
                                </Alert>
                            )}
                            {promotions.length ? (
                                <form
                                    className="delegation-form"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        form.post('/app/dashboard/delegation/promotion', {
                                            preserveScroll: true,
                                            onSuccess: () => form.reset('message'),
                                        });
                                    }}
                                >
                                    {promotions.length > 1 ? (
                                        <Field label="Promotion" required error={form.errors.promotion}>
                                            <select
                                                className="ds-input"
                                                value={form.data.promotion}
                                                onChange={(e) => form.setData('promotion', Number(e.target.value))}
                                            >
                                                {promotions.map((p) => (
                                                    <option key={p.id} value={p.id}>
                                                        {p.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    ) : (
                                        <p className="delegation-recipient">
                                            Destinataires : <strong>{promotions[0].name}</strong>
                                        </p>
                                    )}
                                    <Field
                                        label="Message"
                                        required
                                        error={form.errors.message}
                                        help={`${form.data.message.length} / 500 caractères — au moins 5.`}
                                    >
                                        <textarea
                                            className="ds-input"
                                            rows={5}
                                            minLength={5}
                                            maxLength={500}
                                            value={form.data.message}
                                            onChange={(e) => form.setData('message', e.target.value)}
                                        />
                                    </Field>
                                    <Button type="submit" variant="primary" loading={form.processing}>
                                        <Send size={17} aria-hidden="true" /> Envoyer à ma promotion
                                    </Button>
                                </form>
                            ) : (
                                <EmptyState title="Aucune promotion active">
                                    Votre mandat de représentation n’est rattaché à aucune promotion ouverte cette année.
                                </EmptyState>
                            )}
                        </section>
                    )}
                </div>
            )}
        </Dashboard>
    );
}
