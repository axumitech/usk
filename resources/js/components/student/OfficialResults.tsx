import Pagination from '@/components/admin/Pagination';
import { formatDate } from '@/lib/studentEnrollment';
import { defaultUploadLimits, documentAccept, proofUploadError, proofUploadHelp, type UploadLimits } from '@/lib/uploadLimits';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, BookOpen, CalendarDays, CheckCircle2, Clock3, Download, GraduationCap, ListChecks, Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { flushSync } from 'react-dom';
import '../../../css/student-results.css';
import StudentResultCelebration from './StudentResultCelebration';
import StudentResultEncouragement from './StudentResultEncouragement';
import type { Academic } from './types';

type Period = { name: string; grade: string | null; units: number[] };
type Item = {
    id: number;
    name: string;
    code: string | null;
    grade: string | null;
    credits: number | null;
    coefficient: number | null;
    status: string;
    selected?: string;
};
type Unit = Item & {
    items: Item[];
    earned_credits: number;
    is_composite?: boolean;
    requires_all_items?: boolean;
    ordinary_acquisition_preserved?: boolean;
};
type Summary = {
    reference: string;
    edition: number;
    published_at: string;
    decision: string;
    annual: string | null;
    ordinary_reference: string | null;
    period_scope: string | null;
    period_label?: string | null;
    context: { year: string; program: string; level: string; session: string; scale: number; credit_label: string };
};
type Selected = Summary & {
    periods: Record<string, Period>;
    units: Unit[];
    credits: { earned: number; planned: number; registered: number; compensated: number; recognized: number; remaining: number };
    unmapped_period_keys: string[];
    can_download_documents: boolean;
    outcome?: Outcome;
    deadline: string | null;
    can_appeal: boolean;
    appeals: { id: number; result_target: string; status: string; response: string | null }[];
};
type CourseProgress = {
    id: number;
    name: string;
    code: string | null;
    state: 'pending' | 'evaluated';
    unit?: string | null;
    unit_code?: string | null;
    unit_is_composite?: boolean;
};
type Semester = {
    number: 1 | 2;
    period_key: string | null;
    reference: string | null;
    status: 'in_progress' | 'awaiting_publication' | 'published';
    passed: boolean;
    outcome?: Outcome | null;
    courses: CourseProgress[];
};
type Outcome = 'passed' | 'conditional' | 'failed';
type GradeSection = { result: Selected; periodKey: string; semester?: Semester };
type AnnualDownload = { reference: string; kind: 'report'; first_reference: string };
export type OfficialResultsProps = {
    items: { data: Summary[] } | null;
    selected: Selected | null;
    semesters: Semester[];
    selected_semester: number | null;
    first_semester_result?: Selected | null;
    annual_download?: AnnualDownload | null;
};
const statuses: Record<string, string> = {
    passed: 'Validé',
    compensated: 'Compensé',
    recognized: 'Reconnu',
    incomplete: 'Incomplet',
    failed: 'Non validé',
    eliminatory: 'Éliminatoire',
};
const appeals: Record<string, string> = {
    open: 'Déposé',
    under_review: 'En vérification',
    admissible: 'Recevable',
    investigating: 'En instruction',
    accepted: 'Accepté',
    rejected: 'Rejeté',
    inadmissible: 'Irrecevable',
};
const quantity = (value: number, divisor = 100) => new Intl.NumberFormat('fr', { maximumFractionDigits: 3 }).format(value / divisor);

const appealFormId = 'student-result-appeal';

function AppealForm({ result, academic, semester }: { result: Selected; academic: number; semester?: 1 | 2 }) {
    const form = useForm({ target: '', body: '', file: null as File | null });
    const limits = usePage<{ uploadLimits?: UploadLimits }>().props.uploadLimits ?? defaultUploadLimits;
    const filed = new Set(result.appeals.map((appeal) => appeal.result_target));
    const targets = [
        { code: 'decision', label: 'Décision du jury' },
        ...result.units.flatMap((unit) => unit.items.map((item) => ({ code: `ec:${item.id}`, label: item.name }))),
    ].filter((item) => !filed.has(item.code));
    if (!targets.length) return null;
    return (
        <details className="student-results-disclosure" id={appealFormId}>
            <summary>Déposer un recours</summary>
            <form
                className="portal-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (form.processing) return;
                    const error = form.data.file && proofUploadError(form.data.file, limits);
                    if (error) {
                        form.setError('file', error);
                        return;
                    }
                    form.post(route('dashboard.student.results.appeal', { reference: result.reference, academic, ...(semester && { semester }) }), {
                        forceFormData: true,
                        preserveScroll: true,
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <label>
                    Résultat concerné{' '}
                    <select required value={form.data.target} onChange={(e) => form.setData('target', e.target.value)}>
                        <option value="">Choisir</option>
                        {targets.map((item) => (
                            <option value={item.code} key={item.code}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                </label>
                <label>
                    Motif du recours{' '}
                    <textarea
                        required
                        minLength={10}
                        maxLength={6000}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                </label>
                <label>
                    Pièce facultative
                    <input
                        type="file"
                        accept={documentAccept}
                        disabled={form.processing}
                        onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                    />
                    <small>{proofUploadHelp(limits)}</small>
                </label>
                {Object.values(form.errors).map((error, index) => (
                    <p key={index} role="alert">
                        {error}
                    </p>
                ))}
                <button className="portal-primary" disabled={form.processing}>
                    Transmettre mon recours
                </button>
            </form>
        </details>
    );
}

const semesterNames = { 1: 'Premier semestre', 2: 'Deuxième semestre' } as const;
const semesterStatus = {
    in_progress: 'Évaluations en cours',
    awaiting_publication: 'En attente du jury',
    published: 'Publié',
};

function CourseProgressList({ courses, evaluated }: { courses: CourseProgress[]; evaluated: boolean }) {
    const Icon = evaluated ? CheckCircle2 : Clock3;
    return (
        <section className={`student-results-progress-list ${evaluated ? 'is-completed' : ''}`}>
            <header>
                <Icon size={20} aria-hidden="true" />
                <h3>{evaluated ? 'Cours évalués' : 'Cours en cours d’évaluation'}</h3>
                <span className="student-results-count">{courses.length}</span>
            </header>
            {courses.length ? (
                <ul>
                    {courses.map((course) => (
                        <li key={course.id}>
                            <span>
                                {course.name}
                                {course.unit_is_composite && (
                                    <small className="student-results-progress-unit">
                                        {['UE composée', course.unit || course.unit_code].filter(Boolean).join(' · ')}
                                    </small>
                                )}
                            </span>
                            {course.code && <small className="student-results-progress-code">{course.code}</small>}
                        </li>
                    ))}
                </ul>
            ) : (
                <p>{evaluated ? 'Aucun cours évalué pour le moment.' : 'Aucun cours en cours d’évaluation.'}</p>
            )}
        </section>
    );
}

function SemesterProgress({ semester }: { semester: Semester }) {
    const evaluated = semester.courses.filter((course) => course.state === 'evaluated');
    const pending = semester.courses.filter((course) => course.state === 'pending');
    const total = semester.courses.length;
    return (
        <section className="student-results-panel student-results-progress" aria-labelledby="student-result-progress-title">
            <header>
                <span className="student-results-hero-icon">
                    <Clock3 size={28} aria-hidden="true" />
                </span>
                <div>
                    <h2 id="student-result-progress-title">Résultats pas encore disponibles</h2>
                    <p>
                        {semester.status === 'awaiting_publication'
                            ? 'Les évaluations sont terminées. Les résultats seront disponibles après publication par le jury.'
                            : total
                              ? 'Les résultats seront disponibles après les évaluations et la publication par le jury.'
                              : 'Les cours et leur état d’évaluation apparaîtront ici dès qu’ils seront renseignés.'}
                    </p>
                </div>
            </header>
            {total > 0 && (
                <>
                    <div className="student-results-progress-meter">
                        <label htmlFor="student-result-evaluations-progress">Avancement des évaluations</label>
                        <span>
                            {evaluated.length} / {total}
                        </span>
                        <progress id="student-result-evaluations-progress" value={evaluated.length} max={total} />
                    </div>
                    <div className="student-results-progress-grid">
                        <CourseProgressList courses={pending} evaluated={false} />
                        <CourseProgressList courses={evaluated} evaluated />
                    </div>
                </>
            )}
        </section>
    );
}

const isComposite = (unit: Unit) => unit.is_composite ?? unit.items.length > 1;
const requiresAllItems = (unit: Unit) => isComposite(unit) && unit.requires_all_items === true && !unit.ordinary_acquisition_preserved;

function UnitLabel({ unit }: { unit: Unit }) {
    const validated = unit.items.filter((item) => item.status === 'passed' || item.status === 'recognized').length;
    return (
        <>
            <span>{unit.name}</span>
            {unit.code && <small className="student-results-row-code">{unit.code}</small>}
            {isComposite(unit) ? (
                <>
                    <div className="student-results-unit-meta">
                        <span className="student-results-composite-badge">UE composée</span>
                    </div>
                    {unit.ordinary_acquisition_preserved ? (
                        <small>Validation acquise lors d’une session précédente</small>
                    ) : (
                        requiresAllItems(unit) && (
                            <small>
                                {validated} / {unit.items.length} cours requis validés ou reconnus
                            </small>
                        )
                    )}
                </>
            ) : null}
        </>
    );
}

function unitsInPeriod(result: Selected, periodKey: string) {
    return result.units.filter((unit) => result.periods[periodKey].units.includes(unit.id));
}

function ResultTotals({
    title,
    units,
    average,
    decision,
    creditTotals,
    annual = false,
}: {
    title: string;
    units: Unit[];
    average: string | null;
    decision?: string;
    creditTotals?: Pick<Selected['credits'], 'earned' | 'planned'> | null;
    annual?: boolean;
}) {
    const planned = creditTotals?.planned ?? units.reduce((total, unit) => total + (unit.credits ?? 0), 0);
    const earned = creditTotals?.earned ?? units.reduce((total, unit) => total + unit.earned_credits, 0);
    const toRetake = units.filter((unit) => unit.status === 'failed' || unit.status === 'eliminatory').length;
    const Title = annual ? 'h3' : 'h4';

    return (
        <section className="student-results-totals" aria-label={title}>
            <Title>{title}</Title>
            <dl className="student-results-grade-metrics">
                <div>
                    <dt>Crédits à obtenir</dt>
                    <dd>{creditTotals === null ? '—' : quantity(planned)}</dd>
                </div>
                <div>
                    <dt>Crédits acquis</dt>
                    <dd>{creditTotals === null ? '—' : quantity(earned)}</dd>
                </div>
                <div>
                    <dt>UE à reprendre</dt>
                    <dd>{toRetake}</dd>
                </div>
                <div>
                    <dt>{annual ? 'Moyenne annuelle' : 'Moyenne'}</dt>
                    <dd>{average ?? '—'}</dd>
                </div>
            </dl>
            {decision && (
                <p className="student-results-total-decision">
                    <strong>Décision du jury</strong> {decision}
                </p>
            )}
        </section>
    );
}

function GradeCells({ type, credits, grade }: { type: 'UE' | 'EC'; credits: string; grade: string | null }) {
    return (
        <>
            <td className="student-results-column-detail">{type === 'EC' ? credits : ''}</td>
            <td className="student-results-column-detail">{type === 'UE' ? credits : ''}</td>
            <td className="student-results-column-detail">{type === 'EC' ? (grade ?? '—') : ''}</td>
            <td className="student-results-column-detail">{type === 'UE' ? (grade ?? '—') : ''}</td>
            <td className="student-results-column-compact">{credits}</td>
            <td className="student-results-column-compact">{grade ?? '—'}</td>
        </>
    );
}

function OfficialGrades({ result, periodKey, semester }: GradeSection) {
    const period = result.periods[periodKey];
    const title = semester ? semesterNames[semester.number] : period.name;
    const units = unitsInPeriod(result, periodKey);
    const compensation = units.filter((unit) => unit.status === 'compensated');
    const scale = quantity(result.context.scale);

    return (
        <section className="student-results-grade-section" aria-label={title} data-semester={semester?.number}>
            <header className="student-results-grade-header">
                <h3>{title}</h3>
                {semester && (
                    <span className="student-results-semester-outcome" data-status={semester.passed ? 'passed' : 'failed'}>
                        {semester.passed ? <CheckCircle2 size={16} aria-hidden="true" /> : <ListChecks size={16} aria-hidden="true" />}
                        {semester.passed ? 'Semestre validé' : 'Semestre non validé'}
                    </span>
                )}
            </header>
            <div className="student-results-grade-scroll" role="region" aria-label={`Grille des notes · ${title}`} tabIndex={0}>
                <table className="student-results-grade-table">
                    <caption className="sr-only">Notes officielles et décisions · {title}</caption>
                    <thead>
                        <tr>
                            <th scope="col" rowSpan={2} className="student-results-column-code">
                                Code
                            </th>
                            <th scope="col" rowSpan={2} className="student-results-column-title">
                                Intitulés UE et EC
                            </th>
                            <th scope="colgroup" colSpan={2} className="student-results-column-detail">
                                Crédits
                            </th>
                            <th scope="colgroup" colSpan={2} className="student-results-column-detail">
                                Note / {scale}
                            </th>
                            <th scope="col" rowSpan={2} className="student-results-column-compact">
                                Crédits
                            </th>
                            <th scope="col" rowSpan={2} className="student-results-column-compact">
                                Note / {scale}
                            </th>
                            <th scope="col" rowSpan={2} className="student-results-column-decision">
                                Décision
                            </th>
                        </tr>
                        <tr className="student-results-column-detail">
                            <th scope="col">EC</th>
                            <th scope="col">UE</th>
                            <th scope="col">EC</th>
                            <th scope="col">UE</th>
                        </tr>
                    </thead>
                    {units.map((unit) => (
                        <tbody key={unit.id}>
                            <tr className="student-results-unit">
                                <td className="student-results-column-code">{unit.code ?? '—'}</td>
                                <th scope="row">
                                    <UnitLabel unit={unit} />
                                </th>
                                <GradeCells type="UE" grade={unit.grade} credits={unit.credits === null ? '—' : quantity(unit.credits)} />
                                <td>
                                    <span className="student-results-decision" data-status={unit.status}>
                                        {statuses[unit.status] ?? unit.status}
                                    </span>
                                </td>
                            </tr>
                            {unit.items.map((item) => (
                                <tr key={item.id} className="student-results-item">
                                    <td className="student-results-column-code">{item.code ?? ''}</td>
                                    <th scope="row">
                                        <span>{item.name}</span>
                                        <small>
                                            {['EC', item.selected === 'ordinary' ? 'Ordinaire' : null].filter(Boolean).join(' · ')}
                                            {item.coefficient !== null && ` · Coeff. ${quantity(item.coefficient, 1000)}`}
                                        </small>
                                        {item.code && <small className="student-results-row-code">{item.code}</small>}
                                    </th>
                                    <GradeCells type="EC" grade={item.grade} credits={item.credits === null ? '—' : quantity(item.credits)} />
                                    <td>
                                        <span className="student-results-decision" data-status={item.status}>
                                            {statuses[item.status] ?? item.status}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    ))}
                </table>
            </div>
            {units.some(requiresAllItems) && (
                <p className="student-results-composite-rule">
                    Pour valider une UE composée, tous ses cours requis doivent être validés ou reconnus.
                </p>
            )}
            <ResultTotals
                title={semester ? 'Bilan du semestre' : 'Bilan de la période'}
                units={units}
                average={period.grade === null ? null : `${period.grade} / ${scale}`}
            />
            {compensation.length > 0 && (
                <section className="student-results-compensated" aria-label="UE compensées">
                    <h4>UE compensées</h4>
                    <ul>
                        {compensation.map((unit) => (
                            <li key={unit.id}>{[unit.code, unit.name].filter(Boolean).join(' · ')}</li>
                        ))}
                    </ul>
                </section>
            )}
        </section>
    );
}

function PublishedSheet({
    result,
    academic,
    gradeSections,
    additionalPeriodKeys = [],
    semester,
    annualDownload,
    url,
}: {
    result: Selected;
    academic: Academic;
    gradeSections: GradeSection[];
    additionalPeriodKeys?: string[];
    semester?: Semester;
    annualDownload?: AnnualDownload | null;
    url: (reference: string) => string;
}) {
    const [revealed, setRevealed] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    // A semester sheet follows its semester; a sheet not split by semester follows the published decision.
    const celebrate = semester ? semester.passed === true : result.outcome === 'passed';
    const encourage = !celebrate && (semester ? semester.outcome === 'failed' : result.outcome === 'failed');
    const [appealRequested, setAppealRequested] = useState(false);
    const fullYear = semester?.number === 2 && gradeSections.length === 2;
    useEffect(() => {
        if (!revealed) return;
        const appeal = appealRequested ? document.getElementById(appealFormId) : null;
        if (appeal instanceof HTMLDetailsElement) {
            appeal.open = true;
            appeal.scrollIntoView({ block: 'start' });
            appeal.querySelector('summary')?.focus({ preventScroll: true });
        } else if ((celebrate || encourage) && heading.current) {
            heading.current.focus({ preventScroll: true });
            heading.current.scrollIntoView({ block: 'start' });
        }
    }, [revealed, celebrate, encourage, appealRequested]);

    const annualReport = fullYear ? annualDownload : null;
    const separateEditions = fullYear && gradeSections[0].result.reference !== result.reference;
    const annualDecision =
        fullYear && !separateEditions && result.period_scope === null && result.can_download_documents && Object.keys(result.periods).length === 2;
    const compatibleAnnualCredits = new Set(gradeSections.map((section) => section.result.context.credit_label ?? 'crédits')).size <= 1;
    const individualReport = result.can_download_documents && (!annualReport || result.period_scope !== null);
    const annualTranscript = result.can_download_documents && result.period_scope === null;
    const academicId = academic.id;

    function replayCelebration() {
        // Start the new scene in the click so its audio can use the browser's user activation.
        flushSync(() => setRevealed(false));
    }

    return (
        <section className="student-results-panel student-results-sheet" aria-labelledby="student-result-sheet-title">
            {celebrate && !revealed && (
                <StudentResultCelebration
                    studentName={academic.name}
                    semesterLabel={semester ? semesterNames[semester.number].toLowerCase() : 'année'}
                    achievementLabel={
                        !semester
                            ? 'Votre année est validée.'
                            : fullYear && gradeSections.every((section) => section.semester?.passed)
                              ? 'Vos deux semestres sont validés.'
                              : undefined
                    }
                    yearLabel={academic.year}
                    facultyName={academic.faculty}
                    photoUrl={academic.photo_url}
                    onViewResults={() => setRevealed(true)}
                />
            )}
            {encourage && !revealed && (
                <StudentResultEncouragement
                    studentName={academic.name}
                    yearLabel={academic.year}
                    facultyName={academic.faculty}
                    canAppeal={result.can_appeal}
                    appealDeadline={result.deadline ? formatDate(result.deadline, true) : null}
                    onAppeal={() => {
                        setAppealRequested(true);
                        setRevealed(true);
                    }}
                    onViewResults={() => {
                        setAppealRequested(false);
                        setRevealed(true);
                    }}
                />
            )}
            <header className="student-results-sheet-header">
                <div className="student-results-sheet-brand">
                    <img src="/assets/usk/logo.png" alt="" width={58} height={58} />
                    <div>
                        <p>Université Simon Kimbangu</p>
                        <span>{[academic.faculty, result.context.program].filter(Boolean).join(' · ')}</span>
                    </div>
                </div>
                <div className="student-results-sheet-identity">
                    <div>
                        <h2 id="student-result-sheet-title" ref={heading} tabIndex={-1}>
                            {fullYear ? 'Résultats de l’année' : 'Fiche de résultats'}
                        </h2>
                        <dl>
                            <div>
                                <dt>Étudiant</dt>
                                <dd>{academic.name}</dd>
                            </div>
                            {academic.matricule && (
                                <div>
                                    <dt>Matricule</dt>
                                    <dd>{academic.matricule}</dd>
                                </div>
                            )}
                            <div>
                                <dt>Niveau et année académique</dt>
                                <dd>{[result.context.level, result.context.year].filter(Boolean).join(' · ')}</dd>
                            </div>
                        </dl>
                    </div>
                    {(celebrate || encourage) && (
                        <button className="student-results-replay" type="button" onClick={replayCelebration}>
                            <Sparkles size={17} aria-hidden="true" /> {celebrate ? 'Revoir la célébration' : 'Revoir le message d’encouragement'}
                        </button>
                    )}
                </div>
            </header>
            {(annualReport || individualReport || annualTranscript) && (
                <div className="student-results-actions">
                    {annualReport && (
                        <a
                            className="student-results-download-primary"
                            href={route('dashboard.student.results.document', {
                                reference: annualReport.reference,
                                kind: annualReport.kind,
                                academic: academicId,
                                semester: 2,
                                first_official: annualReport.first_reference,
                            })}
                        >
                            <Download size={18} aria-hidden="true" /> Télécharger les deux semestres (PDF)
                        </a>
                    )}
                    {individualReport && (
                        <a
                            className={annualReport ? undefined : 'student-results-download-primary'}
                            href={route('dashboard.student.results.document', { reference: result.reference, kind: 'report', academic: academicId })}
                        >
                            <Download size={18} aria-hidden="true" /> {result.period_scope ? 'Bulletin du semestre (PDF)' : 'Bulletin PDF'}
                        </a>
                    )}
                    {annualTranscript && (
                        <a
                            href={route('dashboard.student.results.document', {
                                reference: result.reference,
                                kind: 'transcript',
                                academic: academicId,
                            })}
                        >
                            <Download size={18} aria-hidden="true" /> {separateEditions ? 'Relevé de cette édition (PDF)' : 'Relevé annuel PDF'}
                        </a>
                    )}
                </div>
            )}
            {semester?.number === 2 && !fullYear && (
                <p className="student-results-missing-period">Le premier semestre s’affichera ici dès sa publication.</p>
            )}
            {gradeSections.map((section) => (
                <OfficialGrades key={`${section.result.reference}:${section.periodKey}`} {...section} />
            ))}
            {additionalPeriodKeys.length > 0 && (
                <details className="student-results-disclosure">
                    <summary>Autres périodes publiées dans cette édition</summary>
                    <div className="student-results-other-periods">
                        {additionalPeriodKeys.map((key) => (
                            <OfficialGrades key={key} result={result} periodKey={key} />
                        ))}
                    </div>
                </details>
            )}
            {fullYear && (
                <ResultTotals
                    title="Bilan annuel"
                    units={gradeSections.flatMap(({ result, periodKey }) => unitsInPeriod(result, periodKey))}
                    average={annualDecision && result.annual != null ? `${result.annual} / ${quantity(result.context.scale)}` : null}
                    decision={annualDecision ? result.decision : undefined}
                    creditTotals={annualDecision ? result.credits : compatibleAnnualCredits ? undefined : null}
                    annual
                />
            )}
            <div className="student-results-jury">
                {!annualDecision && (
                    <div>
                        <span>{fullYear && result.period_scope ? 'Décision du jury du deuxième semestre' : 'Décision du jury'}</span>
                        <strong>{result.decision}</strong>
                    </div>
                )}
                <div>
                    <span>Publication</span>
                    <strong>{formatDate(result.published_at, true)}</strong>
                    <span>
                        Session {result.context.session} · Édition {result.edition}
                    </span>
                </div>
            </div>
            {result.ordinary_reference && (
                <Link className="student-results-text-link" href={url(result.ordinary_reference)}>
                    Édition ordinaire de référence <ArrowRight size={16} aria-hidden="true" />
                </Link>
            )}
            {(result.can_appeal || result.deadline || result.appeals.length > 0) && (
                <section className="student-results-appeals" aria-label="Recours">
                    <h3>Recours</h3>
                    {result.deadline && <p>Dépôt possible jusqu’au {formatDate(result.deadline, true)}.</p>}
                    {result.can_appeal && <AppealForm key={result.reference} result={result} academic={academicId} semester={semester?.number} />}
                    {result.appeals.length > 0 && (
                        <ul>
                            {result.appeals.map((appeal) => (
                                <li key={appeal.id}>
                                    Recours n°{appeal.id} · {appeals[appeal.status] ?? appeal.status}
                                    {appeal.response && <p>{appeal.response}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}
        </section>
    );
}

export default function OfficialResults({ data, academic }: { data: OfficialResultsProps; academic: Academic }) {
    const success = usePage<{ flash?: { success?: string } }>().props.flash?.success;
    const selected = data.selected;
    if (!data.items) return null;

    const { semesters } = data;
    const semester =
        semesters.find((item) => item.number === data.selected_semester) ??
        semesters.find((item) => item.reference && item.reference === selected?.reference) ??
        semesters[0];
    const url = (reference?: string | null, semesterNumber?: number) =>
        route('dashboard.student.index', {
            section: 'results',
            academic: academic.id,
            ...(reference && { official: reference }),
            ...(semesterNumber && { semester: semesterNumber }),
        });
    const currentPeriod =
        semester?.reference === selected?.reference && semester?.period_key && selected?.periods[semester.period_key] ? semester.period_key : null;
    const legacyPeriodKeys = selected?.unmapped_period_keys ?? [];
    const published = currentPeriod !== null && semester?.status === 'published';
    // A published sheet that is not split by semester (annual edition): the semester tracker would wrongly say "not available".
    const annualSheet = Boolean(selected && !published && legacyPeriodKeys.length > 0);
    const gradeSections: GradeSection[] = [];
    if (selected && currentPeriod && published) {
        const firstSemester = semester.number === 2 ? semesters.find((item) => item.number === 1 && item.status === 'published') : undefined;
        const firstResult = firstSemester?.reference === selected.reference ? selected : data.first_semester_result;
        if (
            firstSemester?.period_key &&
            firstResult &&
            firstResult.reference === firstSemester.reference &&
            firstResult.periods[firstSemester.period_key]
        ) {
            gradeSections.push({ result: firstResult, periodKey: firstSemester.period_key, semester: firstSemester });
        }
        gradeSections.push({ result: selected, periodKey: currentPeriod, semester });
    }

    return (
        <div className="student-results-page">
            <header className="student-results-header">
                <div>
                    <span>
                        {academic.level} · {academic.year}
                    </span>
                    <h1>Mes résultats</h1>
                </div>
                <span className="student-results-header-icon">
                    <GraduationCap size={28} aria-hidden="true" />
                </span>
            </header>
            {success?.startsWith('Recours enregistré') && (
                <p className="portal-alert" role="status">
                    {success}
                </p>
            )}
            {semesters.length > 0 && !annualSheet && (
                <nav className="student-results-semesters" aria-label="Semestres">
                    {semesters.map((item) => (
                        <Link key={item.number} href={url(null, item.number)} aria-current={semester?.number === item.number ? 'page' : undefined}>
                            <span className="student-results-semester-icon">
                                <CalendarDays size={20} aria-hidden="true" />
                            </span>
                            <span>
                                <strong>{semesterNames[item.number]}</strong>
                                <small data-status={item.status}>{semesterStatus[item.status]}</small>
                            </span>
                        </Link>
                    ))}
                </nav>
            )}
            {selected && currentPeriod && semester && published && (
                <PublishedSheet
                    key={`${selected.reference}:${currentPeriod}`}
                    result={selected}
                    academic={academic}
                    gradeSections={gradeSections}
                    additionalPeriodKeys={legacyPeriodKeys}
                    semester={semester}
                    annualDownload={data.annual_download}
                    url={url}
                />
            )}
            {semester && !published && !annualSheet && <SemesterProgress semester={semester} />}
            {selected && annualSheet && (
                <PublishedSheet
                    key={selected.reference}
                    result={selected}
                    academic={academic}
                    gradeSections={legacyPeriodKeys.map((periodKey) => ({ result: selected, periodKey }))}
                    url={url}
                />
            )}
            {data.items.data.length > 0 && (
                <details className="student-results-panel student-results-editions">
                    <summary>Éditions officielles publiées</summary>
                    <ul>
                        {data.items.data.map((item) => (
                            <li key={item.reference}>
                                <Link href={url(item.reference)} aria-current={selected?.reference === item.reference ? 'page' : undefined}>
                                    <BookOpen size={16} aria-hidden="true" />
                                    <span>
                                        {item.context.session} · Édition {item.edition}
                                        <small>
                                            {item.period_scope ? item.period_label || 'Semestre' : 'Année complète'} ·{' '}
                                            {formatDate(item.published_at, true)}
                                        </small>
                                    </span>
                                    <ArrowRight size={16} aria-hidden="true" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <Pagination value={data.items} />
                </details>
            )}
        </div>
    );
}
