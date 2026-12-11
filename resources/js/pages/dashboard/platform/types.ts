export type Tone = 'success' | 'warning' | 'danger' | 'neutral';
export type Institution = { name: string; code: string; acronym: string | null; revision: number };
export type PlatformModule = {
    key: string;
    name: string;
    description: string;
    paused: boolean;
    reason: string | null;
    since: string | null;
    by: string | null;
};
export type LogLevel = 'all' | 'error' | 'warning' | 'info';
export type LogEntry = { at: string; level: Exclude<LogLevel, 'all'>; message: string };
export type ActivityRow = { id: number; action: string; actor: string; reason: string | null; at: string | null; platform: boolean };

export const levelLabels: Record<LogLevel, string> = { all: 'Tout', error: 'Erreurs', warning: 'Avertissements', info: 'Informations' };
export const levelTone: Record<LogEntry['level'], Tone> = { error: 'danger', warning: 'warning', info: 'neutral' };
