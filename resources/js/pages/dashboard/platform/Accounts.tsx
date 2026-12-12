import Alert from '@/components/design/Alert';
import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link, router } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { roleLabel, type AccountRow, type BreakGlass, type Paginated } from './types';

type Filters = { q: string; role: string; state: string; mfa: string };
type Props = { filters: Filters; accounts: Paginated<AccountRow>; roles: string[]; breakGlass: BreakGlass };

const base = '/app/dashboard/platform/accounts';

export function BreakGlassNotice({ breakGlass }: { breakGlass: BreakGlass }) {
    if (breakGlass.active >= breakGlass.minimum && breakGlass.with_mfa >= breakGlass.minimum) {
        return null;
    }
    return (
        <Alert tone="warning" title="Compte de secours manquant">
            {breakGlass.active < breakGlass.minimum
                ? `Seulement ${breakGlass.active} super administrateur actif. Désignez-en un second, pour une autre personne, afin de ne jamais perdre l’accès à la console.`
                : `${breakGlass.active - breakGlass.with_mfa} super administrateur(s) sans double authentification. Chaque compte de secours doit l’activer et garder ses codes hors ligne.`}{' '}
            Procédure : docs/security-audit/12-RECUPERATION-SUPER-ADMIN.md.
        </Alert>
    );
}

export default function Accounts({ filters, accounts, roles, breakGlass }: Props) {
    const [draft, setDraft] = useState(filters);
    const set = (key: keyof Filters) => (event: { target: { value: string } }) => setDraft({ ...draft, [key]: event.target.value });
    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(base, Object.fromEntries(Object.entries(draft).filter(([, value]) => value !== '')), { preserveScroll: true });
    };

    return (
        <PlatformPage
            title="Comptes et sessions"
            description="Tous les comptes de la plateforme : identité, rôles, état, double authentification et sessions ouvertes. Aucune donnée scolaire ou financière n’est affichée ici."
        >
            <BreakGlassNotice breakGlass={breakGlass} />
            <PlatformSection
                icon={<Users size={20} />}
                title="Comptes"
                description={`${accounts.total.toLocaleString('fr-FR')} compte(s) correspondent aux filtres.`}
            >
                <form className="pf-filters" onSubmit={apply}>
                    <Field label="Nom ou adresse e-mail">
                        <input className="ds-input" type="search" value={draft.q} onChange={set('q')} />
                    </Field>
                    <Field label="Rôle">
                        <select className="ds-input" value={draft.role} onChange={set('role')}>
                            <option value="">Tous</option>
                            {roles.map((role) => (
                                <option key={role} value={role}>
                                    {roleLabel(role)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="État">
                        <select className="ds-input" value={draft.state} onChange={set('state')}>
                            <option value="">Tous</option>
                            <option value="active">Actifs</option>
                            <option value="suspended">Suspendus</option>
                        </select>
                    </Field>
                    <Field label="Double authentification">
                        <select className="ds-input" value={draft.mfa} onChange={set('mfa')}>
                            <option value="">Indifférent</option>
                            <option value="on">Activée</option>
                            <option value="off">Non activée</option>
                        </select>
                    </Field>
                    <div className="pf-module__actions">
                        <Button type="submit" variant="primary">
                            Filtrer
                        </Button>
                        <Link className="ds-link" href={base}>
                            Effacer
                        </Link>
                    </div>
                </form>

                {accounts.data.length === 0 ? (
                    <p className="pf-empty">Aucun compte ne correspond à ces filtres.</p>
                ) : (
                    <div className="ds-table-wrap">
                        <table className="ds-table pf-journal">
                            <thead>
                                <tr>
                                    <th scope="col">Compte</th>
                                    <th scope="col">Rôles</th>
                                    <th scope="col">État</th>
                                    <th scope="col">Dernière connexion</th>
                                    <th scope="col">Sessions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {accounts.data.map((account) => (
                                    <tr key={account.id}>
                                        <td>
                                            <Link className="ds-link" href={`${base}/${account.id}`}>
                                                {account.name}
                                            </Link>
                                            <small className="ds-muted pf-journal__device">{account.email}</small>
                                        </td>
                                        <td>{account.roles.map(roleLabel).join(', ') || '—'}</td>
                                        <td>
                                            <span className={`ds-badge ds-badge--${account.active ? 'success' : 'danger'}`}>
                                                {account.active ? 'Actif' : 'Suspendu'}
                                            </span>{' '}
                                            {!account.mfa && <span className="ds-badge ds-badge--warning">Sans double authentification</span>}
                                        </td>
                                        <td>{platformDate(account.last_login_at)}</td>
                                        <td>{account.sessions ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {accounts.last_page > 1 && (
                    <nav className="pf-pager" aria-label="Pagination">
                        {accounts.prev_page_url ? (
                            <Link href={accounts.prev_page_url} preserveScroll>
                                Précédent
                            </Link>
                        ) : (
                            <span aria-disabled="true">Précédent</span>
                        )}
                        <span>
                            Page {accounts.current_page} sur {accounts.last_page}
                        </span>
                        {accounts.next_page_url ? (
                            <Link href={accounts.next_page_url} preserveScroll>
                                Suivant
                            </Link>
                        ) : (
                            <span aria-disabled="true">Suivant</span>
                        )}
                    </nav>
                )}
            </PlatformSection>
        </PlatformPage>
    );
}
