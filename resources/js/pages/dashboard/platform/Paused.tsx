import { buttonClass } from '@/components/design/Button';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { Head, Link } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import '../../../../css/dashboard/platform.css';

/** Page affichée quand un module est en pause pour réparation. */
export default function Paused({ module, reason }: { module: string; reason: string }) {
    return (
        <Dashboard>
            <Head title={`${module} — maintenance`} />
            <section className="ds-card" style={{ maxWidth: 640, margin: '48px auto', textAlign: 'center', padding: 32 }}>
                <span className="pf-section__icon" style={{ margin: '0 auto 16px', width: 56, height: 56 }} aria-hidden="true">
                    <Wrench size={26} />
                </span>
                <h1 style={{ margin: 0, fontSize: 24 }}>« {module} » est en maintenance</h1>
                <p className="ds-muted" style={{ margin: '12px 0 4px' }}>
                    L’équipe technique corrige ce module. Vos données sont conservées ; il rouvrira dès la fin de l’intervention.
                </p>
                <p style={{ margin: '12px 0 24px', fontWeight: 600 }}>{reason}</p>
                <Link href="/app/dashboard" className={buttonClass({ variant: 'primary' })}>
                    Revenir à l’accueil
                </Link>
            </section>
        </Dashboard>
    );
}
