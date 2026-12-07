import AdminModal from '@/components/admin/AdminModal';
import Pagination from '@/components/admin/Pagination';
import { FlashToast } from '@/components/admin/toast';
import { Button } from '@/components/design/Button';
import { normalizeSearch } from '@/components/design/comboboxFilter';
import EmptyState from '@/components/design/EmptyState';
import StatusBadge from '@/components/design/StatusBadge';
import Dashboard from '@/components/layouts/Dashboard/Dashboard';
import { dateTime } from '@/pages/dashboard/teaching/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, KeyRound, ListFilter, Mail, Power, UserPlus, UserRound } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import '../../../../css/dashboard/academic-results.css';
import '../../../../css/dashboard/accounts.css';
import '../../../../css/dashboard/student-academic.css';
import '../../../../css/student-portal.css';

type Option = { id: number; name: string };
type Role = { key: string; label: string; scope: 'faculties' | 'departments' | 'promotions' | null; paused?: boolean };
type Account = {
    id: number;
    name: string;
    email: string;
    verified: boolean;
    active: boolean;
    last_login_at: string | null;
    roles: string[];
    faculties: string[];
};
type Access = { roles: string[]; permissions: string[]; faculties: number[]; departments: number[]; promotions: number[] };
type Selected = Account & {
    last_name: string;
    first_name: string;
    post_name: string | null;
    is_self: boolean;
    is_admin: boolean;
    is_student: boolean;
    identity_editable: boolean;
    access: Access;
    promotions: Option[];
    history: { id: number; action: string; reason: string | null; created_at: string; actor: string | null }[];
};
type Props = {
    filters: { q: string; role: string; state: string };
    accounts: { data: Account[]; total: number };
    selected: Selected | null;
    roles: Role[];
    permissions: { key: string; label: string }[];
    faculties: Option[];
    departments: Option[];
};

const prefix = 'dashboard.admin.accounts.';
const actions: Record<string, string> = {
    institutional_account_created: 'Compte créé',
    institutional_account_identity: 'Identité modifiée',
    institutional_account_access: 'Fonctions ou rattachements modifiés',
    institutional_account_activated: 'Compte réactivé',
    institutional_account_deactivated: 'Compte désactivé',
    institutional_admin_granted: 'Administration institutionnelle attribuée',
    institutional_admin_revoked: 'Administration institutionnelle retirée',
};

function Field({ label, error, children, hint }: { label: string; error?: string; children: ReactNode; hint?: string }) {
    return (
        <label className="account-field">
            <span>{label}</span>
            {children}
            {hint && <small>{hint}</small>}
            {error && <em role="alert">{error}</em>}
        </label>
    );
}

function Choices({
    legend,
    options,
    value,
    onChange,
    error,
    empty,
}: {
    legend: string;
    options: { value: string | number; label: string }[];
    value: (string | number)[];
    onChange: (value: (string | number)[]) => void;
    error?: string;
    empty?: string;
}) {
    const [query, setQuery] = useState('');
    const needle = normalizeSearch(query);
    // Les éléments déjà cochés restent visibles pendant la recherche.
    const shown = needle ? options.filter((option) => value.includes(option.value) || normalizeSearch(option.label).includes(needle)) : options;
    return (
        <fieldset className="account-choices">
            <legend>
                {legend}
                {value.length > 0 && (
                    <span className="account-choices-count">
                        {' '}
                        · {value.length} choisi{value.length > 1 ? 's' : ''}
                    </span>
                )}
            </legend>
            {options.length > 8 && (
                <input
                    type="search"
                    className="account-choices-search"
                    aria-label={`Rechercher dans : ${legend}`}
                    placeholder="Rechercher par nom"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                />
            )}
            {options.length === 0 && <p>{empty ?? 'Aucun élément disponible.'}</p>}
            {options.length > 0 && shown.length === 0 && <p role="status">Aucun résultat pour cette recherche.</p>}
            {shown.map((option) => (
                <label key={option.value}>
                    <input
                        type="checkbox"
                        checked={value.includes(option.value)}
                        onChange={(event) =>
                            onChange(event.target.checked ? [...value, option.value] : value.filter((item) => item !== option.value))
                        }
                    />
                    <span>{option.label}</span>
                </label>
            ))}
            {error && <em role="alert">{error}</em>}
        </fieldset>
    );
}

type AccessData = Access & { reason: string };

function AccessFields({
    data,
    set,
    errors,
    props,
    selected,
}: {
    data: Access;
    set: (key: keyof Access, value: string[] | number[]) => void;
    errors: Partial<Record<string, string>>;
    props: Props;
    selected?: Selected;
}) {
    const available = props.roles.filter(
        (role) =>
            (!role.paused || data.roles.includes(role.key)) &&
            (selected?.is_student ? role.key === 'promotion-representative' : role.scope !== 'promotions'),
    );
    const scopes = new Set(props.roles.filter((role) => data.roles.includes(role.key)).map((role) => role.scope));
    const administrative = props.roles.some(
        (role) => data.roles.includes(role.key) && (role.scope === 'faculties' || role.key === 'academic-secretary'),
    );
    const options = (rows: Option[]) => rows.map((row) => ({ value: row.id, label: row.name }));
    return (
        <>
            <Choices
                legend="Fonctions"
                options={available.map((role) => ({ value: role.key, label: role.label }))}
                value={data.roles}
                onChange={(value) => set('roles', value as string[])}
                error={errors.roles}
            />
            {(scopes.has('faculties') || data.roles.includes('academic-secretary') || selected?.is_admin) && (
                <Choices
                    legend={
                        scopes.has('faculties') ? 'Facultés de rattachement' : 'Limiter à certaines facultés (aucune sélection : toute l’université)'
                    }
                    options={options(props.faculties)}
                    value={data.faculties}
                    onChange={(value) => set('faculties', value as number[])}
                    error={errors.faculties}
                />
            )}
            {scopes.has('departments') && (
                <Choices
                    legend="Départements dirigés"
                    options={options(props.departments)}
                    value={data.departments}
                    onChange={(value) => set('departments', value as number[])}
                    error={errors.departments}
                />
            )}
            {scopes.has('promotions') && (
                <Choices
                    legend="Promotion représentée"
                    options={options(selected?.promotions ?? [])}
                    value={data.promotions}
                    onChange={(value) => set('promotions', value as number[])}
                    error={errors.promotions}
                    empty="L’étudiant doit être confirmé dans une promotion de l’année ouverte."
                />
            )}
            {(administrative || selected?.is_admin) && (
                <Choices
                    legend="Habilitations individuelles"
                    options={props.permissions.map((permission) => ({ value: permission.key, label: permission.label }))}
                    value={data.permissions}
                    onChange={(value) => set('permissions', value as string[])}
                    error={errors.permissions}
                />
            )}
        </>
    );
}

/** Retire les rattachements devenus sans objet lorsque la fonction correspondante est décochée. */
function consistent(data: AccessData, props: Props, isAdmin: boolean): AccessData {
    const scopes = new Set(props.roles.filter((role) => data.roles.includes(role.key)).map((role) => role.scope));
    const administrative = scopes.has('faculties') || data.roles.includes('academic-secretary') || isAdmin;
    return {
        ...data,
        faculties: administrative ? data.faculties : [],
        permissions: administrative ? data.permissions : [],
        departments: scopes.has('departments') ? data.departments : [],
        promotions: scopes.has('promotions') ? data.promotions : [],
    };
}

function CreateModal({ props, onClose }: { props: Props; onClose: () => void }) {
    const form = useForm({
        last_name: '',
        first_name: '',
        post_name: '',
        email: '',
        reason: '',
        roles: [] as string[],
        permissions: [] as string[],
        faculties: [] as number[],
        departments: [] as number[],
        promotions: [] as number[],
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, ...consistent(data, props, false) }));
        form.post(route(prefix + 'store'), { onSuccess: onClose, preserveScroll: true });
    };
    return (
        <AdminModal
            wide
            title="Ouvrir un compte institutionnel"
            description="La personne reçoit un lien personnel pour choisir son mot de passe."
            onClose={onClose}
            formId="account-create"
            submitLabel="Créer le compte"
            busy={form.processing}
            errors={form.errors}
        >
            <form id="account-create" className="account-form" onSubmit={submit}>
                <div className="account-grid">
                    <Field label="Nom *" error={form.errors.last_name}>
                        <input required maxLength={100} value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} />
                    </Field>
                    <Field label="Post-nom" error={form.errors.post_name}>
                        <input maxLength={100} value={form.data.post_name} onChange={(e) => form.setData('post_name', e.target.value)} />
                    </Field>
                    <Field label="Prénom *" error={form.errors.first_name}>
                        <input required maxLength={100} value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} />
                    </Field>
                    <Field label="Adresse e-mail *" error={form.errors.email}>
                        <input type="email" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                    </Field>
                </div>
                <AccessFields data={form.data} set={(key, value) => form.setData(key, value as never)} errors={form.errors} props={props} />
                <Field label="Motif *" error={form.errors.reason}>
                    <textarea required minLength={8} rows={2} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                </Field>
            </form>
        </AdminModal>
    );
}

function AccessPanel({ props, selected }: { props: Props; selected: Selected }) {
    const form = useForm<AccessData>({
        ...selected.access,
        roles: selected.access.roles.filter((role) => props.roles.some((item) => item.key === role)),
        permissions: selected.access.permissions.filter((key) => props.permissions.some((item) => item.key === key)),
        reason: '',
    });
    return (
        <section className="portal-panel account-panel" aria-labelledby="access-heading">
            <h2 id="access-heading">
                <KeyRound size={18} aria-hidden="true" /> Fonctions et rattachements
            </h2>
            <form
                className="account-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.transform((data) => consistent(data, props, selected.is_admin));
                    form.put(route(prefix + 'access', selected.id), { preserveScroll: true, onSuccess: () => form.setData('reason', '') });
                }}
            >
                <AccessFields
                    data={form.data}
                    set={(key, value) => form.setData(key, value as never)}
                    errors={form.errors}
                    props={props}
                    selected={selected}
                />
                <Field label="Motif *" error={form.errors.reason}>
                    <textarea required minLength={8} rows={2} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                </Field>
                <button className="admin-primary" disabled={form.processing}>
                    Enregistrer les fonctions
                </button>
            </form>
        </section>
    );
}

function IdentityPanel({ selected }: { selected: Selected }) {
    const form = useForm({
        last_name: selected.last_name,
        first_name: selected.first_name,
        post_name: selected.post_name ?? '',
        email: selected.email,
        reason: '',
    });
    return (
        <section className="portal-panel account-panel" aria-labelledby="identity-heading">
            <h2 id="identity-heading">
                <UserRound size={18} aria-hidden="true" /> Identité
            </h2>
            {selected.identity_editable ? (
                <form
                    className="account-form"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(route(prefix + 'identity', selected.id), { preserveScroll: true, onSuccess: () => form.setData('reason', '') });
                    }}
                >
                    <div className="account-grid">
                        <Field label="Nom *" error={form.errors.last_name}>
                            <input required maxLength={100} value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} />
                        </Field>
                        <Field label="Post-nom" error={form.errors.post_name}>
                            <input maxLength={100} value={form.data.post_name} onChange={(e) => form.setData('post_name', e.target.value)} />
                        </Field>
                        <Field label="Prénom *" error={form.errors.first_name}>
                            <input
                                required
                                maxLength={100}
                                value={form.data.first_name}
                                onChange={(e) => form.setData('first_name', e.target.value)}
                            />
                        </Field>
                        <Field label="Adresse e-mail *" error={form.errors.email} hint="Une nouvelle adresse doit être confirmée par son titulaire.">
                            <input type="email" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Motif *" error={form.errors.reason}>
                        <input required minLength={8} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                    </Field>
                    <button className="admin-secondary" disabled={form.processing}>
                        Enregistrer l’identité
                    </button>
                </form>
            ) : (
                <p>L’identité de ce compte se corrige depuis le dossier étudiant ou la candidature.</p>
            )}
        </section>
    );
}

function ActivationPanel({ selected }: { selected: Selected }) {
    const form = useForm({ active: !selected.active, reason: '' });
    return (
        <section className="portal-panel account-panel" aria-labelledby="state-heading">
            <h2 id="state-heading">
                <Power size={18} aria-hidden="true" /> {selected.active ? 'Désactiver le compte' : 'Réactiver le compte'}
            </h2>
            <p>
                {selected.active
                    ? 'La personne ne peut plus se connecter et ses sessions ouvertes sont fermées. Son historique est conservé.'
                    : 'La personne retrouve l’accès à ses espaces avec ses fonctions actuelles.'}
            </p>
            <form
                className="account-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.transform((data) => ({ ...data, active: !selected.active }));
                    form.put(route(prefix + 'activation', selected.id), { preserveScroll: true, onSuccess: () => form.reset('reason') });
                }}
            >
                <Field label="Motif *" error={form.errors.reason}>
                    <input required minLength={8} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                </Field>
                <button className={selected.active ? 'admin-danger' : 'admin-primary'} disabled={form.processing}>
                    {selected.active ? 'Désactiver' : 'Réactiver'}
                </button>
            </form>
        </section>
    );
}

export default function Accounts(props: Props) {
    const { filters, accounts, selected } = props;
    const page = usePage<{ flash?: { success?: string }; errors: Record<string, string> }>();
    const [creating, setCreating] = useState(false);
    const index = route(prefix + 'index');
    const list = { q: filters.q || undefined, role: filters.role, state: filters.state || undefined };
    return (
        <Dashboard>
            <Head title="Comptes et fonctions" />
            {creating && <CreateModal props={props} onClose={() => setCreating(false)} />}
            <main className="student-portal academic-administration results-workspace accounts-workspace">
                <header className="ds-page-header">
                    <div>
                        <h1>Comptes et fonctions</h1>
                        <p>Ouvrez les comptes du personnel, attribuez leurs fonctions et leurs rattachements.</p>
                    </div>
                    <div className="ds-page-header__actions">
                        <Button variant="primary" onClick={() => setCreating(true)}>
                            <UserPlus aria-hidden="true" /> Ouvrir un compte
                        </Button>
                    </div>
                </header>
                <FlashToast />
                {page.props.errors.account && (
                    <p role="alert" className="account-alert">
                        {page.props.errors.account}
                    </p>
                )}
                {selected ? (
                    <>
                        <Link className="jury-back" href={route(prefix + 'index', list)}>
                            <ArrowLeft size={16} aria-hidden="true" /> Retour à la liste
                        </Link>
                        <section className="portal-panel account-summary">
                            <div>
                                <h2>{selected.name}</h2>
                                <p>{selected.email}</p>
                                <p>
                                    {selected.roles.join(' · ') || 'Sans fonction'}
                                    {selected.faculties.length > 0 && ` — ${selected.faculties.join(', ')}`}
                                </p>
                            </div>
                            <div>
                                <AccountState account={selected} />
                                {selected.active && !selected.verified && (
                                    <button
                                        type="button"
                                        className="admin-secondary"
                                        onClick={() => router.post(route(prefix + 'invitation', selected.id), {}, { preserveScroll: true })}
                                    >
                                        <Mail size={16} aria-hidden="true" /> Renvoyer l’invitation
                                    </button>
                                )}
                            </div>
                        </section>
                        {selected.is_self ? (
                            <p className="portal-panel account-panel">
                                Vous consultez votre propre compte : un autre administrateur doit modifier vos fonctions.
                            </p>
                        ) : (
                            <div key={selected.id} className="account-columns">
                                <AccessPanel props={props} selected={selected} />
                                <div>
                                    <IdentityPanel selected={selected} />
                                    <ActivationPanel selected={selected} />
                                </div>
                            </div>
                        )}
                        <section className="portal-panel account-panel" aria-labelledby="history-heading">
                            <h2 id="history-heading">Historique du compte</h2>
                            {selected.history.length ? (
                                <ul className="account-history">
                                    {selected.history.map((item) => (
                                        <li key={item.id}>
                                            <strong>{actions[item.action] ?? 'Opération enregistrée'}</strong>
                                            <span>
                                                {dateTime(item.created_at)}
                                                {item.actor && ` · ${item.actor}`}
                                            </span>
                                            {item.reason && <p>{item.reason}</p>}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p>Aucune opération administrative enregistrée.</p>
                            )}
                        </section>
                    </>
                ) : (
                    <>
                        <form
                            className="ds-card ds-toolbar account-filter"
                            role="search"
                            aria-label="Filtrer les comptes"
                            onSubmit={(event) => {
                                event.preventDefault();
                                const values = Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value !== ''));
                                router.get(index, values as Record<string, string>);
                            }}
                        >
                            <label className="ds-field">
                                <span className="ds-label">Rechercher</span>
                                <input className="ds-input" name="q" type="search" defaultValue={filters.q} placeholder="Nom ou adresse e-mail" />
                            </label>
                            <label className="ds-field">
                                <span className="ds-label">Fonction</span>
                                <select name="role" defaultValue={filters.role}>
                                    <option value="staff">Personnel</option>
                                    <option value="admin">Administrateurs institutionnels</option>
                                    {props.roles
                                        .filter((role) => !role.paused || filters.role === role.key)
                                        .map((role) => (
                                            <option key={role.key} value={role.key}>
                                                {role.label}
                                            </option>
                                        ))}
                                    <option value="professor">Enseignants</option>
                                    <option value="student">Étudiants</option>
                                    <option value="all">Tous les comptes</option>
                                </select>
                            </label>
                            <label className="ds-field ds-field--compact">
                                <span className="ds-label">État du compte</span>
                                <select name="state" defaultValue={filters.state}>
                                    <option value="">Tous</option>
                                    <option value="active">Actifs</option>
                                    <option value="inactive">Désactivés</option>
                                </select>
                            </label>
                            <Button type="submit">
                                <ListFilter aria-hidden="true" /> Filtrer
                            </Button>
                        </form>
                        <section className="portal-panel jury-panel">
                            {accounts.data.length ? (
                                <ul className="jury-list">
                                    {accounts.data.map((account) => (
                                        <li key={account.id}>
                                            <Link className="jury-row account-row" href={route(prefix + 'index', { ...list, account: account.id })}>
                                                <span className="account-row-identity">
                                                    <strong>{account.name}</strong>
                                                    <small>{account.email}</small>
                                                </span>
                                                <span className="account-row-functions">
                                                    <AccountFunctions roles={account.roles} />
                                                    {account.faculties.length > 0 && <small>{account.faculties.join(', ')}</small>}
                                                </span>
                                                <AccountState account={account} />
                                                <ChevronRight aria-hidden="true" size={17} />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <EmptyState title="Aucun compte ne correspond à cette recherche.">
                                    Modifiez la recherche, la fonction ou l’état, ou ouvrez un nouveau compte.
                                </EmptyState>
                            )}
                            <Pagination value={accounts} />
                        </section>
                    </>
                )}
            </main>
        </Dashboard>
    );
}

/** L'état du compte est distinct des fonctions : il ne se mêle plus à la liste des rôles. */
function AccountState({ account }: { account: Pick<Account, 'active' | 'verified'> }) {
    return account.active ? (
        account.verified ? (
            <StatusBadge status="active" label="Actif" />
        ) : (
            <StatusBadge status="pending" label="Activation attendue" />
        )
    ) : (
        <StatusBadge status="disabled" label="Désactivé" tone="danger" />
    );
}

function AccountFunctions({ roles }: { roles: string[] }) {
    if (!roles.length) return <span className="account-chip account-chip--empty">Sans fonction</span>;
    return (
        <>
            {roles.map((role) => (
                <span key={role} className="account-chip">
                    {role}
                </span>
            ))}
        </>
    );
}
