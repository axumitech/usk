import Pagination from '@/components/admin/Pagination';
import Alert from '@/components/design/Alert';
import { Button } from '@/components/design/Button';
import EmptyState from '@/components/design/EmptyState';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, RefreshCw, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import '../../../../css/dashboard/academic-results.css';
import '../../../../css/dashboard/accounts.css';
import '../../../../css/dashboard/student-academic.css';
import '../../../../css/student-portal.css';

type Entry = {
    id: number;
    name: string;
    matricule: string | null;
    level: string;
    faculty: string;
    program: string | null;
    group: string | null;
    department: string | null;
    groups: { id: number; name: string }[];
    missing: string[];
};
type Props = {
    years: { id: number; title: string; status: string }[];
    year: { id: number; title: string; status: string } | null;
    categories: { key: string; label: string; count: number }[];
    category: string;
    entries: { data: Entry[]; total: number } | null;
    missingOfferings: { program: string; level: string; students: number; courses: string[] }[];
};

const prefix = 'dashboard.admin.student-academic.interventions.';
const guidance: Record<string, string> = {
    curriculum: 'Rattachez ou publiez la maquette du programme : l’inscription aux cours se fait ensuite automatiquement.',
    group: 'Plusieurs groupes sont possibles : choisissez celui des étudiants sélectionnés.',
    orientation: 'Le choix appartient à l’étudiant dans son espace. Vous pouvez aussi le décider depuis son dossier, avec un motif.',
    registrations: 'Lancez la mise à jour. Un cours reste en attente lorsque son prérequis officiel n’est pas validé.',
    courses: 'Vérifiez que les enseignements de la maquette sont publiés, puis lancez la mise à jour.',
};

export default function Interventions({ years, year, categories, category, entries, missingOfferings }: Props) {
    const page = usePage<{ flash?: { success?: string }; errors: Record<string, string> }>();
    const form = useForm<{ enrollments: number[]; class_id: string; reason: string; category: string }>({
        enrollments: [],
        class_id: '',
        reason: '',
        category,
    });
    const [checked, setChecked] = useState<number[]>([]);
    const rows = useMemo(() => entries?.data ?? [], [entries]);
    const selected = rows.filter((entry) => checked.includes(entry.id));
    // Only the groups open to every selected student can be proposed.
    const groups = selected.length
        ? selected[0].groups.filter((group) => selected.every((entry) => entry.groups.some(({ id }) => id === group.id)))
        : [];
    const open = year?.status === 'open';
    const submit = (action: 'synchronise' | 'group') => {
        if (!year) return;
        form.transform((data) => ({ ...data, category, enrollments: selected.map(({ id }) => id) }));
        form.post(route(prefix + action, year.id), {
            preserveScroll: true,
            onSuccess: () => {
                setChecked([]);
                form.reset('reason', 'class_id');
            },
        });
    };
    const error = page.props.errors && Object.values(page.props.errors)[0];

    return (
        <Dashboard hideAppsNavigation>
            <Head title="Suivi pédagogique" />
            <main className="student-portal academic-administration results-workspace accounts-workspace">
                <header className="ds-page-header">
                    <div>
                        <h1>Suivi pédagogique</h1>
                        <p>Les étudiants confirmés dont le parcours demande encore une action de la scolarité.</p>
                    </div>
                    <label className="ds-field" style={{ minWidth: 200 }}>
                        <span className="ds-label">Année académique</span>
                        <select
                            value={year?.id ?? ''}
                            onChange={(event) => router.get(route(prefix + 'index'), { year: event.target.value, category })}
                        >
                            {years.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.title}
                                </option>
                            ))}
                        </select>
                    </label>
                </header>
                {page.props.flash?.success && (
                    <Alert tone="success" role="status">
                        {page.props.flash.success}
                    </Alert>
                )}
                {error && (
                    <Alert tone="danger" role="alert">
                        {error}
                    </Alert>
                )}
                <nav className="ds-tabs" aria-label="Situations à traiter">
                    {categories.map((item) => (
                        <Link
                            key={item.key}
                            href={route(prefix + 'index', { year: year?.id, category: item.key })}
                            aria-current={item.key === category ? 'page' : undefined}
                            preserveScroll
                        >
                            {item.label}
                            <span className={`ds-count${item.count > 0 ? 'ds-count--alert' : ''}`} aria-label={`${item.count} étudiant(s)`}>
                                {item.count}
                            </span>
                        </Link>
                    ))}
                </nav>
                <section className="ds-card" aria-labelledby="intervention-list">
                    <div className="ds-card__header">
                        <div>
                            <h2 id="intervention-list" className="ds-section-title">
                                <Users size={18} aria-hidden="true" /> {categories.find(({ key }) => key === category)?.label}
                            </h2>
                            <p>{guidance[category]}</p>
                        </div>
                    </div>
                    {rows.length === 0 ? (
                        <EmptyState icon={CheckCircle2} title="Aucun étudiant dans cette situation.">
                            Rien à traiter ici pour {year?.title ?? 'cette année'}. Consultez les autres onglets.
                        </EmptyState>
                    ) : (
                        <>
                            <div className="ds-table-wrap">
                                <table className="ds-table interventions-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                <input
                                                    type="checkbox"
                                                    aria-label="Tout sélectionner"
                                                    checked={selected.length === rows.length}
                                                    onChange={(event) => setChecked(event.target.checked ? rows.map(({ id }) => id) : [])}
                                                />
                                            </th>
                                            <th scope="col">Étudiant</th>
                                            <th scope="col">Parcours</th>
                                            <th scope="col">Situation</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((entry) => (
                                            <tr key={entry.id}>
                                                <td>
                                                    <input
                                                        type="checkbox"
                                                        aria-label={`Sélectionner ${entry.name}`}
                                                        checked={checked.includes(entry.id)}
                                                        onChange={(event) =>
                                                            setChecked(
                                                                event.target.checked
                                                                    ? [...checked, entry.id]
                                                                    : checked.filter((id) => id !== entry.id),
                                                            )
                                                        }
                                                    />
                                                </td>
                                                <td>
                                                    <Link href={route('dashboard.admin.student-academic.administration', { academic: entry.id })}>
                                                        {entry.name}
                                                    </Link>
                                                    <small>{entry.matricule ?? 'Matricule en attente'}</small>
                                                </td>
                                                <td>
                                                    {entry.level}
                                                    <small>{entry.program ?? entry.faculty}</small>
                                                </td>
                                                <td>
                                                    {entry.group ?? 'Sans groupe'} · {entry.department ?? 'Sans département'}
                                                    {entry.missing.length > 0 && <small>À inscrire : {entry.missing.join(', ')}</small>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {entries && <Pagination value={entries} />}
                            {open ? (
                                <form
                                    className="ds-toolbar interventions-actions"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        submit(category === 'group' ? 'group' : 'synchronise');
                                    }}
                                >
                                    {category === 'group' && (
                                        <label className="ds-field">
                                            <span className="ds-label">Groupe</span>
                                            <select
                                                required
                                                value={form.data.class_id}
                                                onChange={(event) => form.setData('class_id', event.target.value)}
                                            >
                                                <option value="">
                                                    {selected.length === 0
                                                        ? 'Sélectionnez d’abord des étudiants'
                                                        : groups.length
                                                          ? 'Choisir un groupe'
                                                          : 'Aucun groupe commun disponible'}
                                                </option>
                                                {groups.map((group) => (
                                                    <option key={group.id} value={group.id}>
                                                        {group.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                    <label className="ds-field">
                                        <span className="ds-label">Motif (10 caractères minimum)</span>
                                        <input
                                            className="ds-input"
                                            required
                                            minLength={10}
                                            maxLength={1000}
                                            value={form.data.reason}
                                            onChange={(event) => form.setData('reason', event.target.value)}
                                        />
                                    </label>
                                    <Button type="submit" variant="primary" loading={form.processing} disabled={selected.length === 0}>
                                        <RefreshCw aria-hidden="true" />
                                        {category === 'group' ? 'Affecter au groupe' : 'Mettre à jour les inscriptions'} ({selected.length})
                                    </Button>
                                </form>
                            ) : (
                                <Alert tone="info">L’année n’est pas ouverte : consultation uniquement.</Alert>
                            )}
                        </>
                    )}
                </section>
                {missingOfferings.length > 0 && (
                    <section className="ds-card" aria-labelledby="missing-offerings" style={{ marginTop: 16 }}>
                        <div className="ds-card__header">
                            <div>
                                <h2 id="missing-offerings">Enseignements obligatoires non publiés</h2>
                                <p>Leur publication inscrira automatiquement les étudiants concernés.</p>
                            </div>
                        </div>
                        <ul className="ds-list">
                            {missingOfferings.map((item) => (
                                <li key={item.program + item.level}>
                                    <strong>
                                        {item.program} · {item.level}
                                    </strong>{' '}
                                    ({item.students} étudiant{item.students > 1 ? 's' : ''}) : {item.courses.join(', ')}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </main>
        </Dashboard>
    );
}
