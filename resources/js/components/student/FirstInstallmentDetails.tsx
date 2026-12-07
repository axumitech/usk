import { formatDate } from '@/lib/studentEnrollment';
import { money, type FirstInstallment } from './types';

export default function FirstInstallmentDetails({ installment }: { installment: FirstInstallment }) {
    if (installment.status === 'absent') {
        return <p>Le service financier doit encore établir la première tranche.</p>;
    }
    if (installment.status === 'invalid') {
        return <p>Le service financier doit vérifier le barème de la première tranche.</p>;
    }

    const amount = (cents: number | null) => (cents === null ? '—' : money(cents, installment.currency));
    const activation = installment.activation;

    return (
        <>
            {installment.due_at && (
                <p>
                    Date limite <time dateTime={installment.due_at}>{formatDate(installment.due_at)}</time>
                </p>
            )}
            <dl className="usk-facts">
                <div>
                    <dt>Montant attendu</dt>
                    <dd>{amount(installment.amount_cents)}</dd>
                </div>
                <div>
                    <dt>Versements validés sur cette tranche</dt>
                    <dd>{amount(installment.paid_cents)}</dd>
                </div>
                <div>
                    <dt>Remises et aides approuvées</dt>
                    <dd>{amount(installment.waived_cents)}</dd>
                </div>
                <div>
                    <dt>Reste dû sur cette tranche</dt>
                    <dd>{amount(installment.remaining_cents)}</dd>
                </div>
            </dl>
            {activation && (
                <>
                    <dl className="usk-facts">
                        <div>
                            <dt>Seuil d’activation initiale</dt>
                            <dd>{activation.percentage === null ? 'À configurer' : `${activation.percentage} %`}</dd>
                        </div>
                        <div>
                            <dt>Montant validé nécessaire pour l’activation</dt>
                            <dd>{amount(activation.required_cents)}</dd>
                        </div>
                        <div>
                            <dt>Reste à valider pour l’activation</dt>
                            <dd>{amount(activation.remaining_cents)}</dd>
                        </div>
                    </dl>
                    <p className="usk-facts-note">
                        Le seuil tient compte des aides approuvées. Seuls les versements validés et affectés à cette tranche comptent pour
                        l’activation.
                    </p>
                </>
            )}
        </>
    );
}

export function EnrollmentActivationStatus({
    installment,
    status,
    admitted = false,
}: {
    installment: FirstInstallment;
    status: string;
    admitted?: boolean;
}) {
    const activation = installment.activation;
    if (!activation?.automatic) return admitted ? <p>Admission acceptée.</p> : null;

    return (
        <>
            {admitted && <p>Admission acceptée.</p>}
            {status === 'confirmed' ? (
                <p>Inscription confirmée. Le solde financier restant demeure dû selon votre échéancier.</p>
            ) : status === 'pending_confirmation' ? (
                <>
                    <p>Activation initiale en attente.</p>
                    {activation.blocker ? (
                        <>
                            <p>{activation.blocker}</p>
                            <p>
                                {activation.action_required ||
                                    (installment.status === 'absent' || installment.status === 'invalid' || activation.percentage === null
                                        ? 'Contactez le service financier pour régulariser cette condition.'
                                        : (activation.remaining_cents ?? 0) > 0
                                          ? 'Faites vérifier vos versements et leur affectation à la première tranche par le service financier.'
                                          : 'Contactez le service des inscriptions ou le service financier pour régulariser votre dossier.')}
                            </p>
                        </>
                    ) : (
                        <p>Le seuil est atteint. La confirmation automatique est en cours de vérification.</p>
                    )}
                </>
            ) : null}
        </>
    );
}

/** Résumé court pour l'accueil : ce qu'il reste à payer pour confirmer l'inscription. Le détail est dans Finances. */
export function ActivationSummary({ installment, admitted = false }: { installment: FirstInstallment; admitted?: boolean }) {
    const activation = installment.activation;
    const amount = (cents: number | null | undefined) => (cents === null || cents === undefined ? '—' : money(cents, installment.currency));
    const remaining = activation?.remaining_cents ?? null;
    const reachable = activation?.automatic && activation.percentage !== null && installment.status !== 'absent' && installment.status !== 'invalid';

    return (
        <>
            <p className="portal-alert__title">
                <strong>{admitted ? 'Admission acceptée : encore une étape.' : 'Inscription en attente de confirmation.'}</strong>
            </p>
            {reachable && remaining !== null && remaining > 0 ? (
                <p>
                    Payez encore <strong>{amount(remaining)}</strong> ({activation!.percentage} % de la première tranche)
                    {installment.due_at && (
                        <>
                            {' '}avant le <time dateTime={installment.due_at}>{formatDate(installment.due_at)}</time>
                        </>
                    )}{' '}
                    pour confirmer votre inscription. Un paiement compte une fois validé par le service financier.
                </p>
            ) : reachable ? (
                <p>Le montant nécessaire est atteint : la confirmation de votre inscription est en cours.</p>
            ) : (
                <p>{activation?.action_required || activation?.blocker || 'Le service financier doit encore établir vos frais. Revenez plus tard.'}</p>
            )}
        </>
    );
}
