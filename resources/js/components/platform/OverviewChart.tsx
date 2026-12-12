import { useState } from 'react';

export type ChartData = { buckets: string[]; series: Record<string, (number | null)[]> };
export type ChartSeries = { key: string; label: string };

const WIDTH = 640;
const HEIGHT = 160;
const PAD = { top: 12, right: 8, bottom: 22, left: 8 };

const number = (value: number) => new Intl.NumberFormat('fr-FR').format(value);

/** « 2026-12-12 14:00 » ou « 2026-12-12 » (UTC) → libellé court en français. */
export function bucketLabel(bucket: string, unit: 'hour' | 'day'): string {
    const date = new Date(unit === 'hour' ? `${bucket.replace(' ', 'T')}:00Z` : `${bucket}T00:00:00Z`);
    if (Number.isNaN(date.getTime())) return bucket;
    return unit === 'hour'
        ? date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
        : date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', timeZone: 'UTC' });
}

/**
 * Courbes de la vue d'ensemble, une échelle commune, deux séries au plus.
 * `null` : source indisponible (« Indisponible ») ; une case null dans une série : non mesurée, la ligne s'interrompt.
 * Tout à zéro : « Aucune donnée sur la période » (mesure réelle, pas une panne).
 */
export function OverviewChart({
    title,
    data,
    series,
    unit,
    unavailable = 'Source indisponible : aucune mesure n’a pu être lue.',
}: {
    title: string;
    data: ChartData | null;
    series: ChartSeries[];
    unit: 'hour' | 'day';
    unavailable?: string;
}) {
    const [hover, setHover] = useState<number | null>(null);

    if (data === null) {
        return (
            <figure className="pf-chart">
                <figcaption>{title}</figcaption>
                <p className="pf-chart__state">Indisponible — {unavailable}</p>
            </figure>
        );
    }

    const values = series.map((s) => data.series[s.key] ?? []);
    const totals = values.map((list) => list.reduce<number>((sum, v) => sum + (v ?? 0), 0));
    const measured = values.some((list) => list.some((v) => v !== null));
    if (!measured || totals.every((total) => total === 0)) {
        return (
            <figure className="pf-chart">
                <figcaption>{title}</figcaption>
                <p className="pf-chart__state">{measured ? 'Aucune donnée sur la période.' : 'Aucune mesure sur la période.'}</p>
            </figure>
        );
    }

    const count = data.buckets.length;
    const top = Math.max(1, ...values.flat().map((v) => v ?? 0));
    const innerW = WIDTH - PAD.left - PAD.right;
    const innerH = HEIGHT - PAD.top - PAD.bottom;
    const x = (i: number) => PAD.left + (count <= 1 ? innerW / 2 : (i / (count - 1)) * innerW);
    const y = (v: number) => PAD.top + innerH - (v / top) * innerH;
    const path = (list: (number | null)[]) => {
        let d = '';
        let open = false;
        list.forEach((v, i) => {
            if (v === null) {
                open = false;
                return;
            }
            d += `${open ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)} `;
            open = true;
        });
        return d.trim();
    };
    const ticks = count <= 1 ? [0] : [0, Math.floor((count - 1) / 2), count - 1];
    const pick = (clientX: number, rect: DOMRect) => {
        const ratio = (clientX - rect.left) / rect.width;
        const svgX = ratio * WIDTH;
        const index = count <= 1 ? 0 : Math.round(((svgX - PAD.left) / innerW) * (count - 1));
        setHover(Math.min(count - 1, Math.max(0, index)));
    };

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
            <div className="pf-chart__plot">
                <svg
                    viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
                    preserveAspectRatio="none"
                    role="img"
                    aria-label={`${title} : ${series.map((s, i) => `${s.label} ${number(totals[i])}`).join(', ')} ; maximum ${number(top)} par intervalle`}
                    onMouseMove={(event) => pick(event.clientX, event.currentTarget.getBoundingClientRect())}
                    onMouseLeave={() => setHover(null)}
                >
                    <line x1={PAD.left} x2={WIDTH - PAD.right} y1={PAD.top} y2={PAD.top} className="pf-chart__grid" />
                    <line x1={PAD.left} x2={WIDTH - PAD.right} y1={PAD.top + innerH} y2={PAD.top + innerH} className="pf-chart__axis" />
                    {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={PAD.top} y2={PAD.top + innerH} className="pf-chart__cross" />}
                    {values.map((list, i) => (
                        <path
                            key={series[i].key}
                            d={path(list)}
                            className={`pf-chart__line pf-chart__line--${i}`}
                            vectorEffect="non-scaling-stroke"
                        />
                    ))}
                </svg>
                {/* Une mesure isolée entre deux trous ne trace pas de segment : un point la rend visible. */}
                {values.map((list, i) =>
                    list.map((v, index) =>
                        v !== null && (list[index - 1] ?? null) === null && (list[index + 1] ?? null) === null ? (
                            <span
                                key={`${series[i].key}-${index}`}
                                className={`pf-chart__dot pf-chart__dot--${i}`}
                                style={{ left: `${(x(index) / WIDTH) * 100}%`, top: `${y(v)}px` }}
                                aria-hidden="true"
                            />
                        ) : null,
                    ),
                )}
                <span className="pf-chart__max">{number(top)}</span>
                <div className="pf-chart__ticks" aria-hidden="true">
                    {ticks.map((i) => (
                        <span key={i}>{bucketLabel(data.buckets[i], unit)}</span>
                    ))}
                </div>
                {hover !== null && (
                    <div className="pf-chart__tip" style={{ left: `${(x(hover) / WIDTH) * 100}%` }}>
                        <strong>{bucketLabel(data.buckets[hover], unit)}</strong>
                        {series.map((s, i) => (
                            <span key={s.key}>
                                {s.label} : {values[i][hover] === null ? 'non mesuré' : number(values[i][hover] ?? 0)}
                            </span>
                        ))}
                    </div>
                )}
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
