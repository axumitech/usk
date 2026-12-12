import { CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

export type ChartData = { buckets: string[]; series: Record<string, (number | null)[]> };
export type ChartSeries = { key: string; label: string };
type Row = { bucket: string } & Record<string, number | null | string>;

/** Bleu puis orange : paire validée (daltonisme, clair et sombre) ; la feuille de style donne la variante sombre. */
const COLORS = ['#257de0', '#f47230'];

const number = (value: number) => new Intl.NumberFormat('fr-FR').format(value);

/** « 2026-12-12 14:00 » ou « 2026-12-12 » (UTC) → libellé court en français. */
export function bucketLabel(bucket: string, unit: 'hour' | 'day'): string {
    const date = new Date(unit === 'hour' ? `${bucket.replace(' ', 'T')}:00Z` : `${bucket}T00:00:00Z`);
    if (Number.isNaN(date.getTime())) return bucket;
    return unit === 'hour'
        ? date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
        : date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', timeZone: 'UTC' });
}

/** État à afficher : courbe, source indisponible, jamais mesuré, ou mesuré mais tout à zéro. */
export function chartState(data: ChartData | null, keys: string[]): 'chart' | 'unavailable' | 'unmeasured' | 'empty' {
    if (data === null) return 'unavailable';
    const values = keys.flatMap((key) => data.series[key] ?? []);
    if (!values.some((v) => v !== null)) return 'unmeasured';
    return values.some((v) => (v ?? 0) !== 0) ? 'chart' : 'empty';
}

/** Une mesure entourée de trous ne trace aucun segment : elle reçoit un point pour rester visible. */
export function isolated(list: (number | null)[], index: number): boolean {
    return list[index] !== null && list[index] !== undefined && (list[index - 1] ?? null) === null && (list[index + 1] ?? null) === null;
}

/**
 * Courbes de la vue d'ensemble (Recharts), une échelle commune, deux séries au plus.
 * `null` : source indisponible ; une case null dans une série : non mesurée, la ligne s'interrompt (jamais un zéro).
 */
export function OverviewChart({
    title,
    data,
    series,
    unit,
    unavailable = 'aucune mesure n’a pu être lue.',
}: {
    title: string;
    data: ChartData | null;
    series: ChartSeries[];
    unit: 'hour' | 'day';
    unavailable?: string;
}) {
    const state = chartState(
        data,
        series.map((s) => s.key),
    );
    if (state !== 'chart' || data === null) {
        const message = {
            unavailable: `Indisponible — ${unavailable}`,
            unmeasured: 'Aucune mesure sur la période.',
            empty: 'Aucune donnée sur la période.',
            chart: '',
        }[state];
        return (
            <figure className="pf-chart">
                <figcaption>{title}</figcaption>
                <p className="pf-chart__state">{message}</p>
            </figure>
        );
    }

    const values = series.map((s) => data.series[s.key] ?? []);
    const totals = values.map((list) => list.reduce<number>((sum, v) => sum + (v ?? 0), 0));
    const rows: Row[] = data.buckets.map((bucket, index) => ({
        bucket,
        ...Object.fromEntries(series.map((s, i) => [s.key, values[i][index] ?? null])),
    }));

    return (
        <figure className="pf-chart">
            <figcaption>
                {title}
                <ul className="pf-chart__legend">
                    {series.map((s, i) => (
                        <li key={s.key}>
                            <span className={`pf-chart__key pf-chart__key--${i}`} aria-hidden="true" />
                            {s.label} <strong>{number(totals[i])}</strong>
                        </li>
                    ))}
                </ul>
            </figcaption>
            <div
                className="pf-chart__plot"
                role="img"
                aria-label={`${title} : ${series.map((s, i) => `${s.label} ${number(totals[i])}`).join(', ')}`}
            >
                <ResponsiveContainer width="100%" height={180}>
                    <LineChart data={rows} margin={{ top: 14, right: 12, bottom: 0, left: -12 }}>
                        <CartesianGrid vertical={false} className="pf-chart__grid" />
                        <XAxis
                            dataKey="bucket"
                            tickFormatter={(bucket: string) => bucketLabel(bucket, unit)}
                            tickLine={false}
                            minTickGap={24}
                            className="pf-chart__axis"
                        />
                        <YAxis allowDecimals={false} tickLine={false} axisLine={false} width={48} tickFormatter={number} className="pf-chart__axis" />
                        <Tooltip
                            isAnimationActive={false}
                            content={({ active, label }) =>
                                active && typeof label === 'string' ? (
                                    <div className="pf-chart__tip">
                                        <strong>{bucketLabel(label, unit)}</strong>
                                        {series.map((s, i) => {
                                            const v = values[i][data.buckets.indexOf(label)];
                                            return (
                                                <span key={s.key}>
                                                    {s.label} : {v === null || v === undefined ? 'non mesuré' : number(v)}
                                                </span>
                                            );
                                        })}
                                    </div>
                                ) : null
                            }
                        />
                        {series.map((s, i) => (
                            <Line
                                key={s.key}
                                dataKey={s.key}
                                name={s.label}
                                type="linear"
                                stroke={COLORS[i]}
                                strokeWidth={2}
                                strokeDasharray={i === 1 ? '5 3' : undefined}
                                className={`pf-chart__line pf-chart__line--${i}`}
                                connectNulls={false}
                                isAnimationActive={false}
                                activeDot={{ r: 4 }}
                                dot={(props: { cx?: number; cy?: number; index?: number }) =>
                                    props.index !== undefined && isolated(values[i], props.index) ? (
                                        <circle
                                            key={`${s.key}-${props.index}`}
                                            cx={props.cx}
                                            cy={props.cy}
                                            r={4}
                                            className={`pf-chart__dot pf-chart__dot--${i}`}
                                        />
                                    ) : (
                                        <g key={`${s.key}-${props.index}`} />
                                    )
                                }
                            />
                        ))}
                    </LineChart>
                </ResponsiveContainer>
            </div>
            <details className="pf-chart__data">
                <summary>Voir les données</summary>
                <div className="ds-table-wrap">
                    <table className="ds-table">
                        <thead>
                            <tr>
                                <th scope="col">{unit === 'hour' ? 'Heure' : 'Jour'}</th>
                                {series.map((s) => (
                                    <th key={s.key} scope="col">
                                        {s.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {data.buckets.map((bucket, row) => (
                                <tr key={bucket}>
                                    <td>{bucketLabel(bucket, unit)}</td>
                                    {values.map((list, i) => (
                                        <td key={series[i].key}>{list[row] === null ? 'non mesuré' : number(list[row] ?? 0)}</td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}
