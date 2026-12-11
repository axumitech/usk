import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { matchesPeer, PeerPortrait, PeerSearch, PeersHeading, PeerSheet, peerTint } from '@/components/student/PeerDirectory';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, Building2, ChevronRight, Presentation } from 'lucide-react';
import { useState } from 'react';

type Teacher = {
    key: string;
    first_name: string;
    last_name: string;
    photo_url: string | null;
    speciality: string | null;
    biography: string | null;
    faculties: string[];
    courses: { title: string; role: string; url: string }[];
};

type Props = {
    academic_id: number;
    class_label: string;
    unavailable: string | null;
    teachers: Teacher[];
};

export default function Teachers({ academic_id: academic, class_label: classLabel, unavailable, teachers }: Props) {
    const [query, setQuery] = useState('');
    const [selectedKey, setSelectedKey] = useState<string | null>(null);
    const selected = teachers.find((teacher) => teacher.key === selectedKey) ?? null;
    const visible = teachers.filter((teacher) =>
        matchesPeer(query, teacher.first_name, teacher.last_name, teacher.speciality, ...teacher.courses.map((course) => course.title)),
    );

    return (
        <Dashboard>
            <Head title="Mes professeurs" />
            <div className="sp-page peers-page">
                <PeersHeading academic={academic} title="Mes professeurs" />
                <div className="peers-content">
                    <section className="peers-intro" aria-labelledby="teachers-intro-title">
                        <span className="peers-intro-icon" aria-hidden="true">
                            <Presentation size={22} />
                        </span>
                        <div>
                            <p className="peers-class">{classLabel}</p>
                            <h2 id="teachers-intro-title">
                                {unavailable
                                    ? 'Vos enseignants'
                                    : teachers.length === 0
                                      ? 'Aucun enseignant affecté pour l’instant'
                                      : `${teachers.length} ${teachers.length > 1 ? 'enseignants' : 'enseignant'} pour vos cours de l’année`}
                            </h2>
                        </div>
                    </section>

                    {unavailable ? (
                        <p className="peers-empty">{unavailable}</p>
                    ) : teachers.length === 0 ? (
                        <p className="peers-empty">Les enseignants apparaîtront ici dès qu’ils seront affectés à vos cours.</p>
                    ) : (
                        <>
                            {teachers.length > 6 && <PeerSearch value={query} onChange={setQuery} label="Rechercher un professeur ou un cours" />}
                            {visible.length === 0 ? (
                                <p className="peers-empty">Aucun enseignant ne correspond à « {query.trim()} ».</p>
                            ) : (
                                <ul className="teachers-list">
                                    {visible.map((teacher) => (
                                        <li key={teacher.key}>
                                            <button
                                                type="button"
                                                className="teacher-row"
                                                aria-haspopup="dialog"
                                                onClick={() => setSelectedKey(teacher.key)}
                                            >
                                                <PeerPortrait
                                                    name={`${teacher.first_name} ${teacher.last_name}`}
                                                    photo={teacher.photo_url}
                                                    tint={peerTint(teacher.key)}
                                                    size="row"
                                                />
                                                <span className="teacher-row-body">
                                                    <strong>
                                                        {teacher.first_name} {teacher.last_name}
                                                    </strong>
                                                    {teacher.speciality && <span className="teacher-speciality">{teacher.speciality}</span>}
                                                    <span className="teacher-courses">
                                                        {teacher.courses.slice(0, 2).map((course) => (
                                                            <span key={`${course.title}-${course.role}`}>{course.title}</span>
                                                        ))}
                                                        {teacher.courses.length > 2 && <span>+{teacher.courses.length - 2}</span>}
                                                    </span>
                                                </span>
                                                <ChevronRight size={18} aria-hidden="true" />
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
                title={selected ? `${selected.first_name} ${selected.last_name}` : 'Fiche de l’enseignant'}
                description="Informations professionnelles de l’enseignant et cours qu’il assure pour vous."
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
                            {selected.first_name} {selected.last_name}
                        </p>
                        {selected.speciality && <p className="peer-card-meta">{selected.speciality}</p>}
                        {selected.faculties.length > 0 && (
                            <p className="peer-card-meta">
                                <Building2 size={16} aria-hidden="true" /> {selected.faculties.join(', ')}
                            </p>
                        )}
                        {selected.biography && <p className="peer-card-bio">{selected.biography}</p>}
                        <h3 className="peer-card-section">
                            {selected.courses.length > 1 ? 'Vos cours avec cet enseignant' : 'Votre cours avec cet enseignant'}
                        </h3>
                        <ul className="peer-course-list">
                            {selected.courses.map((course) => (
                                <li key={`${course.title}-${course.role}`}>
                                    <Link href={course.url}>
                                        <BookOpen size={18} aria-hidden="true" />
                                        <span>
                                            {course.title}
                                            <small>{course.role}</small>
                                        </span>
                                        <ChevronRight size={17} aria-hidden="true" />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </PeerSheet>
        </Dashboard>
    );
}
