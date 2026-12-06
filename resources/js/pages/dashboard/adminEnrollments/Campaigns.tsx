import AdminModal from '@/components/admin/AdminModal';
import DeleteConfirmation from '@/components/admin/DeleteConfirmation';
import FeedbackToast from '@/components/admin/FeedbackToast';
import PageHeading from '@/components/admin/PageHeading';
import Pagination from '@/components/admin/Pagination';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarRange, Lock, LockOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import '../../../../css/admin-enrollments.css';

type Fields = {
    academic_program_id: number;
    academic_year_id: number;
    level_id: number;
    is_open: boolean;
    opens_on: string | null;
    closes_on: string | null;
};
type Campaign = Fields & { id: number; additional_documents: string[] | null };
type Props = {
    level: { id: number; title: string } | null;
    programs: { id: number; name: string; levels: { id: number; title: string }[] }[];
    years: { id: number; title: string }[];
    campaigns: { data: Campaign[]; links: { url: string | null; label: string; active: boolean }[] };
    success?: string;
};

const base = '/app/dashboard/admin/enrollments/campaigns';
const day = (value: string | null) => (value ? value.slice(0, 10) : '');
const display = (value: string | null) => (value ? new Date(`${value.slice(0, 10)}T12:00:00`).toLocaleDateString('fr-FR') : null);

/** Open = accepting applications today; scheduled = open later; closed otherwise. */
function campaignState(campaign: Campaign): { label: string; tone: 'success' | 'warning' | 'neutral' } {
    const today = new Date().toISOString().slice(0, 10);
    if (!campaign.is_open) return { label: 'Fermée', tone: 'neutral' };
    if (campaign.opens_on && day(campaign.opens_on) > today) return { label: 'Programmée', tone: 'warning' };
    if (campaign.closes_on && day(campaign.closes_on) < today) return { label: 'Terminée', tone: 'neutral' };
    return { label: 'Ouverte', tone: 'success' };
}

export default function Campaigns({ level, programs, years, campaigns, success }: Props) {
    const [editing, setEditing] = useState<Campaign | 'new' | null>(null);
    const [removing, setRemoving] = useState<Campaign | null>(null);
    const [notice, setNotice] = useState<string | null>(success ?? null);
    useEffect(() => setNotice(success ?? null), [success]);
    const form = useForm({
        academic_program_id: '',
        academic_year_id: years[0] ? String(years[0].id) : '',
        level_id: level ? String(level.id) : '',
        is_open: true,
        opens_on: '',
        closes_on: '',
        additional_documents: '',
        reason: '',
    });
    const removal = useForm({});
    const selected = programs.find((program) => String(program.id) === form.data.academic_program_id);
    const nameOf = (campaign: Campaign) => {
        const program = programs.find((item) => item.id === campaign.academic_program_id);
        return `${program?.name ?? 'Programme'} · ${program?.levels.find((item) => item.id === campaign.level_id)?.title ?? 'Niveau'}`;
    };

    const open = (campaign: Campaign | 'new') => {
        form.clearErrors();
        if (campaign === 'new') {
            form.setData({
                academic_program_id: '',
                academic_year_id: years[0] ? String(years[0].id) : '',
                level_id: level ? String(level.id) : '',
                is_open: true,
                opens_on: '',
                closes_on: '',
                additional_documents: '',
                reason: 'Ouverture de la campagne.',
            });
        } else {
            form.setData({
                academic_program_id: String(campaign.academic_program_id),
                academic_year_id: String(campaign.academic_year_id),
                level_id: String(campaign.level_id),
                is_open: campaign.is_open,
                opens_on: day(campaign.opens_on),
                closes_on: day(campaign.closes_on),
                additional_documents: (campaign.additional_documents ?? []).join('\n'),
                reason: 'Mise à jour de la campagne.',
            });
        }
        setEditing(campaign);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(base, { preserveScroll: true, onSuccess: () => setEditing(null) });
    };
    const toggle = (campaign: Campaign) => router.post(`${base}/${campaign.id}/toggle`, {}, { preserveScroll: true });
    const remove = (event: FormEvent) => {
        event.preventDefault();
        if (!removing) return;
        removal.delete(`${base}/${removing.id}`, { preserveScroll: true, onSuccess: () => setRemoving(null) });
    };

    return (
        <Dashboard>
            <Head title="Campagnes d’admission" />
            {notice && <FeedbackToast feedback={{ id: 0, tone: 'success', message: notice }} onDismiss={() => setNotice(null)} />}
            <div className="admin-enrollments">
                <PageHeading
                    title="Campagnes d’admission"
                    description={level ? `Candidatures pour ${level.title}.` : 'Périodes pendant lesquelles on peut postuler à un niveau.'}
                    action={
                        <button type="button" className="ds-btn ds-btn--primary" onClick={() => open('new')} disabled={!programs.length}>
                            <Plus size={17} aria-hidden="true" /> Nouvelle campagne
                        </button>
                    }
                />
                {level && (
                    <p className="mb-4">
                        <Link
                            className="ds-btn ds-btn--secondary ds-btn--sm"
                            href={route('dashboard.admin.levels.details.show', { id: level.id, tab: 'conditions' })}
                        >
                            Retour aux conditions du niveau
                        </Link>
                    </p>
                )}
                {!programs.length && (
                    <div className="ds-empty">
                        <p>Une campagne s’ouvre pour un programme. Créez d’abord le programme et ses niveaux.</p>
                        <Link className="ds-btn ds-btn--primary ds-btn--sm" href="/app/dashboard/admin/academic-structure?tab=programs">
                            Créer un programme →
                        </Link>
                    </div>
                )}
                {programs.length > 0 && !campaigns.data.length && (
                    <div className="ds-empty">
                        <p>Aucune campagne. Ouvrez-en une pour que les candidats puissent postuler.</p>
                        <button type="button" className="ds-btn ds-btn--primary ds-btn--sm" onClick={() => open('new')}>
                            Ouvrir une campagne →
                        </button>
                    </div>
                )}
                <ul className="campaign-list">
                    {campaigns.data.map((campaign) => {
                        const state = campaignState(campaign);
                        return (
                            <li key={campaign.id} className="campaign-card">
                                <div className="campaign-card__main">
                                    <strong>{nameOf(campaign)}</strong>
                                    <p>
                                        <CalendarRange size={15} aria-hidden="true" />
                                        {years.find((year) => year.id === campaign.academic_year_id)?.title} ·{' '}
                                        {display(campaign.opens_on) ?? 'dès maintenant'} → {display(campaign.closes_on) ?? 'sans date de fin'}
                                    </p>
                                </div>
                                <span className={`ds-badge ds-badge--${state.tone === 'neutral' ? 'neutral' : state.tone}`}>{state.label}</span>
                                <div className="campaign-card__actions">
                                    <button type="button" className="ds-btn ds-btn--secondary ds-btn--sm" onClick={() => open(campaign)}>
                                        <Pencil size={15} aria-hidden="true" /> Modifier
                                    </button>
                                    <button type="button" className="ds-btn ds-btn--secondary ds-btn--sm" onClick={() => toggle(campaign)}>
                                        {campaign.is_open ? <Lock size={15} aria-hidden="true" /> : <LockOpen size={15} aria-hidden="true" />}
                                        {campaign.is_open ? 'Fermer' : 'Ouvrir'}
                                    </button>
                                    <button
                                        type="button"
                                        className="ds-btn ds-btn--ghost ds-btn--sm campaign-card__delete"
                                        onClick={() => setRemoving(campaign)}
                                        aria-label={`Supprimer la campagne ${nameOf(campaign)}`}
                                    >
                                        <Trash2 size={15} aria-hidden="true" />
                                    </button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
                <Pagination value={campaigns} />
            </div>

            {editing && (
                <AdminModal
                    title={editing === 'new' ? 'Nouvelle campagne' : 'Modifier la campagne'}
                    description={editing === 'new' ? 'Choisissez le niveau et les dates.' : nameOf(editing)}
                    formId="campaign-form"
                    submitLabel="Enregistrer"
                    busy={form.processing}
                    errors={form.errors}
                    onClose={() => setEditing(null)}
                >
                    <form id="campaign-form" className="admin-modal-form campaign-modal" onSubmit={submit}>
                        <label>
                            Programme *
                            <select
                                required
                                disabled={editing !== 'new'}
                                value={form.data.academic_program_id}
                                onChange={(event) =>
                                    form.setData({ ...form.data, academic_program_id: event.target.value, level_id: level ? String(level.id) : '' })
                                }
                            >
                                <option value="">Choisir un programme</option>
                                {programs.map((program) => (
                                    <option key={program.id} value={program.id}>
                                        {program.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Niveau *
                            <select
                                required
                                disabled={editing !== 'new' || Boolean(level)}
                                value={form.data.level_id}
                                onChange={(event) => form.setData('level_id', event.target.value)}
                            >
                                <option value="">{selected ? 'Choisir un niveau' : 'Choisissez d’abord le programme'}</option>
                                {(level ? [level] : (selected?.levels ?? [])).map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            Année académique *
                            <select
                                required
                                disabled={editing !== 'new'}
                                value={form.data.academic_year_id}
                                onChange={(event) => form.setData('academic_year_id', event.target.value)}
                            >
                                {years.map((year) => (
                                    <option key={year.id} value={year.id}>
                                        {year.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            État
                            <select value={String(form.data.is_open)} onChange={(event) => form.setData('is_open', event.target.value === 'true')}>
                                <option value="true">Ouverte (selon les dates)</option>
                                <option value="false">Fermée</option>
                            </select>
                        </label>
                        <label>
                            Début des candidatures
                            <input type="date" value={form.data.opens_on} onChange={(event) => form.setData('opens_on', event.target.value)} />
                        </label>
                        <label>
                            Fin des candidatures
                            <input
                                type="date"
                                min={form.data.opens_on || undefined}
                                value={form.data.closes_on}
                                onChange={(event) => form.setData('closes_on', event.target.value)}
                            />
                        </label>
                        <label className="campaign-modal__full">
                            Pièces en plus (une par ligne, facultatif)
                            <textarea
                                rows={3}
                                maxLength={2000}
                                placeholder="Ex. : Lettre de recommandation"
                                value={form.data.additional_documents}
                                onChange={(event) => form.setData('additional_documents', event.target.value)}
                            />
                        </label>
                        <label className="campaign-modal__full">
                            Motif *
                            <input
                                required
                                minLength={5}
                                maxLength={500}
                                value={form.data.reason}
                                onChange={(event) => form.setData('reason', event.target.value)}
                            />
                        </label>
                    </form>
                </AdminModal>
            )}
            {removing && (
                <DeleteConfirmation
                    title="Supprimer la campagne"
                    name={nameOf(removing)}
                    explanation="La campagne disparaît de la liste. Une campagne qui a déjà reçu des candidatures ne peut pas être supprimée : fermez-la."
                    hint="Pour arrêter les candidatures sans rien supprimer, utilisez « Fermer »."
                    busy={removal.processing}
                    errors={removal.errors}
                    onClose={() => setRemoving(null)}
                    onConfirm={remove}
                />
            )}
        </Dashboard>
    );
}
