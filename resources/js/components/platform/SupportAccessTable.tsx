import { usePagedList } from '@/components/design/ListPager';
import { platformDate } from '@/components/platform/PlatformPage';
import { decision, hours, STATUS, type SupportGrant } from '@/components/platform/supportAccess';
import type { ReactNode } from 'react';

/** Historique des accès d'assistance, avec une colonne d'actions facultative. */
export default function SupportAccessTable({ grants, actions }: { grants: SupportGrant[]; actions?: (grant: SupportGrant) => ReactNode }) {
    const { visible, pager } = usePagedList(grants, 8);
    if (grants.length === 0) return <p className="pf-empty">Aucune demande d’accès d’assistance.</p>;
    return (
        <>
            <div className="ds-table-wrap">
                <table className="ds-table">
                    <thead>
                        <tr>
                            <th scope="col">Demande</th>
                            <th scope="col">État</th>
                            <th scope="col">Motif</th>
                            <th scope="col">Décision</th>
                            {actions && <th scope="col">Actions</th>}
                        </tr>
                    </thead>
                    <tbody>
                        {visible.map((grant) => (
                            <tr key={grant.id}>
                                <td>
                                    {grant.requester ?? '—'}
                                    <small className="ds-muted" style={{ display: 'block' }}>
                                        {platformDate(grant.requested_at)} · lecture seule, {hours(grant.minutes)}
                                    </small>
                                </td>
                                <td>
                                    <span className={`ds-badge ds-badge--${STATUS[grant.status].tone}`}>{STATUS[grant.status].label}</span>
                                    {grant.status === 'active' && grant.expires_at && (
                                        <small className="ds-muted" style={{ display: 'block' }}>
                                            jusqu’à {platformDate(grant.expires_at)}
                                        </small>
                                    )}
                                </td>
                                <td className="ds-muted">{grant.reason}</td>
                                <td className="ds-muted">{decision(grant)}</td>
                                {actions && <td>{actions(grant)}</td>}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {pager}
        </>
    );
}
