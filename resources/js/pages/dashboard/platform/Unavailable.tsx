import { Button, buttonClass } from '@/components/design/Button';
import { useDashboardTheme } from '@/hooks/use-dashboard-theme';
import { Head, router } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import '../../../../css/dashboard/platform.css';
import '../../../../css/dashboard/system.css';

type Props = { status: string; label: string; reason: string | null; signedIn: boolean };

const explanations: Record<string, string> = {
    suspended: 'L’accès à l’application est suspendu. Vos données sont conservées et seront de nouveau accessibles à la réactivation.',
    maintenance: 'L’établissement est en maintenance. Vos données sont conservées ; l’accès revient dès la fin de l’intervention.',
    setup: 'L’établissement est en cours de configuration. L’application ouvrira dès que l’administration aura terminé.',
};

/** Page affichée à tout compte écarté quand l'établissement n'est pas actif. Le super administrateur n'y est jamais renvoyé. */
export default function Unavailable({ status, label, reason, signedIn }: Props) {
    const { resolved } = useDashboardTheme();

    return (
        <main className="usk-dashboard pf-unavailable" data-dashboard-theme={resolved}>
            <Head title={`Établissement ${label.toLocaleLowerCase('fr-FR')}`} />
            <section className="ds-card" aria-labelledby="unavailable-title">
                <span className="pf-section__icon" aria-hidden="true">
                    <Building2 size={26} />
                </span>
                <h1 id="unavailable-title">Établissement {label.toLocaleLowerCase('fr-FR')}</h1>
                <p className="ds-muted">{explanations[status] ?? explanations.maintenance}</p>
                {reason && <p className="pf-unavailable__reason">{reason}</p>}
                {signedIn ? (
                    <Button variant="secondary" onClick={() => router.post('/app/logout')}>
                        Se déconnecter
                    </Button>
                ) : (
                    <a className={buttonClass({ variant: 'secondary' })} href="/">
                        Revenir au site
                    </a>
                )}
            </section>
        </main>
    );
}
