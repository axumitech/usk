import { useState } from 'react';
import StudentResultCelebration from '../../components/student/StudentResultCelebration';

export default function ResultCelebrationDemo() {
    const [celebrating, setCelebrating] = useState(true);

    if (celebrating) {
        return (
            <StudentResultCelebration
                studentName="Grâce Ilunga"
                semesterLabel="deuxième semestre"
                yearLabel="Année académique 2025–2026 · L2 Médecine"
                facultyName="Faculté de Médecine"
                achievementLabel="Votre année est validée. Vous passez en L3 !"
                onViewResults={() => setCelebrating(false)}
            />
        );
    }

    return (
        <main style={{ minHeight: '100vh', padding: 'clamp(24px, 6vw, 80px)', background: '#f6f7fb', color: '#17213c', fontFamily: 'DM Sans, sans-serif' }}>
            <div style={{ maxWidth: 960, margin: '0 auto' }}>
                <p style={{ color: '#8b6a20', fontWeight: 700, letterSpacing: '.12em', textTransform: 'uppercase' }}>Université Simon Kimbangu · Démonstration</p>
                <h1 style={{ fontSize: 'clamp(2rem, 5vw, 3.5rem)', marginBottom: 8 }}>Relevé de résultats</h1>
                <p style={{ color: '#65708a', marginTop: 0 }}>Grâce Ilunga · L2 Médecine · Année académique 2025–2026</p>
                <section style={{ marginTop: 36, padding: 28, borderRadius: 22, background: '#fff', boxShadow: '0 18px 55px #18244712' }}>
                    <h2>Semestre 1 — Validé</h2>
                    <p>Moyenne : <strong>14,20 / 20</strong> · Crédits acquis : <strong>30 / 30</strong></p>
                    <h2 style={{ marginTop: 28 }}>Semestre 2 — Validé</h2>
                    <p>Moyenne : <strong>15,10 / 20</strong> · Crédits acquis : <strong>30 / 30</strong></p>
                    <hr style={{ border: 0, borderTop: '1px solid #e8ebf2', margin: '28px 0' }} />
                    <p style={{ fontSize: '1.15rem' }}>Décision du jury : <strong style={{ color: '#16724e' }}>Admise en L3</strong></p>
                    <button type="button" onClick={() => setCelebrating(true)} style={{ marginTop: 12, padding: '13px 20px', border: 0, borderRadius: 12, background: '#163d77', color: '#fff', fontWeight: 700, cursor: 'pointer' }}>
                        Rejouer la célébration
                    </button>
                </section>
                <p style={{ marginTop: 24, color: '#7d879a', fontSize: 13 }}>Données fictives — démonstration locale uniquement.</p>
            </div>
        </main>
    );
}
