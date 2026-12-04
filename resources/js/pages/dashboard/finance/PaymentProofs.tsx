import Pagination from '@/components/admin/Pagination';
import { Button } from '@/components/design/Button';
import EmptyState from '@/components/design/EmptyState';
import PageHeader from '@/components/design/PageHeader';
import StatusBadge from '@/components/design/StatusBadge';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { money } from '@/components/student/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, FileCheck2, Search } from 'lucide-react';
import '../../../../css/dashboard/finance.css';
import '../../../../css/dashboard/student-academic.css';
import '../../../../css/student-portal.css';

type Proof = {
    id: number;
    student: string;
    matricule: string | null;
    faculty: string;
    year: string;
    kind_label: string;
    amount_cents: number;
    currency: string;
    reference: string;
    submitted_at: string;
    second_check: boolean;
    account_url: string;
};

type Props = {
    rows: { data: Proof[]; total: number; links: { url: string | null; label: string; active: boolean }[] };
    filters: { q?: string };
};

const date = new Intl.DateTimeFormat('fr-CD', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Africa/Kinshasa' });

export default function PaymentProofs({ rows, filters }: Props) {
    const index = route('dashboard.admin.finance.proofs.index');

    return (
        <Dashboard hideAppsNavigation>
            <Head title="Justificatifs de paiement" />
            <div className="student-portal finance-workspace academic-administration">
                <PageHeader
                    back={{ href: route('dashboard.admin.finance.index'), label: 'Finances' }}
                    title="Justificatifs de paiement"
                    description="Vérifiez les versements déclarés par les étudiants depuis leur compte."
                    actions={<StatusBadge tone={rows.total ? 'warning' : 'success'} label={`${rows.total} à traiter`} />}
                />
                <form
                    key={filters.q}
                    className="ds-card ds-toolbar"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const q = String(new FormData(event.currentTarget).get('q') ?? '').trim();
                        router.get(index, q ? { q } : {});
                    }}
                >
                    <label className="ds-field">
                        <span className="ds-label">Nom ou matricule</span>
                        <input className="ds-input" type="search" name="q" maxLength={150} defaultValue={filters.q} />
                    </label>
                    <Button type="submit">
                        <Search aria-hidden="true" /> Rechercher
                    </Button>
                </form>
                <section aria-label="Justificatifs en attente">
                    {rows.data.length ? (
                        <>
                            <div className="ds-table-wrap proof-table">
                                <table className="ds-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Étudiant</th>
                                            <th scope="col">Versement déclaré</th>
                                            <th scope="col">Reçu le</th>
                                            <th scope="col">Étape</th>
                                            <th scope="col">
                                                <span className="ds-visually-hidden">Action</span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.data.map((row) => (
                                            <tr key={row.id}>
                                                <td>
                                                    <strong>{row.student}</strong>
                                                    <small>{[row.matricule, row.faculty, row.year].filter(Boolean).join(' · ')}</small>
                                                </td>
                                                <td>
                                                    <strong>{money(row.amount_cents, row.currency)}</strong>
                                                    <small>
                                                        {row.kind_label} · {row.reference}
                                                    </small>
                                                </td>
                                                <td>
                                                    <time dateTime={row.submitted_at}>{date.format(new Date(row.submitted_at))}</time>
                                                </td>
                                                <td>
                                                    <StatusBadge
                                                        status={row.second_check ? 'under_review' : 'to_process'}
                                                        label={row.second_check ? 'Second contrôle' : 'À vérifier'}
                                                    />
                                                </td>
                                                <td>
                                                    <Link
                                                        className="ds-btn ds-btn--secondary ds-btn--sm"
                                                        href={row.account_url}
                                                        aria-label={`Examiner le justificatif ${row.reference} de ${row.student}`}
                                                    >
                                                        Examiner <ArrowRight aria-hidden="true" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <Pagination value={rows} />
                        </>
                    ) : (
                        <EmptyState
                            icon={FileCheck2}
                            title={filters.q ? 'Aucun justificatif en attente pour cette recherche.' : 'Aucun justificatif en attente de traitement.'}
                        >
                            {filters.q
                                ? 'Vérifiez le nom ou le matricule saisi.'
                                : 'Les nouveaux versements déclarés par les étudiants apparaîtront ici.'}
                        </EmptyState>
                    )}
                </section>
            </div>
        </Dashboard>
    );
}
