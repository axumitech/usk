import { calendarDateLabel } from '@/lib/scheduleDates';
import { Link } from '@inertiajs/react';
import { ArrowUpRight, BookOpen, ChevronDown, ClipboardCheck, GraduationCap, UserRound, Users } from 'lucide-react';
type Course = {
    title: string;
    description: string | null;
    pedagogical_content: string | null;
    credits: number | null;
    coefficient?: number | null;
    unit?: string;
    is_optional?: boolean;
    semester: number | string | null;
    cmi_hours: number | null;
    td_hours: number | null;
    tp_hours: number | null;
};
type Organization = {
    id: number;
    teacher: string | null;
    assistant: string | null;
    instructors?: string[];
    leader: string | null;
    group: string | null;
    delivery_mode: string;
};
function syllabus(course: Course, descriptionInSummary: boolean) {
    const headings: Record<string, string> = {
        'OBJECTIFS ET ACQUIS ATTENDUS': 'Objectifs et acquis attendus',
        'CONTENU DU COURS': 'Programme du cours',
        'ORGANISATION DES APPRENTISSAGES': 'Méthodes et apprentissages',
        'CHARGE DE TRAVAIL PROPOSÉE': 'Charge de travail',
        'ÉVALUATION PROPOSÉE': 'Modalités d’évaluation proposées',
        RESSOURCES: 'Ressources et bibliographie',
    };
    const items: { title: string; content: string }[] = [];
    if (!descriptionInSummary && course.description?.trim()) items.push({ title: 'Description du cours', content: course.description });
    const content = course.pedagogical_content?.trim();
    if (content) {
        let title = 'Présentation pédagogique';
        let lines: string[] = [];
        const flush = () => {
            if (lines.join('\n').trim()) items.push({ title, content: lines.join('\n').trim() });
            lines = [];
        };
        for (const line of content.split('\n')) {
            const heading = headings[line.trim().toLocaleUpperCase('fr')];
            if (heading) {
                flush();
                title = heading;
            } else lines.push(line);
        }
        flush();
    }
    return items;
}
function Teacher({ name, label }: { name: string | null; label: string }) {
    const words = name?.split(/\s+/).filter(Boolean) ?? [];
    return (
        <div className={`desktop-course-person ${name ? '' : 'is-unassigned'}`}>
            <span className="desktop-course-avatar" aria-hidden="true">
                {words.length ? `${words[0][0]}${words.length > 1 ? words[words.length - 1][0] : ''}` : <UserRound size={21} strokeWidth={1.5} />}
            </span>
            <div>
                <small>{label}</small>
                <strong>{name || 'Non renseigné'}</strong>
            </div>
        </div>
    );
}
export default function DesktopCourseInfo({
    course,
    registered,
    academic,
    organization,
    period,
    stats,
    attendanceHref,
    descriptionInSummary = false,
}: {
    course: Course;
    registered?: boolean;
    academic: { level: string; faculty: string; year: string; group: string | null };
    organization: Organization[];
    period: { start_date: string | null; end_date: string | null } | null;
    stats: Record<string, number>;
    attendanceHref: string | null;
    descriptionInSummary?: boolean;
}) {
    const content = syllabus(course, descriptionInSummary);
    const semester = String(course.semester ?? '').trim();
    const semesterLabel = semester === '1' ? 'Premier semestre' : semester === '2' ? 'Deuxième semestre' : semester || 'À préciser';
    const leaders = [...new Set(organization.map((person) => person.leader).filter(Boolean))];
    const modes = [
        ...new Set(
            organization
                .map((person) => ({ in_person: 'Présentiel', online: 'À distance', hybrid: 'Hybride' })[person.delivery_mode as 'in_person'])
                .filter(Boolean),
        ),
    ];
    return (
        <div className="desktop-course-info">
            <div className="desktop-course-top-grid">
                <section className="desktop-course-panel desktop-course-team" aria-labelledby="desktop-course-team-title">
                    <header>
                        <Users size={19} />
                        <h2 id="desktop-course-team-title">Équipe enseignante</h2>
                    </header>
                    <div className="desktop-course-team-body">
                        {organization.length ? (
                            organization.map((person) => (
                                <div className="desktop-course-teaching-group" key={person.id}>
                                    {person.group && <p className="desktop-course-group-label">{person.group}</p>}
                                    <Teacher label="Professeur titulaire" name={person.teacher} />
                                    <Teacher label="Assistants" name={person.assistant} />
                                    {person.instructors?.map((name) => (
                                        <Teacher key={name} label="Intervenant" name={name} />
                                    ))}
                                </div>
                            ))
                        ) : (
                            <div className="desktop-course-team-empty">
                                <UserRound size={30} />
                                <p>L’équipe enseignante sera précisée par la faculté.</p>
                            </div>
                        )}
                    </div>
                    <div className="desktop-course-team-note">
                        <GraduationCap size={16} />
                        <span>{academic.faculty}</span>
                    </div>
                </section>
                <section className="desktop-course-panel desktop-course-organization" aria-labelledby="desktop-course-organization-title">
                    <header>
                        <BookOpen size={18} />
                        <h2 id="desktop-course-organization-title">Organisation du cours</h2>
                    </header>
                    <div className="desktop-course-organization-body">
                        <dl>
                            <div>
                                <dt>Promotion</dt>
                                <dd>
                                    {academic.level}
                                    {academic.group && <small>{academic.group}</small>}
                                </dd>
                            </div>
                            <div>
                                <dt>Période</dt>
                                <dd>
                                    <span className="desktop-course-semester">{semesterLabel}</span>
                                    <small>
                                        {period?.start_date && period.end_date
                                            ? `${calendarDateLabel(period.start_date)} — ${calendarDateLabel(period.end_date)}`
                                            : academic.year}
                                    </small>
                                </dd>
                            </div>
                            <div>
                                <dt>Chef de promotion</dt>
                                <dd>
                                    {leaders.join(', ') || 'Non renseigné'}
                                    {modes.length > 0 && <small>{modes.join(' · ')}</small>}
                                </dd>
                            </div>
                            <div>
                                <dt>Mes présences</dt>
                                <dd>
                                    <span>
                                        {stats.present ?? 0} présent · {stats.absent ?? 0} absent
                                    </span>
                                    {attendanceHref && (
                                        <Link href={attendanceHref}>
                                            Suivi par séance
                                            <ArrowUpRight size={13} />
                                        </Link>
                                    )}
                                </dd>
                            </div>
                        </dl>
                        <div className="desktop-course-workload">
                            <p>
                                Crédits et volume horaire
                                {course.unit ? ` · UE ${course.unit} · ${course.is_optional ? 'EC optionnel' : 'EC obligatoire'}` : ''}
                            </p>
                            <div>
                                {[
                                    { label: registered ? 'Crédits inscrits' : 'Crédits prévus', value: course.credits, unit: '' },
                                    ...(course.coefficient == null ? [] : [{ label: 'Coefficient', value: course.coefficient, unit: '' }]),
                                    { label: 'CMI', value: course.cmi_hours, unit: 'h' },
                                    { label: 'TD', value: course.td_hours, unit: 'h' },
                                    { label: 'TP', value: course.tp_hours, unit: 'h' },
                                ].map((item) => (
                                    <div key={item.label}>
                                        <span>{item.label}</span>
                                        <strong>
                                            {item.value ?? '—'}
                                            {item.value !== null && <small>{item.unit}</small>}
                                        </strong>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </section>
            </div>
            <section className="desktop-course-syllabus" aria-labelledby="desktop-course-syllabus-title">
                <header>
                    <h2 id="desktop-course-syllabus-title">Contenu pédagogique</h2>
                </header>
                {content.length ? (
                    <div className="desktop-course-accordions">
                        {content.map((item, index) => (
                            <details key={`${index}-${item.title}`} open={index === 0}>
                                <summary>
                                    <strong>{item.title}</strong>
                                    <ChevronDown size={17} aria-hidden="true" />
                                </summary>
                                <div>{item.content}</div>
                            </details>
                        ))}
                    </div>
                ) : (
                    <div className="desktop-course-syllabus-empty">
                        <ClipboardCheck size={25} />
                        <p>Le contenu pédagogique sera communiqué par l’équipe enseignante.</p>
                    </div>
                )}
            </section>
        </div>
    );
}
