import { formatAmount, tuitionPlan, type AdmissionFaculty, type AdmissionLevel, type CandidateCategory } from '@/lib/admissions';
import { ArrowUpRight, Calculator, Check, Download, Printer } from 'lucide-react';
import { useState } from 'react';
type Props = {
    faculties: AdmissionFaculty[];
    year: string | null;
    faculty: AdmissionFaculty;
    level: AdmissionLevel;
    setFacultyId: (id: string) => void;
    setLevelId: (id: number) => void;
    category: CandidateCategory;
    setCategory: (category: CandidateCategory) => void;
};
export default function FeeSimulator({ faculties, year, faculty, level, setFacultyId, setLevelId, category, setCategory }: Props) {
    const [downloaded, setDownloaded] = useState(false);
    const plan = tuitionPlan(level, category);
    const categoryName = category === 'national' ? 'Candidat national' : 'Candidat étranger';
    const estimateNote =
        'Frais académiques uniquement. Dossier, tests, frais annexes et dépenses personnelles à prévoir séparément. Échéances à confirmer auprès du service.';
    const download = () => {
        if (!plan) return;
        const tranches = plan.tranches_cents.map((cents, index) => `Tranche ${index + 1} : ${formatAmount(cents, plan.currency)}`).join('\n');
        const text = `UNIVERSITÉ SIMON KIMBANGU\nEstimation des frais ${year ?? ''}\n\n${faculty.name}\n${level.title}\n${categoryName}\n\n${tranches}\nTotal académique : ${formatAmount(plan.total_cents, plan.currency)}\n\n${estimateNote}\nCette estimation ne confirme ni l’admission ni une échéance de paiement.\n`;
        const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = `USK-estimation-${level.id}-${category}.txt`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        setDownloaded(true);
    };
    return (
        <section className="adm-section adm-simulator" id="simulateur" data-admission-section>
            <div className="usk-container">
                <div className="adm-section-top">
                    <span className="usk-eyebrow">Votre budget, en toute clarté</span>
                    <span>04 / SIMULATEUR</span>
                </div>
                <div className="adm-simulator-layout">
                    <div className="adm-simulator-inputs">
                        <span className="adm-line-icon">
                            <Calculator size={29} strokeWidth={1.3} />
                        </span>
                        <h2>
                            Faites le calcul.
                            <br />
                            <em>Voyez plus loin.</em>
                        </h2>
                        <p>Choisissez votre situation et découvrez immédiatement la répartition de vos frais académiques.</p>
                        <label htmlFor="estimate-faculty">
                            Votre faculté
                            <select id="estimate-faculty" value={faculty.id} onChange={(e) => setFacultyId(e.target.value)}>
                                {faculties.map((f) => (
                                    <option key={f.id} value={f.id}>
                                        {f.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label htmlFor="estimate-level">
                            Votre niveau
                            <select id="estimate-level" value={level.id} onChange={(e) => setLevelId(Number(e.target.value))}>
                                {faculty.levels.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {option.title}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <fieldset>
                            <legend>Votre catégorie</legend>
                            <div className="adm-segmented">
                                <button type="button" aria-pressed={category === 'national'} onClick={() => setCategory('national')}>
                                    National
                                </button>
                                <button type="button" aria-pressed={category === 'international'} onClick={() => setCategory('international')}>
                                    Étranger
                                </button>
                            </div>
                        </fieldset>
                    </div>
                    <div className="adm-estimate" id="admission-estimate">
                        <div className="adm-estimate-brand">
                            <img src="/assets/usk/logo.png" alt="USK" />
                            <div>
                                <span>UNIVERSITÉ SIMON KIMBANGU</span>
                                <strong>Votre estimation de frais</strong>
                            </div>
                            <span>{year}</span>
                        </div>
                        <div aria-live="polite" aria-atomic="true">
                            <div className="adm-estimate-meta">
                                <span>{faculty.shortName}</span>
                                <span>{categoryName}</span>
                            </div>
                            <span className="adm-estimate-label">TOTAL DES FRAIS ACADÉMIQUES</span>
                            {plan ? (
                                <>
                                    <p className="adm-estimate-total">
                                        {new Intl.NumberFormat('fr-CD').format(plan.total_cents / 100)}
                                        <span>{plan.currency}</span>
                                    </p>
                                    <p className="adm-estimate-regime">{level.title}</p>
                                    <div className="adm-estimate-split">
                                        {plan.tranches_cents.map((cents, index) => (
                                            <div key={index}>
                                                <span>{String(index + 1).padStart(2, '0')}</span>
                                                <p>{index === 0 ? 'Première tranche' : `Tranche ${index + 1}`}</p>
                                                <strong>{formatAmount(cents, plan.currency)}</strong>
                                            </div>
                                        ))}
                                    </div>
                                    <div className="adm-estimate-bar" aria-hidden="true">
                                        <span style={{ width: `${(plan.tranches_cents[0] / plan.total_cents) * 100}%` }} />
                                        <span />
                                    </div>
                                </>
                            ) : (
                                <p className="adm-estimate-regime">Le montant de {level.title} est communiqué par le service des finances.</p>
                            )}
                            <p className="adm-estimate-note">{estimateNote}</p>
                        </div>
                        <div className="adm-estimate-actions">
                            <button type="button" onClick={download} disabled={!plan}>
                                {downloaded ? <Check size={15} /> : <Download size={15} />}Télécharger (.txt)
                            </button>
                            <button type="button" onClick={() => window.print()} aria-label="Imprimer / PDF : imprimer ou enregistrer le résultat">
                                <Printer size={15} />
                                Imprimer / PDF
                            </button>
                        </div>
                        <div className="adm-estimate-footer">
                            <span>Barème en vigueur{year && ` · ${year}`}</span>
                            <a href="#frais">
                                Voir le détail <ArrowUpRight size={13} />
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
