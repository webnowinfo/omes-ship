import { useEffect, useMemo, useRef, useState } from 'react';
import { __ } from '../../lib/i18n';

/**
 * Steel tonnes cut and erected per week, as paired bars.
 *
 * Colours are categorical slots 1 and 2 in fixed order — the same validated
 * pair the S-curve uses (light and dark steps). Two series, so a legend sits
 * above; bars are thin with 4 px rounded tops on the baseline and a 2 px gap
 * between the pair; every week has a hover tooltip, and the numbers are one
 * click away as a table.
 */
const SERIES = [
    { key: 'cut_t', label: 'Cut', light: '#2a78d6', dark: '#3987e5' },
    { key: 'erected_t', label: 'Erected', light: '#eb6834', dark: '#d95926' },
];
const HEIGHT = 220;
const PAD = { top: 12, right: 12, bottom: 26, left: 44 };

const fmt = (n) => (n === null || n === undefined ? '—' : Number(n).toLocaleString(undefined, { maximumFractionDigits: 1 }));

function niceMax(value) {
    if (value <= 0) return 10;
    const magnitude = 10 ** Math.floor(Math.log10(value));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((s) => value / s <= 5) ?? 10 * magnitude;
    return Math.ceil(value / step) * step;
}

/** A bar with a 4 px rounded top and a square foot on the baseline. */
function barPath(x, y, w, h) {
    if (h <= 0) return '';
    const r = Math.min(4, w / 2, h);
    return `M${x},${y + h}V${y + r}Q${x},${y} ${x + r},${y}H${x + w - r}Q${x + w},${y} ${x + w},${y + r}V${y + h}Z`;
}

/**
 * `series` and `unit` default to steel cut/erected in tonnes; the outfitting
 * tab passes one series at a time (spools installed, cable metres pulled) —
 * a single series needs no legend, its card title names it.
 */
export default function WeeklyTonnes({ weeks = [], series = SERIES, unit = 't', emptyText = 'No steel cut or erected in these weeks.', ariaLabel = 'Steel tonnes cut and erected per week' }) {
    const box = useRef(null);
    const [width, setWidth] = useState(720);
    const [hover, setHover] = useState(null);
    const [asTable, setAsTable] = useState(false);
    const dark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');

    useEffect(() => {
        if (!box.current) return undefined;
        const observer = new ResizeObserver(([entry]) => setWidth(Math.max(300, entry.contentRect.width)));
        observer.observe(box.current);
        return () => observer.disconnect();
    }, []);

    const max = useMemo(() => niceMax(Math.max(1, ...weeks.flatMap((w) => series.map((s) => w[s.key] ?? 0)))), [weeks]);
    const plotW = width - PAD.left - PAD.right;
    const plotH = HEIGHT - PAD.top - PAD.bottom;
    const slot = weeks.length ? plotW / weeks.length : plotW;
    const barW = series.length === 1 ? Math.max(3, Math.min(18, slot - 10)) : Math.max(3, Math.min(14, (slot - 10) / 2));
    const y = (v) => PAD.top + plotH - (v / max) * plotH;
    const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => f * max);
    const labelEvery = Math.max(1, Math.ceil(weeks.length / Math.max(2, Math.floor(plotW / 56))));
    const empty = weeks.every((w) => series.every((s) => !w[s.key]));

    return (
        <div ref={box}>
            <div className="flex flex-wrap items-center justify-between gap-3 mb-2">
                <div className="flex flex-wrap gap-4 text-[12.5px] text-om-muted">
                    {series.length > 1 && series.map((s) => (
                        <span key={s.key} className="inline-flex items-center gap-1.5">
                            <span className="inline-block w-2.5 h-2.5 rounded-sm" style={{ background: dark ? s.dark : s.light }} />
                            {__(s.label)} ({unit})
                        </span>
                    ))}
                </div>
                <button type="button" className="text-[12.5px] text-om-muted hover:text-om-ink underline" onClick={() => setAsTable((v) => !v)}>
                    {asTable ? __('Show chart') : __('Show as table')}
                </button>
            </div>

            {empty && !asTable && <p className="text-[12.5px] text-om-faint mb-1">{__(emptyText)}</p>}

            {asTable ? (
                <div className="max-h-[220px] overflow-auto border border-om-line rounded-om">
                    <table className="w-full text-[12.5px]">
                        <thead className="sticky top-0 bg-om-card text-om-muted">
                            <tr><th className="text-left px-3 py-1.5">{__('Week of')}</th>{series.map((s) => <th key={s.key} className="text-right px-3 py-1.5">{__(s.label)} ({unit})</th>)}</tr>
                        </thead>
                        <tbody>
                            {weeks.map((w) => (
                                <tr key={w.week} className="border-t border-om-line/60">
                                    <td className="px-3 py-1 text-om-ink">{w.week}</td>
                                    {series.map((s) => <td key={s.key} className="px-3 py-1 text-right text-om-ink tabular-nums">{fmt(w[s.key])}</td>)}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <div className="relative">
                    <svg width={width} height={HEIGHT} role="img" aria-label={__(ariaLabel)}>
                        {ticks.map((t) => (
                            <g key={t}>
                                <line x1={PAD.left} x2={PAD.left + plotW} y1={y(t)} y2={y(t)} className="stroke-om-line" strokeWidth="1" />
                                <text x={PAD.left - 8} y={y(t) + 4} textAnchor="end" className="fill-om-faint text-[11px]">{fmt(t)}</text>
                            </g>
                        ))}
                        {weeks.map((w, i) => {
                            const cx = PAD.left + slot * i + slot / 2;
                            return (
                                <g key={w.week}>
                                    {hover === i && <rect x={PAD.left + slot * i} y={PAD.top} width={slot} height={plotH} className="fill-om-chip" />}
                                    {series.map((s, k) => {
                                        const x = series.length === 1 ? cx - barW / 2 : (k === 0 ? cx - barW - 1 : cx + 1);
                                        return <path key={s.key} d={barPath(x, y(w[s.key]), barW, PAD.top + plotH - y(w[s.key]))} fill={dark ? s.dark : s.light} />;
                                    })}
                                    {i % labelEvery === 0 && <text x={cx} y={HEIGHT - 8} textAnchor="middle" className="fill-om-faint text-[11px]">{w.week.slice(5)}</text>}
                                    <rect x={PAD.left + slot * i} y={PAD.top} width={slot} height={plotH} fill="transparent" onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)} />
                                </g>
                            );
                        })}
                    </svg>
                    {hover !== null && (
                        <div
                            className="absolute pointer-events-none bg-om-card border border-om-line rounded-om shadow-sm px-3 py-2 text-[12px] min-w-[140px]"
                            style={{ left: Math.min(PAD.left + slot * hover + slot, width - 150), top: PAD.top }}
                        >
                            <div className="text-om-muted mb-1">{__('Week of :date', { date: weeks[hover].week })}</div>
                            {series.map((s) => (
                                <div key={s.key} className="flex items-center justify-between gap-3">
                                    <span className="inline-flex items-center gap-1.5 text-om-muted">
                                        <span className="inline-block w-2.5 h-2.5 rounded-sm" style={{ background: dark ? s.dark : s.light }} />
                                        {__(s.label)}
                                    </span>
                                    <span className="text-om-ink tabular-nums">{fmt(weeks[hover][s.key])} {unit}</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
