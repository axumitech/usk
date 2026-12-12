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
