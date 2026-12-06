import type { LucideIcon } from 'lucide-react';

export type Step = { icon: LucideIcon; title: string; text: string };

/** Numbered steps shown as separate cards: number, accent colour, icon, one short sentence. */
export default function StepCards({ title, steps, id }: { title: string; steps: Step[]; id?: string }) {
    return (
        <section className="step-cards" aria-labelledby={id}>
            <h2 id={id}>{title}</h2>
            <ol>
                {steps.map(({ icon: Icon, title: label, text }, index) => (
                    <li key={label} className={`step-card step-card--${(index % 4) + 1}`}>
                        <span className="step-card__number" aria-hidden="true">
                            {index + 1}
                        </span>
                        <Icon className="step-card__icon" size={22} aria-hidden="true" />
                        <strong>{label}</strong>
                        <p>{text}</p>
                    </li>
                ))}
            </ol>
        </section>
    );
}
