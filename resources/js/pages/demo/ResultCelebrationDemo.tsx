import { useState } from 'react';
import StudentResultCelebration from '../../components/student/StudentResultCelebration';
import StudentResultEncouragement from '../../components/student/StudentResultEncouragement';

type Scene = 'success' | 'failure' | null;

export default function ResultCelebrationDemo() {
    const initial: Scene =
        typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('scenario') === 'echec' ? 'failure' : 'success';
    const [scene, setScene] = useState<Scene>(initial);
    const [outcome, setOutcome] = useState<'success' | 'failure'>(initial ?? 'success');

    const play = (next: 'success' | 'failure') => {
        setOutcome(next);
        setScene(next);
    };

    if (scene === 'success') {
        return (
            <StudentResultCelebration
                studentName="Grâce Ilunga"
                semesterLabel="deuxième semestre"
                yearLabel="Année académique 2025–2026 · L2 Médecine"
                facultyName="Faculté de Médecine"
                achievementLabel="Votre année est validée. Vous passez en L3 !"
                onViewResults={() => setScene(null)}
            />
        );
    }

    if (scene === 'failure') {
        return (
            <StudentResultEncouragement
                studentName="Grâce Ilunga"
                yearLabel="Année académique 2025–2026 · L2 Médecine"
                facultyName="Faculté de Médecine"
                canAppeal
                appealDeadline="15 juillet 2026"
                onAppeal={() => setScene(null)}
                onViewResults={() => setScene(null)}
            />
        );
    }

    const passed = outcome === 'success';
    const button = (primary: boolean) => ({
        marginTop: 12,
        marginRight: 12,
        padding: '13px 20px',
        border: primary ? 0 : '1px solid #163d77',
        borderRadius: 12,
        background: primary ? '#163d77' : '#fff',
        color: primary ? '#fff' : '#163d77',
        fontWeight: 700,
        cursor: 'pointer',
    });

    return (
        <main
            style={{
                minHeight: '100vh',
                padding: 'clamp(24px, 6vw, 80px)',
                background: '#f6f7fb',
                color: '#17213c',
                fontFamily: 'DM Sans, sans-serif',
            }}
        >
            <div style={{ maxWidth: 960, margin: '0 auto' }}>
                <p style={{ color: '#8b6a20', fontWeight: 700, letterSpacing: '.12em', textTransform: 'uppercase' }}>
                    Université Simon Kimbangu · Démonstration
                </p>
                <h1 style={{ fontSize: 'clamp(2rem, 5vw, 3.5rem)', marginBottom: 8 }}>Relevé de résultats</h1>
                <p style={{ color: '#65708a', marginTop: 0 }}>Grâce Ilunga · L2 Médecine · Année académique 2025–2026</p>
                <section style={{ marginTop: 36, padding: 28, borderRadius: 22, background: '#fff', boxShadow: '0 18px 55px #18244712' }}>
                    <h2>Semestre 1 — {passed ? 'Validé' : 'Non validé'}</h2>
                    <p>
                        Moyenne : <strong>{passed ? '14,20' : '8,40'} / 20</strong> · Crédits acquis : <strong>{passed ? '30' : '12'} / 30</strong>
                    </p>
                    <h2 style={{ marginTop: 28 }}>Semestre 2 — {passed ? 'Validé' : 'Non validé'}</h2>
                    <p>
                        Moyenne : <strong>{passed ? '15,10' : '9,10'} / 20</strong> · Crédits acquis : <strong>{passed ? '30' : '18'} / 30</strong>
                    </p>
                    <hr style={{ border: 0, borderTop: '1px solid #e8ebf2', margin: '28px 0' }} />
                    <p style={{ fontSize: '1.15rem' }}>
                        Décision du jury :{' '}
                        <strong style={{ color: passed ? '#16724e' : '#a4372b' }}>
                            {passed ? 'Admise en L3' : 'Ajournée — reprise des UE non acquises'}
                        </strong>
                    </p>
                    <button type="button" onClick={() => play('success')} style={button(passed)}>
                        Rejouer la réussite
                    </button>
                    <button type="button" onClick={() => play('failure')} style={button(!passed)}>
                        Voir la version échec
                    </button>
                </section>
                <p style={{ marginTop: 24, color: '#7d879a', fontSize: 13 }}>Données fictives — démonstration locale uniquement.</p>
            </div>
        </main>
    );
}
