import { Link, usePage } from '@inertiajs/react';

/** The student card goes through five steps; each page shows where it stands in the flow. */
const steps = [
    { component: 'dashboard/cardTemplates/Index', label: 'Modèles', route: 'dashboard.admin.card-templates.index' },
    { component: 'dashboard/cardRequests/Index', label: 'Éligibilité', route: 'dashboard.admin.card-requests.index' },
    { component: 'dashboard/cardIssuance/Printing', label: 'Impression', route: 'dashboard.admin.card-issuance.printing' },
    { component: 'dashboard/cardIssuance/Delivery', label: 'Remise', route: 'dashboard.admin.card-issuance.delivery' },
    { component: 'dashboard/cardIssuance/NfcCards', label: 'Badge NFC', route: 'dashboard.admin.card-issuance.nfc.index' },
];

export default function CardStepsNav() {
    const { component } = usePage();
    return (
        <nav className="ds-tabs" aria-label="Étapes de la carte étudiante">
            {steps.map((step, index) => (
                <Link key={step.route} href={route(step.route)} aria-current={component === step.component ? 'page' : undefined}>
                    <span className="ds-count">{index + 1}</span>
                    {step.label}
                </Link>
            ))}
        </nav>
    );
}
