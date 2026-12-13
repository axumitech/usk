import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { usePagedList } from '@/components/design/ListPager';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link, useForm } from '@inertiajs/react';
import { History, MonitorSmartphone, ShieldAlert, UserRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { BreakGlassNotice } from './Accounts';
import { readableAction, roleLabel, type AccountDetail, type BreakGlass } from './types';

type Props = { account: AccountDetail; self: boolean; breakGlass: BreakGlass };
type Action = 'suspend' | 'reactivate' | 'revoke';

const base = '/app/dashboard/platform/accounts';
const severityTone = { info: 'info', warning: 'warning', critical: 'danger' } as const;

/** Formulaire motivé d'une action sur le compte (suspension, réactivation, fermeture de sessions). */
function ActionForm({
    account,
    action,
    session,
    label,
    danger,
    onDone,
}: {
    account: AccountDetail;
    action: Action;
    session?: string;
    label: string;
    danger?: boolean;
    onDone: () => void;
}) {
    const form = useForm({ reason: '', session: session ?? '' });
    const path = action === 'revoke' ? 'sessions/revoke' : action;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ reason: data.reason, ...(session ? { session } : {}) }));
        form.post(`${base}/${account.id}/${path}`, { preserveScroll: true, onSuccess: onDone });
    };
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form className="pf-inline-form" onSubmit={submit}>
            <Field label="Motif (inscrit dans le journal d’audit)" error={form.errors.reason ?? errors.account ?? errors.session} required>
                <input
                    className="ds-input"
                    required
                    minLength={8}
                    maxLength={500}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    autoFocus
                />
            </Field>
            <div className="pf-module__actions">
                <Button type="submit" variant={danger ? 'danger' : 'primary'} loading={form.processing}>
                    {label}
                </Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Annuler
                </Button>
            </div>
        </form>
    );
}

export default function Account({ account, self, breakGlass }: Props) {
    const [open, setOpen] = useState<string | null>(null);
    const sessions = usePagedList(account.sessions, 6);
    const events = usePagedList(account.events, 8);
    const history = usePagedList(account.history, 8);
    const close = () => setOpen(null);
    const superAdmin = account.roles.includes('super-admin');
    const lastSuperAdmin = superAdmin && account.active && breakGlass.active <= breakGlass.minimum;

    return (
        <PlatformPage
            title={account.name}
            description="Fiche du compte : identité, rôles, sessions et derniers événements de sécurité. Aucune donnée scolaire ou financière n’est affichée ici."
            actions={
                <Link className="ds-link" href={base}>
                    Retour aux comptes
                </Link>
            }
        >
            {superAdmin && <BreakGlassNotice breakGlass={breakGlass} />}
            <PlatformSection icon={<UserRound size={20} />} title="Compte" description={account.email}>
                <dl className="pf-stats">
                    <div>
                        <dt>État</dt>
                        <dd>
                            <span className={`ds-badge ds-badge--${account.active ? 'success' : 'danger'}`}>
                                {account.active ? 'Actif' : 'Suspendu'}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt>Rôles</dt>
                        <dd className="pf-stats__text">{account.roles.map(roleLabel).join(', ') || '—'}</dd>
                    </div>
                    <div>
                        <dt>Double authentification</dt>
                        <dd className="pf-stats__text">{account.mfa ? 'Activée' : 'Non activée'}</dd>
                    </div>
                    <div>
                        <dt>Dernière connexion</dt>
                        <dd className="pf-stats__text">
                            {platformDate(account.last_login_at)}
                            {account.last_login_ip && <small className="ds-muted pf-journal__device">{account.last_login_ip}</small>}
                        </dd>
                    </div>
                    <div>
                        <dt>Créé le</dt>
                        <dd className="pf-stats__text">{platformDate(account.created_at)}</dd>
                    </div>
                    {!account.active && (
                        <div>
                            <dt>Suspendu le</dt>
                            <dd className="pf-stats__text">{platformDate(account.suspended_at)}</dd>
                        </div>
                    )}
                </dl>
                {self ? (
                    <p className="pf-inline-form__note">C’est votre compte : seul l’autre super administrateur peut le suspendre.</p>
                ) : account.active ? (
                    open === 'suspend' ? (
                        <ActionForm account={account} action="suspend" label="Suspendre le compte" danger onDone={close} />
                    ) : (
                        <div className="pf-module__actions">
                            <Button variant="danger-outline" onClick={() => setOpen('suspend')}>
                                Suspendre le compte
                            </Button>
                            <span className="pf-inline-form__note">
                                {lastSuperAdmin
                                    ? 'La plateforme doit garder deux super administrateurs actifs : cette suspension sera refusée.'
                                    : 'Ferme immédiatement ses sessions ; aucune donnée n’est supprimée et le compte peut être réactivé.'}
                            </span>
                        </div>
                    )
                ) : open === 'reactivate' ? (
                    <ActionForm account={account} action="reactivate" label="Réactiver le compte" onDone={close} />
                ) : (
                    <Button variant="primary" onClick={() => setOpen('reactivate')}>
                        Réactiver le compte
                    </Button>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<MonitorSmartphone size={20} />}
                title="Sessions"
                description={
                    account.sessionsReadable
                        ? `${account.sessions.length} session(s) enregistrée(s). Fermer une session déconnecte l’appareil à sa prochaine action.`
                        : 'Les sessions ne sont pas stockées en base sur ce serveur : seule la fermeture de toutes les sessions est possible.'
                }
                actions={
                    account.active && open !== 'revoke-all' ? (
                        <Button size="sm" variant="secondary" onClick={() => setOpen('revoke-all')}>
                            {self ? 'Fermer mes autres sessions' : 'Fermer toutes les sessions'}
                        </Button>
                    ) : undefined
                }
            >
                {open === 'revoke-all' && (
                    <ActionForm account={account} action="revoke" label="Fermer les sessions et révoquer les jetons" danger onDone={close} />
                )}
                {account.sessions.length === 0 ? (
                    <p className="pf-empty">Aucune session ouverte.</p>
                ) : (
                    <>
                        <ul className="pf-incidents">
                            {sessions.visible.map((session) => (
                                <li key={session.reference} className="pf-incident">
                                    <div className="pf-incident__main">
                                        <span className={`ds-badge ds-badge--${session.active ? 'success' : 'info'}`}>
                                            {session.active ? 'Active' : 'Expirée'}
                                        </span>
                                        <code>{session.ip ?? 'adresse inconnue'}</code>
                                        <span className="ds-muted">dernière activité le {platformDate(session.last_activity)}</span>
                                        {open !== session.reference && (
                                            <Button size="sm" variant="secondary" onClick={() => setOpen(session.reference)}>
                                                Fermer
                                            </Button>
                                        )}
                                    </div>
                                    {session.device && <small className="ds-muted">{session.device}</small>}
                                    {open === session.reference && (
                                        <ActionForm
                                            account={account}
                                            action="revoke"
                                            session={session.reference}
                                            label="Fermer cette session"
                                            danger
                                            onDone={close}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                        {sessions.pager}
                    </>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<ShieldAlert size={20} />}
                title="Derniers événements de sécurité"
                description="Connexions, échecs, verrouillages et changements de protection de ce compte."
            >
                {account.events.length === 0 ? (
                    <p className="pf-empty">Aucun événement enregistré pour ce compte.</p>
                ) : (
                    <>
                        <ol className="pf-logs">
                            {events.visible.map((event) => (
                                <li key={event.id}>
                                    <span className={`ds-badge ds-badge--${severityTone[event.severity]}`}>{event.label}</span>
                                    <time>{platformDate(event.at)}</time>
                                    <code>{[event.ip, event.device].filter(Boolean).join(' · ') || '—'}</code>
                                </li>
                            ))}
                        </ol>
                        {events.pager}
                    </>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<History size={20} />}
                title="Historique du compte"
                description="Suspensions, réactivations, sessions fermées et changements de protection, avec leur motif."
            >
                {account.history.length === 0 ? (
                    <p className="pf-empty">Aucune action enregistrée sur ce compte.</p>
                ) : (
                    <>
                        <ol className="pf-logs">
                            {history.visible.map((row) => (
                                <li key={row.id}>
                                    <span className="ds-badge ds-badge--brand">{readableAction(row.action)}</span>
                                    <time>{platformDate(row.at)}</time>
                                    <code>
                                        {row.actor}
                                        {row.reason ? ` — ${row.reason}` : ''}
                                    </code>
                                </li>
                            ))}
                        </ol>
                        {history.pager}
                    </>
                )}
            </PlatformSection>
        </PlatformPage>
    );
}
