import { useForm } from '@inertiajs/react';
import { LockKeyhole, Users } from 'lucide-react';
import '../../../css/student-peers.css';
import { studentHref } from './navigation';

export type StudentSharing = { fields: { key: string; label: string }[]; selected: string[] };

// Préférences de partage avec les collègues de promotion : rien n'est partagé sans accord explicite.
export default function StudentSharingSettings({
    academic,
    sharing,
    onFeedback,
}: {
    academic: number;
    sharing: StudentSharing;
    onFeedback: (message: string) => void;
}) {
    const form = useForm<{ fields: string[] }>({ fields: sharing.selected });
    const selected = new Set(form.data.fields);
    const toggle = (key: string) =>
        form.setData(
            'fields',
            sharing.fields.map((field) => field.key).filter((field) => (field === key ? !selected.has(field) : selected.has(field))),
        );

    return (
        <section className="sp-sharing" aria-labelledby="sp-sharing-title">
            <header>
                <span className="sp-row-icon">
                    <Users size={20} aria-hidden="true" />
                </span>
                <div>
                    <h2 id="sp-sharing-title">Contenu à partager</h2>
                    <p>Choisissez ce que les étudiants de votre promotion voient sur votre fiche dans « Mes collègues ».</p>
                </div>
            </header>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put(studentHref('sharing', academic), {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.setDefaults();
                            onFeedback('Vos préférences de partage ont été enregistrées.');
                        },
                    });
                }}
            >
                <ul>
                    <li className="sp-sharing-item is-fixed">
                        <span>
                            Nom et prénom
                            <small>Toujours visibles par vos collègues</small>
                        </span>
                        <LockKeyhole size={17} aria-label="Toujours partagé" />
                    </li>
                    {sharing.fields.map((field) => (
                        <li key={field.key}>
                            <label className="sp-sharing-item">
                                <span>{field.label}</span>
                                <input
                                    type="checkbox"
                                    role="switch"
                                    className="sp-switch"
                                    checked={selected.has(field.key)}
                                    aria-checked={selected.has(field.key)}
                                    onChange={() => toggle(field.key)}
                                />
                            </label>
                        </li>
                    ))}
                </ul>
                {form.errors.fields && <p className="sp-sharing-error">{form.errors.fields}</p>}
                <div className="sp-sharing-actions">
                    <small>
                        {selected.size === 0
                            ? 'Seuls votre nom et votre prénom sont partagés.'
                            : `${selected.size} information(s) partagée(s) en plus de votre nom.`}
                    </small>
                    <button type="submit" disabled={!form.isDirty || form.processing}>
                        {form.processing ? 'Enregistrement…' : 'Enregistrer'}
                    </button>
                </div>
            </form>
        </section>
    );
}
