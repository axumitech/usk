export type Tone = 'success' | 'warning' | 'danger' | 'neutral';
export type Institution = { name: string; code: string; acronym: string | null; revision: number };
export type InstitutionStatusKey = 'active' | 'setup' | 'maintenance' | 'suspended';
export type InstitutionProfile = Institution & {
    status: InstitutionStatusKey;
    suspension_reason: string | null;
    suspended_at: string | null;
    description: string | null;
    country: string | null;
    city: string | null;
    website: string | null;
    timezone: string;
    locale: string;
    currency: string;
    date_format: string;
    academic_system: string;
    address: string | null;
    contact_email: string | null;
    contact_phone: string | null;
};
export type InstitutionStatistics = {
    at: string;
    year: string | null;
    structure: { label: string; value: number }[];
    people: { label: string; value: number }[];
    modules: { open: number; maintenance: number; disabled: number };
};
export type ModuleState = 'enabled' | 'maintenance' | 'disabled';
export type PlatformModule = {
    key: string;
    name: string;
    description: string;
    essential: boolean;
    depends: string[];
    state: ModuleState;
    revision: number;
    paused: boolean;
    reason: string | null;
    since: string | null;
    by: string | null;
};
export type ModuleImpact = {
    routes: number;
    pages: number;
    actions: number;
    sample: string[];
    tasks: string[];
    notifications: string[];
    dependents: string[];
};
export type ModuleChange = { module: string; from: string; to: string; reason: string; by: string | null; at: string };
export type LogLevel = 'all' | 'error' | 'warning' | 'info';
export type LogEntry = { at: string; level: Exclude<LogLevel, 'all'>; message: string };
export type ActivityRow = { id: number; action: string; actor: string; reason: string | null; at: string | null; platform: boolean };

export const levelLabels: Record<LogLevel, string> = { all: 'Tout', error: 'Erreurs', warning: 'Avertissements', info: 'Informations' };
export const levelTone: Record<LogEntry['level'], Tone> = { error: 'danger', warning: 'warning', info: 'neutral' };

const actionLabels: Record<string, string> = {
    academic_structure_university_saved: 'Établissement modifié',
    institutional_admin_granted: 'Administrateur désigné',
    institutional_admin_revoked: 'Administrateur retiré',
    platform_permission_cache_refreshed: 'Droits d’accès rechargés',
    platform_module_paused: 'Module mis en maintenance',
    platform_module_resumed: 'Module rouvert',
    platform_module_disabled: 'Module désactivé',
    platform_institution_status_changed: 'Statut de l’établissement modifié',
    platform_security_exported: 'Journaux exportés (IP masquées)',
    platform_security_exported_full: 'Journaux exportés avec adresses IP',
    platform_incident_updated: 'Incident de sécurité traité',
    security_events_pruned: 'Événements de sécurité purgés',
    platform_account_suspended: 'Compte suspendu',
    platform_account_reactivated: 'Compte réactivé',
    platform_sessions_revoked: 'Sessions fermées',
    platform_branding_draft_saved: 'Brouillon d’identité visuelle enregistré',
    platform_branding_published: 'Identité visuelle publiée',
    platform_branding_rolled_back: 'Identité visuelle : retour à la version précédente',
    platform_settings_updated: 'Paramètres globaux modifiés',
    platform_support_access_requested: 'Accès d’assistance demandé',
    platform_support_access_ended: 'Accès d’assistance terminé ou annulé par le demandeur',
    support_access_approved: 'Accès d’assistance approuvé par l’université',
    support_access_refused: 'Accès d’assistance refusé par l’université',
    support_access_revoked: 'Accès d’assistance révoqué',
    platform_account_recovered: 'Super administrateur récupéré depuis le serveur',
    platform_demo_account_retired: 'Super administrateur de démonstration désactivé',
    platform_admin_designated: 'Super administrateur désigné depuis le serveur',
    institutional_account_activated: 'Compte activé par l’administration',
    institutional_account_deactivated: 'Compte désactivé par l’administration',
    institutional_account_access: 'Droits modifiés par l’administration',
    two_factor_reset: 'Double authentification réinitialisée',
    two_factor_disabled: 'Double authentification désactivée',
};

/** Libellé lisible d'une action du journal d'audit. */
export const readableAction = (action: string) => actionLabels[action] ?? action.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

export type SecurityTab = 'logins' | 'events' | 'audit';
export type SecurityFilters = {
    tab: SecurityTab;
    q: string;
    event: string;
    severity: string;
    action: string;
    platform: boolean;
    from: string | null;
    to: string | null;
};
export type SecurityEventRow = {
    id: number;
    event: string;
    label: string;
    severity: 'info' | 'warning' | 'critical';
    account: string | null;
    ip: string | null;
    device: string | null;
    path: string | null;
    at: string;
};
export type AuditRow = { id: number; action: string; entity: string; actor: string; reason: string | null; at: string };
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type Incident = {
    id: number;
    title: string;
    severity: 'warning' | 'critical';
    status: 'open' | 'acknowledged' | 'resolved';
    source: string;
    occurrences: number;
    notes: string | null;
    opened_at: string;
    last_seen_at: string;
    handled_by: string | null;
};

export type BreakGlass = { active: number; with_mfa: number; minimum: number };
export type AccountRow = {
    id: number;
    name: string;
    email: string;
    roles: string[];
    active: boolean;
    suspended_at: string | null;
    last_login_at: string | null;
    mfa: boolean;
    sessions: number | null;
};
export type AccountSession = { reference: string; ip: string | null; device: string | null; last_activity: string; active: boolean };
export type AccountDetail = Omit<AccountRow, 'sessions'> & {
    last_login_ip: string | null;
    created_at: string | null;
    email_verified: boolean;
    sessions: AccountSession[];
    sessionsReadable: boolean;
    events: { id: number; label: string; severity: 'info' | 'warning' | 'critical'; ip: string | null; device: string | null; at: string }[];
    history: { id: number; action: string; reason: string | null; actor: string; at: string }[];
};

export const roleLabels: Record<string, string> = {
    'super-admin': 'Super administrateur',
    admin: 'Administrateur',
    rector: 'Recteur',
    'academic-secretary': 'Secrétaire académique',
    dean: 'Doyen',
    'vice-dean': 'Vice-doyen',
    registrar: 'Appariteur',
    'admissions-officer': 'Chargé des admissions',
    'finance-officer': 'Chargé des finances',
    'department-head': 'Chef de département',
    professor: 'Enseignant',
    student: 'Étudiant',
    'promotion-representative': 'Délégué de promotion',
    candidate: 'Candidat',
    user: 'Utilisateur',
};
export const roleLabel = (role: string) => roleLabels[role] ?? role;
