import { Button } from '@/components/design/Button';
import Field from '@/components/design/Field';
import { PlatformPage, PlatformSection, platformDate } from '@/components/platform/PlatformPage';
import { Link, router, useForm } from '@inertiajs/react';
import { Download, ShieldAlert, ShieldCheck } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { readableAction, type AuditRow, type Incident, type Paginated, type SecurityEventRow, type SecurityFilters, type SecurityTab } from './types';

type Props = {
    filters: SecurityFilters;
    rows: Paginated<SecurityEventRow | AuditRow>;
    summary: { failed_logins: number; locked: number; alerts: number; open_incidents: number };
    choices: { events: Record<string, string>; actions: string[] };
    incidents: Incident[];
    retentionMonths: number;
};

const base = '/app/dashboard/platform/security';
const tabs: Record<SecurityTab, string> = { logins: 'Connexions', events: 'Tous les événements', audit: 'Journal d’audit' };
const severityLabels = { info: 'Information', warning: 'Avertissement', critical: 'Critique' } as const;
const severityTone = { info: 'info', warning: 'warning', critical: 'danger' } as const;
const incidentLabels = { open: 'Ouvert', acknowledged: 'Pris en charge', resolved: 'Résolu' } as const;
const incidentTone = { open: 'danger', acknowledged: 'warning', resolved: 'success' } as const;

/** Paramètres de requête des filtres, sans les valeurs vides. */
const query = (filters: SecurityFilters, changes: Partial<SecurityFilters> = {}) =>
    Object.fromEntries(Object.entries({ ...filters, ...changes }).filter(([, value]) => value !== '' && value !== null && value !== false)) as Record<
        string,
        string
    >;

function IncidentItem({ incident }: { incident: Incident }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ status: 'acknowledged' as 'acknowledged' | 'resolved', note: '' });
    const submit = (status: 'acknowledged' | 'resolved') => (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, status }));
        form.post(`${base}/incidents/${incident.id}`, { preserveScroll: true, onSuccess: () => setOpen(false) });
    };

    return (
        <li className={`pf-incident is-${incident.status}`}>
            <div className="pf-incident__main">
                <span className={`ds-badge ds-badge--${incidentTone[incident.status]}`}>{incidentLabels[incident.status]}</span>
                <strong>{incident.title}</strong>
                <span className="ds-muted">
                    {incident.occurrences > 1 ? `${incident.occurrences} occurrences · ` : ''}
                    ouvert le {platformDate(incident.opened_at)}
                    {incident.occurrences > 1 ? `, vu en dernier le ${platformDate(incident.last_seen_at)}` : ''}
                    {incident.handled_by ? ` · ${incident.handled_by}` : ''}
                </span>
                {incident.status !== 'resolved' && (
                    <Button size="sm" variant="secondary" onClick={() => setOpen(!open)} aria-expanded={open}>
                        {open ? 'Fermer' : 'Traiter'}
                    </Button>
                )}
            </div>
            {incident.notes && <pre className="pf-incident__notes">{incident.notes}</pre>}
            {open && (
                <form className="pf-inline-form" onSubmit={submit('resolved')}>
                    <Field
                        label="Note (constat, mesure prise)"
                        error={form.errors.note ?? (form.errors as Record<string, string | undefined>).incident}
                        required
                    >
                        <input
                            className="ds-input"
                            required
                            minLength={8}
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                        />
                    </Field>
                    <div className="pf-module__actions">
                        {incident.status === 'open' && (
                            <Button type="button" variant="secondary" loading={form.processing} onClick={(event) => submit('acknowledged')(event)}>
                                Prendre en charge
                            </Button>
                        )}
                        <Button type="submit" variant="primary" loading={form.processing}>
                            Marquer résolu
                        </Button>
                    </div>
                </form>
            )}
        </li>
    );
}

function ExportForm({ filters }: { filters: SecurityFilters }) {
    const [full, setFull] = useState(false);
    const token = typeof document !== 'undefined' ? (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '') : '';
    const withIp = filters.tab !== 'audit';

    return (
        <form className="pf-export" method="post" action={`${base}/export`}>
            <input type="hidden" name="_token" value={token} />
            {Object.entries(query(filters)).map(([key, value]) => (
                <input key={key} type="hidden" name={key} value={value === 'true' ? '1' : String(value)} />
            ))}
            {withIp && (
                <label className="pf-check">
                    <input type="checkbox" name="full" value="1" checked={full} onChange={(e) => setFull(e.target.checked)} />
                    <span>
                        Adresses IP complètes
                        <small className="ds-muted"> Par défaut, elles sont masquées (192.168.x.x). L’export complet est signalé en alerte.</small>
                    </span>
                </label>
            )}
            {full && (
                <Field label="Motif de l’export complet">
                    <input className="ds-input" name="reason" required minLength={8} maxLength={500} />
                </Field>
            )}
            <Button type="submit" variant="secondary">
                <Download size={16} aria-hidden="true" /> Exporter en CSV
            </Button>
        </form>
    );
}

export default function Security({ filters, rows, summary, choices, incidents, retentionMonths }: Props) {
    const [draft, setDraft] = useState(filters);
    const audit = filters.tab === 'audit';
    const apply = (event: FormEvent) => {
        event.preventDefault();
        router.get(base, query(draft, { tab: filters.tab }), { preserveScroll: true });
    };
    const set = (key: keyof SecurityFilters) => (event: { target: { value: string } }) => setDraft({ ...draft, [key]: event.target.value });
    const active = incidents.filter((incident) => incident.status !== 'resolved').length;

    return (
        <PlatformPage
            title="Centre de sécurité"
            description={`Connexions, événements de sécurité, journal d’audit scellé et incidents. Les journaux sont en lecture seule : aucune ligne ne peut y être modifiée. Les événements sont conservés ${retentionMonths} mois ; le journal d’audit, sans limite.`}
        >
            <dl className="pf-stats" aria-label="Dernières 24 heures">
                <div>
                    <dt>Connexions échouées (24 h)</dt>
                    <dd>{summary.failed_logins}</dd>
                </div>
                <div>
                    <dt>Verrouillages (24 h)</dt>
                    <dd>{summary.locked}</dd>
                </div>
                <div>
                    <dt>Avertissements et alertes (24 h)</dt>
                    <dd>{summary.alerts}</dd>
                </div>
                <div>
                    <dt>Incidents en cours</dt>
                    <dd>{summary.open_incidents}</dd>
                </div>
            </dl>

            <PlatformSection
                icon={<ShieldAlert size={20} />}
                title="Incidents"
                description={
                    active
                        ? `${active} incident(s) à traiter. Une alerte qui se répète incrémente l’incident au lieu d’en ouvrir un nouveau.`
                        : 'Aucun incident en cours. Les alertes de sécurité ouvrent un incident ici.'
                }
            >
                {incidents.length ? (
                    <ul className="pf-incidents">
                        {incidents.map((incident) => (
                            <IncidentItem key={incident.id} incident={incident} />
                        ))}
                    </ul>
                ) : (
                    <p className="pf-empty">Aucun incident enregistré.</p>
                )}
            </PlatformSection>

            <PlatformSection
                icon={<ShieldCheck size={20} />}
                title="Journaux"
                description={`${rows.total.toLocaleString('fr-FR')} ligne(s) correspondent aux filtres.`}
            >
                <nav className="ds-tabs pf-tabs" aria-label="Choisir le journal">
                    {(Object.keys(tabs) as SecurityTab[]).map((key) => (
                        <Link key={key} href={base} data={{ tab: key }} preserveScroll aria-current={filters.tab === key ? 'page' : undefined}>
                            {tabs[key]}
                        </Link>
                    ))}
                </nav>
                <form className="pf-filters" onSubmit={apply}>
                    <Field label={audit ? 'Compte, motif ou action' : 'Compte, adresse IP ou page'}>
                        <input className="ds-input" type="search" value={draft.q} onChange={set('q')} />
                    </Field>
                    {audit ? (
                        <Field label="Action">
                            <select className="ds-input" value={draft.action} onChange={set('action')}>
                                <option value="">Toutes</option>
                                {choices.actions.map((action) => (
                                    <option key={action} value={action}>
                                        {readableAction(action)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    ) : (
                        <>
                            <Field label="Événement">
                                <select className="ds-input" value={draft.event} onChange={set('event')}>
                                    <option value="">Tous</option>
                                    {Object.entries(choices.events).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Gravité">
                                <select className="ds-input" value={draft.severity} onChange={set('severity')}>
                                    <option value="">Toutes</option>
                                    {Object.entries(severityLabels).map(([key, label]) => (
                                        <option key={key} value={key}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </>
                    )}
                    <Field label="Du">
                        <input className="ds-input" type="date" value={draft.from ?? ''} onChange={set('from')} />
                    </Field>
                    <Field label="Au">
                        <input className="ds-input" type="date" value={draft.to ?? ''} onChange={set('to')} />
                    </Field>
                    {audit && (
                        <label className="pf-check">
                            <input type="checkbox" checked={draft.platform} onChange={(e) => setDraft({ ...draft, platform: e.target.checked })} />
                            <span>Actions de la console seulement</span>
                        </label>
                    )}
                    <div className="pf-module__actions">
                        <Button type="submit" variant="primary">
                            Filtrer
                        </Button>
                        <Link className="ds-link" href={base} data={{ tab: filters.tab }}>
                            Effacer
                        </Link>
                    </div>
                </form>

                {rows.data.length === 0 ? (
                    <p className="pf-empty">Aucune ligne ne correspond à ces filtres.</p>
                ) : (
                    <div className="ds-table-wrap">
                        <table className="ds-table pf-journal">
                            <thead>
                                {audit ? (
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Action</th>
                                        <th scope="col">Par</th>
                                        <th scope="col">Objet</th>
                                        <th scope="col">Motif</th>
                                    </tr>
                                ) : (
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Événement</th>
                                        <th scope="col">Compte</th>
                                        <th scope="col">Adresse IP</th>
                                        <th scope="col">Page et navigateur</th>
                                    </tr>
                                )}
                            </thead>
                            <tbody>
                                {audit
                                    ? (rows.data as AuditRow[]).map((row) => (
                                          <tr key={row.id}>
                                              <td>{platformDate(row.at)}</td>
                                              <td>{readableAction(row.action)}</td>
                                              <td>{row.actor}</td>
                                              <td>
                                                  <code>{row.entity}</code>
                                              </td>
                                              <td>{row.reason ?? '—'}</td>
                                          </tr>
                                      ))
                                    : (rows.data as SecurityEventRow[]).map((row) => (
                                          <tr key={row.id}>
                                              <td>{platformDate(row.at)}</td>
                                              <td>
                                                  <span className={`ds-badge ds-badge--${severityTone[row.severity]}`}>
                                                      {severityLabels[row.severity]}
                                                  </span>{' '}
                                                  {row.label}
                                              </td>
                                              <td>{row.account ?? '—'}</td>
                                              <td>
                                                  <code>{row.ip ?? '—'}</code>
                                              </td>
                                              <td>
                                                  {row.path && <code>{row.path}</code>}
                                                  {row.device && <small className="ds-muted pf-journal__device">{row.device}</small>}
                                              </td>
                                          </tr>
                                      ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {rows.last_page > 1 && (
                    <nav className="pf-pager" aria-label="Pagination">
                        {rows.prev_page_url ? (
                            <Link href={rows.prev_page_url} preserveScroll>
                                Précédent
                            </Link>
                        ) : (
                            <span aria-disabled="true">Précédent</span>
                        )}
                        <span>
                            Page {rows.current_page} sur {rows.last_page}
                        </span>
                        {rows.next_page_url ? (
                            <Link href={rows.next_page_url} preserveScroll>
                                Suivant
                            </Link>
                        ) : (
                            <span aria-disabled="true">Suivant</span>
                        )}
                    </nav>
                )}
                {rows.total > 0 && <ExportForm filters={filters} />}
            </PlatformSection>
        </PlatformPage>
    );
}
