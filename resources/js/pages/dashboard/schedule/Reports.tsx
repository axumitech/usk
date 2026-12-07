import Pagination from '@/components/admin/Pagination';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { dateLabel, localDate } from '@/lib/scheduleDates';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import '../../../../css/dashboard/student-academic.css';
import '../../../../css/student-portal.css';

type Totals = { recorded: number; present: number | null; late: number | null; excused: number | null; absent: number | null };
type Filters = { year?: string; group?: string; course?: string; teacher?: string; student?: string; matricule?: string; from?: string; to?: string };
type Choice = { id: number; label: string };
export default function Reports({
    total,
    filters,
    rows,
    years,
    courses = [],
    teachers = [],
    groups = [],
}: {
    total: Totals;
    filters: Filters;
    rows: { data: (Totals & { id: number; starts_at: string; course: string })[] };
    years: { id: number; title: string }[];
    courses?: Choice[];
    teachers?: Choice[];
    groups?: (Choice & { level_id?: number })[];
}) {
    const [form, setForm] = useState(filters);
    const splitLevels = new Set(groups.map((group) => group.level_id)).size < groups.length;
    const rate = Number(total.recorded)
        ? new Intl.NumberFormat('fr-FR', { style: 'percent', maximumFractionDigits: 1 }).format(
              (Number(total.present) + Number(total.late)) / Number(total.recorded),
          )
        : '—';
    const base = route('dashboard.admin.schedule.reports');
    const date = (value: string) => dateLabel(localDate(value.replace(' ', 'T') + (value.includes('Z') ? '' : 'Z')));
    return (
        <Dashboard>
            <Head title="Rapports de présence" />
            <main className="student-portal academic-administration">
                <header className="directory-heading">
                    <div>
                        <h1>Rapports de présence</h1>
                        <p>Appels enregistrés des séances terminées.</p>
                    </div>
                    <a className="ds-btn ds-btn--secondary" href={route('dashboard.admin.schedule.reports', { ...filters, format: 'csv' })}>
                        Exporter en CSV
                    </a>
                </header>
                <form
                    className="ds-filters"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(base, form);
                    }}
                >
                    <label>
                        Année
                        <select value={form.year ?? ''} onChange={(e) => setForm({ ...form, year: e.target.value })}>
                            <option value="">Toutes</option>
                            {years.map((y) => (
                                <option key={y.id} value={y.id}>
                                    {y.title}
                                </option>
                            ))}
                        </select>
                    </label>
                    {(
                        [
                            ['course', 'Cours', 'Tous', courses],
                            ['teacher', 'Enseignant', 'Tous', teachers],
                            ['group', 'Groupe', 'Tous', groups],
                        ] as const
                    )
                        // Le filtre « Groupe » n'apparaît que si un niveau est partagé en plusieurs groupes.
                        .filter(([key]) => key !== 'group' || splitLevels || Boolean(form.group))
                        .map(([key, label, all, choices]) => (
                        <label key={key}>
                            {label}
                            <select value={form[key] ?? ''} onChange={(e) => setForm({ ...form, [key]: e.target.value })}>
                                <option value="">{all}</option>
                                {choices.map((choice) => (
                                    <option key={choice.id} value={choice.id}>
                                        {choice.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    ))}
                    <label>
                        Matricule
                        <input
                            value={form.matricule ?? ''}
                            placeholder="Ex. DR0001"
                            onChange={(e) => setForm({ ...form, matricule: e.target.value })}
                        />
                    </label>
                    <label>
                        Du
                        <input type="date" value={form.from ?? ''} onChange={(e) => setForm({ ...form, from: e.target.value })} />
                    </label>
                    <label>
                        Au
                        <input type="date" value={form.to ?? ''} onChange={(e) => setForm({ ...form, to: e.target.value })} />
                    </label>
                    <div className="ds-filters__actions">
                        <button className="ds-btn ds-btn--primary">Filtrer</button>
                        <Link className="ds-btn ds-btn--ghost" href={base}>
                            Réinitialiser
                        </Link>
                    </div>
                </form>
                <section className="portal-panel">
                    <h2>Assiduité · {rate}</h2>
                    <p>
                        {total.recorded} saisies · {total.present ?? 0} présences · {total.late ?? 0} retards · {total.excused ?? 0} absences
                        justifiées · {total.absent ?? 0} absences non justifiées.
                    </p>
                    <p>
                        Le taux rapporte les présences et retards aux lignes saisies. Les créneaux annulés et les appels non renseignés sont exclus.
                    </p>
                    {rows.data.length ? (
                        <div className="academic-table-scroll">
                            <table className="academic-table">
                                <thead>
                                    <tr>
                                        <th>Cours</th>
                                        <th>Date</th>
                                        <th>Présents</th>
                                        <th>Retards</th>
                                        <th>Justifiées</th>
                                        <th>Absents</th>
                                    </tr>
                                </thead>
                                <tbody data-dashboard-panel="">
                                    {rows.data.map((row) => (
                                        <tr key={row.id}>
                                            <td>{row.course}</td>
                                            <td>{date(row.starts_at)}</td>
                                            <td>{row.present}</td>
                                            <td>{row.late}</td>
                                            <td>{row.excused}</td>
                                            <td>{row.absent}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p data-dashboard-panel="">Aucun appel sur ce périmètre.</p>
                    )}
                    <Pagination value={rows} />
                </section>
            </main>
        </Dashboard>
    );
}
