import Alert from '@/components/design/Alert';
import { Button } from '@/components/design/Button';
import EmptyState from '@/components/design/EmptyState';
import PageHeader from '@/components/design/PageHeader';
import StatusBadge from '@/components/design/StatusBadge';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { labels } from '@/components/student/types';
import ConfirmDialog from '@/utils/sweetAlert';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, CalendarX2, CheckCircle2, Lock, OctagonAlert, TriangleAlert } from 'lucide-react';
import '../../../../css/dashboard/closure.css';

type Blocker = { key: string; label: string; count: number; action: string; samples: string[]; url: string };
type Props = {
    years: { id: number; title: string }[];
    year: { id: number; title: string; status: string } | null;
    report: {
        total: number;
        unresolved: number;
        statuses: Record<string, number>;
        without_curriculum: number;
        without_group: number;
        drafts: number;
        not_enrolled: number;
        blockers: Blocker[];
        can_close: boolean;
    } | null;
    canReopen: boolean;
};

export default function Closure({ years, year, report, canReopen }: Props) {
    const form = useForm({ reason: '' });
    const closing = year?.status === 'open';
    const reopening = year?.status === 'closed';
    const blockers = closing ? (report?.blockers ?? []) : [];
    const warnings = report
        ? [
              report.drafts > 0 && `${report.drafts} brouillon(s) de candidature ne pourront plus être transmis pour cette année.`,
              report.not_enrolled > 0 &&
                  `${report.not_enrolled} candidat(s) admis sans inscription annuelle : vérifiez qu’aucun dossier n’a été oublié.`,
              (report.without_curriculum > 0 || report.without_group > 0) &&
                  `${report.without_curriculum} inscription(s) sans maquette et ${report.without_group} sans groupe : vérifiez les contextes historiques.`,
          ].filter((value): value is string => Boolean(value))
        : [];
    const canSubmit = (closing && report?.can_close) || (reopening && canReopen);

    return (
        <Dashboard hideAppsNavigation>
            <Head title="Clôture administrative annuelle" />
            <main className="closure-page">
                <PageHeader
                    back={{ href: route('dashboard.admin.student-academic.administration'), label: 'Retour aux inscriptions' }}
                    title="Clôture administrative annuelle"
                    description="La clôture fige l’année : elle conserve les résultats et les écritures financières, et ne crée aucune inscription pour l’année suivante."
                    actions={
                        years.length > 0 && (
                            <label className="ds-field closure-year">
                                <span className="ds-label">Année académique</span>
                                <select
                                    value={year?.id ?? ''}
                                    onChange={(event) =>
                                        router.get(
                                            route('dashboard.admin.student-academic.closure'),
                                            { year: event.target.value },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {years.map((value) => (
                                        <option key={value.id} value={value.id}>
                                            {value.title}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )
                    }
                />

                {!year || !report ? (
                    <EmptyState icon={CalendarX2} title="Aucune année académique configurée.">
                        Créez une année académique avant de préparer sa clôture.
                    </EmptyState>
                ) : (
                    <div className="closure-layout">
                        <div className="ds-stack">
                            <section className="ds-card" aria-labelledby="closure-state">
                                <div className="ds-card__header">
                                    <div>
                                        <h2 id="closure-state">{year.title}</h2>
                                        <p>
                                            {report.total} inscription(s) annuelle(s) · {report.unresolved} situation(s) à résoudre
                                        </p>
                                    </div>
                                    <StatusBadge status={year.status} label={labels[year.status] || year.status} />
                                </div>
                                <dl className="ds-stats">
                                    {Object.entries(report.statuses).map(([status, count]) => (
                                        <div className="ds-stat" key={status}>
                                            <dt>{labels[status] || status}</dt>
                                            <dd>{count}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </section>

                            {closing && (
                                <section className="ds-card" aria-labelledby="closure-blockers">
                                    <div className="ds-card__header">
                                        <div>
                                            <h2 id="closure-blockers">Conditions obligatoires</h2>
                                            <p>Chaque situation doit être réglée ; le serveur refuse la clôture tant qu’il en reste une.</p>
                                        </div>
                                        {blockers.length > 0 ? (
                                            <StatusBadge tone="danger" label={`${blockers.length} bloquante(s)`} />
                                        ) : (
                                            <StatusBadge status="validated" label="Toutes remplies" />
                                        )}
                                    </div>
                                    {blockers.length ? (
                                        <ul className="ds-list closure-blockers">
                                            {blockers.map((blocker) => (
                                                <li key={blocker.key}>
                                                    <OctagonAlert className="closure-icon closure-icon--danger" aria-hidden="true" />
                                                    <div className="ds-list__body">
                                                        <strong>
                                                            {blocker.count} {blocker.label}
                                                        </strong>
                                                        <p>{blocker.action}</p>
                                                        {blocker.samples.length > 0 && (
                                                            <span className="ds-list__meta">
                                                                Exemples : {blocker.samples.join(', ')}
                                                                {blocker.count > blocker.samples.length ? '…' : ''}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <Link className="ds-btn ds-btn--secondary ds-btn--sm" href={blocker.url}>
                                                        Traiter <ArrowRight aria-hidden="true" />
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                    ) : (
                                        <Alert tone="success" title="Aucune situation bloquante.">
                                            L’année peut être clôturée après justification.
                                        </Alert>
                                    )}
                                </section>
                            )}

                            {warnings.length > 0 && (
                                <section className="ds-card" aria-labelledby="closure-warnings">
                                    <div className="ds-card__header">
                                        <div>
                                            <h2 id="closure-warnings">Avertissements</h2>
                                            <p>Ces points n’empêchent pas la clôture ; vérifiez-les avant de confirmer.</p>
                                        </div>
                                    </div>
                                    <ul className="ds-list">
                                        {warnings.map((warning) => (
                                            <li key={warning}>
                                                <TriangleAlert className="closure-icon closure-icon--warning" aria-hidden="true" />
                                                <div className="ds-list__body">
                                                    <p>{warning}</p>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            )}
                        </div>

                        <aside className="ds-card closure-summary" aria-labelledby="closure-summary">
                            <h2 id="closure-summary">{reopening ? 'Réouverture' : 'Résumé et confirmation'}</h2>
                            {closing && !report.can_close && (
                                <Alert tone="danger" title="Clôture impossible pour le moment.">
                                    Réglez les {blockers.length} condition(s) obligatoire(s) listées.
                                </Alert>
                            )}
                            {reopening && !canReopen && (
                                <Alert tone="info" title="Année clôturée.">
                                    Seule une autorité habilitée peut la rouvrir exceptionnellement.
                                </Alert>
                            )}
                            {!closing && !reopening && <Alert tone="info">Cette année n’est pas ouverte : aucune clôture n’est possible.</Alert>}
                            {canSubmit && (
                                <form
                                    className="ds-stack"
                                    onSubmit={async (event) => {
                                        event.preventDefault();
                                        const message = reopening
                                            ? `Rouvrir exceptionnellement l’année ${year.title} ?`
                                            : `Clôturer définitivement l’année ${year.title} ? Les inscriptions ne pourront plus être modifiées.`;
                                        if (!(await ConfirmDialog.confirm(message, reopening ? 'Réouverture' : 'Clôture de l’année')).isConfirmed)
                                            return;
                                        form.patch(route(`dashboard.admin.academic-years.${reopening ? 'open' : 'close'}`, year.id), {
                                            preserveScroll: true,
                                        });
                                    }}
                                >
                                    <p className="ds-muted">
                                        {reopening
                                            ? 'La réouverture est tracée avec sa justification.'
                                            : 'La clôture est tracée avec sa justification et l’auteur de la décision.'}
                                    </p>
                                    <label className="ds-field">
                                        <span className="ds-label">
                                            Justification{' '}
                                            <span className="ds-required" aria-hidden="true">
                                                *
                                            </span>
                                        </span>
                                        <textarea
                                            className="ds-input"
                                            required
                                            minLength={10}
                                            maxLength={1000}
                                            value={form.data.reason}
                                            aria-invalid={form.errors.reason ? true : undefined}
                                            onChange={(event) => form.setData('reason', event.target.value)}
                                        />
                                        <span className="ds-help">10 caractères minimum.</span>
                                    </label>
                                    {Object.values(form.errors).map((error) => (
                                        <Alert key={error} tone="danger" role="alert">
                                            {error}
                                        </Alert>
                                    ))}
                                    <Button type="submit" variant={reopening ? 'secondary' : 'danger'} block loading={form.processing}>
                                        {reopening ? (
                                            'Rouvrir exceptionnellement'
                                        ) : (
                                            <>
                                                <Lock aria-hidden="true" /> Clôturer l’année
                                            </>
                                        )}
                                    </Button>
                                </form>
                            )}
                            {closing && report.can_close && !form.processing && (
                                <p className="closure-ready">
                                    <CheckCircle2 aria-hidden="true" /> Conditions remplies
                                </p>
                            )}
                        </aside>
                    </div>
                )}
            </main>
        </Dashboard>
    );
}
