import { useEffect, useMemo, useRef, useState } from 'react';
import { __ } from '../../lib/i18n';

/**
 * Earned-value S-curve: cumulative planned (PV), earned (EV) and actual (AC)
 * man-hours per week.
 *
 * Colours are categorical slots 1–3 in fixed order (validated light and dark:
 * CVD ΔE ≥ 9). Aqua sits under 3:1 on the light surface, so every series is
 * also direct-labelled at its end, planned is dashed as a second cue, and the
 * same numbers are one click away as a table.
 */
const SERIES = [
    { key: 'pv', label: 'Planned (PV)', light: '#2a78d6', dark: '#3987e5', dash: '6 4' },
    { key: 'ev', label: 'Earned (EV)', light: '#eb6834', dark: '#d95926' },
    { key: 'ac', label: 'Actual (AC)', light: '#1baf7a', dark: '#199e70' },
];
const HEIGHT = 260;
const PAD = { top: 12, right: 92, bottom: 26, left: 52 };

const fmt = (n) => (n === null || n === undefined ? '—' : Math.round(n).toLocaleString());

function niceMax(value) {
    if (value <= 0) return 10;
    const magnitude = 10 ** Math.floor(Math.log10(value));
    const step = [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((s) => value / s <= 5) ?? 10 * magnitude;
    return Math.ceil(value / step) * step;
}

export default function SCurve({ points = [] }) {
    const box = useRef(null);
    const [width, setWidth] = useState(720);
    const [hover, setHover] = useState(null);
    const [asTable, setAsTable] = useState(false);
    const dark = typeof document !== 'undefined' && document.documentElement.classList.contains('dark');

    useEffect(() => {
        if (!box.current) return undefined;
        const observer = new ResizeObserver(([entry]) => setWidth(Math.max(320, entry.contentRect.width)));
        observer.observe(box.current);
        return () => observer.disconnect();
    }, []);

    const max = useMemo(() => niceMax(Math.max(1, ...points.flatMap((p) => [p.pv, p.ev ?? 0, p.ac ?? 0]))), [points]);
    const plotW = width - PAD.left - PAD.right;
    const plotH = HEIGHT - PAD.top - PAD.bottom;
    const x = (i) => PAD.left + (points.length <= 1 ? 0 : (i / (points.length - 1)) * plotW);
    const y = (v) => PAD.top + plotH - (v / max) * plotH;
    const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => f * max);
    const labelEvery = Math.max(1, Math.ceil(points.length / Math.max(2, Math.floor(plotW / 70))));
    const current = points.reduce((last, p, i) => (p.ev !== null && p.ev !== undefined ? i : last), -1);

    const path = (key) => {
        let d = '';
        let pen = false;
        points.forEach((p, i) => {
            const v = p[key];
            if (v === null || v === undefined) { pen = false; return; }
            d += `${pen ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`;
            pen = true;
        });
        return d;
    };

    // Direct labels at each line's last point, nudged apart so they never collide.
    const endLabels = useMemo(() => {
        const labels = SERIES.map((s) => {
            const i = points.reduce((last, p, idx) => (p[s.key] !== null && p[s.key] !== undefined ? idx : last), -1);
            return i < 0 ? null : { ...s, i, v: points[i][s.key], ty: y(points[i][s.key]) };
        }).filter(Boolean).sort((a, b) => a.ty - b.ty);
        for (let k = 1; k < labels.length; k++) {
            if (labels[k].ty - labels[k - 1].ty < 14) labels[k].ty = labels[k - 1].ty + 14;
        }
        return labels;
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [points, width, max]);

    const onMove = (event) => {
        const rect = event.currentTarget.getBoundingClientRect();
        const px = event.clientX - rect.left;
        const i = Math.round(((px - PAD.left) / plotW) * (points.length - 1));
        setHover(i >= 0 && i < points.length ? i : null);
    };

    if (points.length === 0) {
        return <p className="text-[13px] text-om-muted">{__('No planned work packages yet — the curve appears once packages have dates and budgets.')}</p>;
    }

    return (
        <div ref={box}>
            <div className="flex flex-wrap items-center justify-between gap-3 mb-2">
                <div className="flex flex-wrap gap-4 text-[12.5px] text-om-muted">
                    {SERIES.map((s) => (
                        <span key={s.key} className="inline-flex items-center gap-1.5">
                            <svg width="18" height="8" aria-hidden="true"><line x1="0" y1="4" x2="18" y2="4" stroke={dark ? s.dark : s.light} strokeWidth="2" strokeDasharray={s.dash} /></svg>
                            {__(s.label)}
                        </span>
                    ))}
                </div>
                <button type="button" className="text-[12.5px] text-om-muted hover:text-om-ink underline" onClick={() => setAsTable((v) => !v)}>
                    {asTable ? __('Show chart') : __('Show as table')}
                </button>
            </div>

            {asTable ? (
                <div className="max-h-[260px] overflow-auto border border-om-line rounded-om">
                    <table className="w-full text-[12.5px]">
                        <thead className="sticky top-0 bg-om-card text-om-muted">
                            <tr><th className="text-left px-3 py-1.5">{__('Week of')}</th>{SERIES.map((s) => <th key={s.key} className="text-right px-3 py-1.5">{__(s.label)}</th>)}</tr>
                        </thead>
                        <tbody>
                            {points.map((p) => (
                                <tr key={p.week} className="border-t border-om-line/60">
                                    <td className="px-3 py-1 text-om-ink">{p.week}</td>
                                    {SERIES.map((s) => <td key={s.key} className="px-3 py-1 text-right text-om-ink tabular-nums">{fmt(p[s.key])}</td>)}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <div className="relative">
                    <svg width={width} height={HEIGHT} role="img" aria-label={__('S-curve of planned, earned and actual man-hours')}>
                        {ticks.map((t) => (
                            <g key={t}>
                                <line x1={PAD.left} x2={PAD.left + plotW} y1={y(t)} y2={y(t)} className="stroke-om-line" strokeWidth="1" />
                                <text x={PAD.left - 8} y={y(t) + 4} textAnchor="end" className="fill-om-faint text-[11px]">{fmt(t)}</text>
                            </g>
                        ))}
                        {points.map((p, i) => (i % labelEvery === 0 ? (
                            <text key={p.week} x={x(i)} y={HEIGHT - 8} textAnchor="middle" className="fill-om-faint text-[11px]">{p.week.slice(5)}</text>
                        ) : null))}
                        {current >= 0 && (
                            <line x1={x(current)} x2={x(current)} y1={PAD.top} y2={PAD.top + plotH} className="stroke-om-faint" strokeWidth="1" strokeDasharray="2 3" />
                        )}
                        {SERIES.map((s) => (
                            <path key={s.key} d={path(s.key)} fill="none" stroke={dark ? s.dark : s.light} strokeWidth="2" strokeDasharray={s.dash} strokeLinejoin="round" strokeLinecap="round" />
                        ))}
                        {endLabels.map((l) => (
                            <g key={l.key}>
                                <circle cx={x(l.i)} cy={y(l.v)} r="4" fill={dark ? l.dark : l.light} className="stroke-om-card" strokeWidth="2" />
                                <text x={x(l.i) + 8} y={l.ty + 4} className="fill-om-ink text-[11.5px]">{__(l.label.split(' ')[0])} {fmt(l.v)}</text>
                            </g>
                        ))}
                        {hover !== null && (
                            <g>
                                <line x1={x(hover)} x2={x(hover)} y1={PAD.top} y2={PAD.top + plotH} className="stroke-om-muted" strokeWidth="1" />
                                {SERIES.map((s) => (points[hover][s.key] !== null && points[hover][s.key] !== undefined ? (
                                    <circle key={s.key} cx={x(hover)} cy={y(points[hover][s.key])} r="4.5" fill={dark ? s.dark : s.light} className="stroke-om-card" strokeWidth="2" />
                                ) : null))}
                            </g>
                        )}
                        <rect x={PAD.left} y={PAD.top} width={plotW} height={plotH} fill="transparent" onMouseMove={onMove} onMouseLeave={() => setHover(null)} />
                    </svg>
                    {hover !== null && (
                        <div
                            className="absolute pointer-events-none bg-om-card border border-om-line rounded-om shadow-sm px-3 py-2 text-[12px] min-w-[150px]"
                            style={{ left: Math.min(x(hover) + 12, width - 170), top: PAD.top }}
                        >
                            <div className="text-om-muted mb-1">{__('Week of :date', { date: points[hover].week })}</div>
                            {SERIES.map((s) => (
                                <div key={s.key} className="flex items-center justify-between gap-3">
                                    <span className="inline-flex items-center gap-1.5 text-om-muted">
                                        <span className="inline-block w-2.5 h-2.5 rounded-full" style={{ background: dark ? s.dark : s.light }} />
                                        {__(s.label)}
                                    </span>
                                    <span className="text-om-ink tabular-nums">{fmt(points[hover][s.key])} h</span>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
