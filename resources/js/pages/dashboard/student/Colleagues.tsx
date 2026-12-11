import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { matchesPeer, PeerPortrait, PeerSearch, PeersHeading, PeerSheet, peerTint } from '@/components/student/PeerDirectory';
import { studentProfileHref } from '@/components/student/ProfilePageHeading';
import { Head, Link } from '@inertiajs/react';
import { Cake, GraduationCap, Home, Landmark, Mail, MapPin, Phone, School, ShieldCheck, Users } from 'lucide-react';
import { useState } from 'react';

type Colleague = {
    key: string;
    first_name: string;
    post_name: string | null;
    last_name: string;
    class: string;
    photo_url: string | null;
    details: { field: string; label: string; value: string }[];
};

type Props = {
    academic_id: number;
    class_label: string;
    unavailable: string | null;
    colleagues: Colleague[];
    my_shared_count: number;
};

const icons: Record<string, typeof Mail> = {
    email: Mail,
    phone: Phone,
    birthday: Cake,
    birth_place: MapPin,
    province: Landmark,
    residence_commune: MapPin,
    home_address: Home,
    diploma_school: School,
};

const fullName = (colleague: Colleague) => [colleague.first_name, colleague.post_name, colleague.last_name].filter(Boolean).join(' ');

function DetailValue({ field, value }: { field: string; value: string }) {
    if (field === 'email') return <a href={`mailto:${value}`}>{value}</a>;
    if (field === 'phone') return <a href={`tel:${value.replace(/[^\d+]/g, '')}`}>{value}</a>;
    return <>{value}</>;
}

export default function Colleagues({ academic_id: academic, class_label: classLabel, unavailable, colleagues, my_shared_count: shared }: Props) {
    const [query, setQuery] = useState('');
    const [selectedKey, setSelectedKey] = useState<string | null>(null);
    const selected = colleagues.find((colleague) => colleague.key === selectedKey) ?? null;
    const visible = colleagues.filter((colleague) => matchesPeer(query, fullName(colleague)));

    return (
        <Dashboard>
            <Head title="Mes collègues" />
            <div className="sp-page peers-page">
                <PeersHeading academic={academic} title="Mes collègues" />
                <div className="peers-content">
                    <section className="peers-intro" aria-labelledby="peers-intro-title">
                        <span className="peers-intro-icon" aria-hidden="true">
                            <Users size={22} />
                        </span>
                        <div>
                            <p className="peers-class">{classLabel}</p>
                            <h2 id="peers-intro-title">
                                {unavailable
                                    ? 'Votre promotion'
                                    : colleagues.length === 0
                                      ? 'Aucun collègue pour l’instant'
                                      : `${colleagues.length} ${colleagues.length > 1 ? 'collègues' : 'collègue'} dans votre promotion`}
                            </h2>
                        </div>
                        <p className="peers-privacy">
                            <ShieldCheck size={17} aria-hidden="true" />
                            <span>
                                Chacun décide de ce qu’il montre.{' '}
                                {shared === 0
                                    ? 'Vos collègues voient uniquement votre nom.'
                                    : `Vous partagez ${shared} information${shared > 1 ? 's' : ''} en plus de votre nom.`}{' '}
                                <Link href={studentProfileHref(academic, 'settings')}>Gérer mon partage</Link>
                            </span>
                        </p>
                    </section>

                    {unavailable ? (
                        <p className="peers-empty">{unavailable}</p>
                    ) : colleagues.length === 0 ? (
                        <p className="peers-empty">Les étudiants confirmés dans votre promotion apparaîtront ici.</p>
                    ) : (
                        <>
                            {colleagues.length > 8 && <PeerSearch value={query} onChange={setQuery} label="Rechercher un collègue" />}
                            {visible.length === 0 ? (
                                <p className="peers-empty">Aucun collègue ne correspond à « {query.trim()} ».</p>
                            ) : (
                                <ul className="colleagues-grid">
                                    {visible.map((colleague) => (
                                        <li key={colleague.key}>
                                            <button
                                                type="button"
                                                className="colleague-tile"
                                                aria-haspopup="dialog"
                                                onClick={() => setSelectedKey(colleague.key)}
                                            >
                                                <PeerPortrait
                                                    name={`${colleague.first_name} ${colleague.last_name}`}
                                                    photo={colleague.photo_url}
                                                    tint={peerTint(colleague.key)}
                                                />
                                                <span className="colleague-name">
                                                    <strong>{colleague.last_name}</strong>
                                                    <span>{[colleague.post_name, colleague.first_name].filter(Boolean).join(' ')}</span>
                                                </span>
                                                <small>{colleague.class}</small>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </>
                    )}
                </div>
            </div>
            <PeerSheet
                open={selected !== null}
                onClose={() => setSelectedKey(null)}
                title={selected ? fullName(selected) : 'Fiche du collègue'}
                description="Informations que ce collègue a choisi de partager."
            >
                {selected && (
                    <div className="peer-card">
                        <PeerPortrait
                            name={`${selected.first_name} ${selected.last_name}`}
                            photo={selected.photo_url}
                            tint={peerTint(selected.key)}
                            size="sheet"
                        />
                        <p className="peer-card-name" aria-hidden="true">
                            {fullName(selected)}
                        </p>
                        <p className="peer-card-meta">
                            <GraduationCap size={16} aria-hidden="true" /> {selected.class}
                        </p>
                        {selected.details.length > 0 ? (
                            <dl className="peer-details">
                                {selected.details.map((detail) => {
                                    const Icon = icons[detail.field] ?? MapPin;
                                    return (
                                        <div key={detail.field}>
                                            <Icon size={18} aria-hidden="true" />
                                            <dt>{detail.label}</dt>
                                            <dd>
                                                <DetailValue field={detail.field} value={detail.value} />
                                            </dd>
                                        </div>
                                    );
                                })}
                            </dl>
                        ) : (
                            <p className="peer-card-note">{selected.first_name} n’a pas choisi d’autres informations à partager.</p>
                        )}
                    </div>
                )}
            </PeerSheet>
        </Dashboard>
    );
}
