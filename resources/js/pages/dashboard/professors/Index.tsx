import Pagination from '@/components/admin/Pagination';
import { Button } from '@/components/design/Button';
import StatusBadge from '@/components/design/StatusBadge';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import AssignmentForm from '@/components/teaching/AssignmentForm';
import ProfessorAvatar from '@/components/teaching/ProfessorAvatar';
import ProfessorForm from '@/components/teaching/ProfessorForm';
import { professorName, type Professor, type TeachingCourse, type Year } from '@/components/teaching/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { BookOpen, Mail, Pencil, Phone, Plus, Search, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import '../../../../css/dashboard/professor-portraits.css';
import '../../../../css/dashboard/teaching.css';

type Props = {
    professors: { data: Professor[]; total: number };
    filters: { q?: string; status?: string };
    stats: { total: number; active: number; assignments: number };
    catalog: TeachingCourse[];
    years: Year[];
    canAssign: boolean;
    canManageProfiles: boolean;
    faculties: { id: number; name: string }[];
    canInvite: boolean;
    flash?: { success?: string };
};
export default function ProfessorsIndex() {
    const props = usePage<Props>().props;
    const [q, setQ] = useState(props.filters.q ?? '');
    const [status, setStatus] = useState(props.filters.status ?? '');
    const [editing, setEditing] = useState<Professor | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [assigning, setAssigning] = useState<Professor | null>(null);
    const search = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('dashboard.admin.professors.index'), { q, status: status || undefined }, { preserveState: true, replace: true });
    };
    return (
        <Dashboard hideAppsNavigation>
            <Head title="Enseignants" />
            <div className="teaching-page professor-directory">
                <header className="professor-heading">
                    <h1>Enseignants</h1>
                    {props.canManageProfiles && (
                        <button
                            className="admin-primary"
                            onClick={() => {
                                setEditing(null);
                                setFormOpen(true);
                            }}
                        >
                            <Plus size={17} /> Ajouter un enseignant
                        </button>
                    )}
                </header>
                <div className="teaching-stats">
                    <div>
                        <Users size={21} />
                        <strong>{props.stats.total}</strong>
                        <span>Enseignants</span>
                    </div>
                    <div>
                        <Users size={21} />
                        <strong>{props.stats.active}</strong>
                        <span>Actifs</span>
                    </div>
                    <div>
                        <BookOpen size={21} />
                        <strong>{props.stats.assignments}</strong>
                        <span>Affectations</span>
                    </div>
                </div>
                {props.flash?.success && (
                    <p className="teaching-feedback" role="status">
                        {props.flash.success}
                    </p>
                )}
                <form onSubmit={search} className="teaching-search">
                    <label>
                        <span className="sr-only">Rechercher un enseignant</span>
                        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nom, email ou spécialité…" />
                    </label>
                    <label>
                        <span className="sr-only">Statut</span>
                        <select value={status} onChange={(e) => setStatus(e.target.value)}>
                            <option value="">Tous les statuts</option>
                            <option value="active">Actifs</option>
                            <option value="inactive">Inactifs</option>
                        </select>
                    </label>
                    <button className="admin-secondary" type="submit">
                        <Search size={16} /> Rechercher
                    </button>
                </form>
                {props.professors.data.length ? (
                    <div className="ds-table-wrap professor-table" data-dashboard-panel="q status page">
                        <table className="ds-table">
                            <caption className="ds-visually-hidden">Enseignants ({props.professors.data.length} sur cette page)</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Enseignant</th>
                                    <th scope="col" className="professor-col-contact">
                                        Contact
                                    </th>
                                    <th scope="col" className="ds-num">
                                        Affectations
                                    </th>
                                    <th scope="col">État</th>
                                    <th scope="col">
                                        <span className="ds-visually-hidden">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {props.professors.data.map((professor) => (
                                    <tr key={professor.id}>
                                        <td>
                                            <div className="professor-identity">
                                                <ProfessorAvatar name={professorName(professor)} photoUrl={professor.photo_url} />
                                                <div>
                                                    <Link className="professor-name" href={route('dashboard.admin.professors.show', professor.id)}>
                                                        {professorName(professor)}
                                                    </Link>
                                                    {professor.speciality && <small>{professor.speciality}</small>}
                                                </div>
                                            </div>
                                        </td>
                                        <td className="professor-col-contact">
                                            {professor.email && (
                                                <a className="professor-contact" href={`mailto:${professor.email}`}>
                                                    <Mail size={14} aria-hidden="true" /> {professor.email}
                                                </a>
                                            )}
                                            {professor.phone && (
                                                <a className="professor-contact" href={`tel:${professor.phone}`}>
                                                    <Phone size={14} aria-hidden="true" /> {professor.phone}
                                                </a>
                                            )}
                                        </td>
                                        <td className="ds-num">{professor.offerings_count ?? 0}</td>
                                        <td>
                                            <StatusBadge status={professor.is_active ? 'active' : 'inactive'} />
                                        </td>
                                        <td>
                                            <div className="professor-actions">
                                                {props.canAssign && professor.is_active && (
                                                    <Button size="sm" onClick={() => setAssigning(professor)}>
                                                        <Plus aria-hidden="true" /> Affecter un cours
                                                    </Button>
                                                )}
                                                {props.canManageProfiles && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        aria-label={`Modifier ${professorName(professor)}`}
                                                        onClick={() => {
                                                            setEditing(professor);
                                                            setFormOpen(true);
                                                        }}
                                                    >
                                                        <Pencil aria-hidden="true" /> Modifier
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="teaching-empty" data-dashboard-panel="q status page">
                        <Users size={36} />
                        <h2>Aucun enseignant trouvé.</h2>
                        <p>{props.canManageProfiles ? 'Ajoutez un enseignant ou ajustez votre recherche.' : 'Ajustez votre recherche.'}</p>
                    </div>
                )}
                <Pagination value={props.professors} />
            </div>
            {props.canManageProfiles && formOpen && (
                <ProfessorForm
                    faculties={props.faculties}
                    canInvite={props.canInvite}
                    professor={editing ?? undefined}
                    onClose={() => setFormOpen(false)}
                />
            )}
            {assigning && (
                <AssignmentForm
                    courses={props.catalog}
                    professors={[assigning]}
                    years={props.years}
                    fixedProfessor={assigning}
                    onClose={() => setAssigning(null)}
                />
            )}
        </Dashboard>
    );
}
