import { useMemo, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const DAY_MS = 86400000;
const ROW = 34;          // px per package row
const HEAD = 44;         // px for the month/week header
const MILESTONE_ROW = 28;
const LABEL_WIDTH = 260;
const ZOOM = { day: 26, week: 7, month: 2.2 }; // px per day

const toDay = (iso) => Math.floor(Date.parse(`${iso}T00:00:00Z`) / DAY_MS);
const isoOf = (day) => new Date(day * DAY_MS).toISOString().slice(0, 10);

/**
 * Project Gantt: one bar per work package over its planned dates, critical
 * packages in red, a planned start that contradicts the dependencies outlined
 * in amber, links drawn as arrows, milestones as diamonds, and today's line.
 */
export default function ProjectGantt() {
    const { project, packages = [], links = [], milestones = [], finish, cyclic } = usePage().props;
    const [zoom, setZoom] = useState('week');
    const pxPerDay = ZOOM[zoom];

    const dated = packages.filter((p) => p.planned_start_at && p.planned_end_at);
    const undated = packages.length - dated.length;

    const range = useMemo(() => {
        const days = [
            ...dated.flatMap((p) => [toDay(p.planned_start_at), toDay(p.planned_end_at)]),
            ...milestones.map((m) => toDay(m.date)),
            ...(finish ? [toDay(finish)] : []),
            Math.floor(Date.now() / DAY_MS),
        ];
        return { start: Math.min(...days) - 7, end: Math.max(...days) + 14 };
    }, [dated, milestones, finish]);

    const x = (day) => (day - range.start) * pxPerDay;
    const width = (range.end - range.start) * pxPerDay;
    const rowIndex = Object.fromEntries(dated.map((p, i) => [p.id, i]));
    const top = (i) => HEAD + MILESTONE_ROW + i * ROW;
    const height = HEAD + MILESTONE_ROW + dated.length * ROW + 8;

    // Header ticks: months always; week starts (Mondays) when there is room.
    const ticks = useMemo(() => {
        const out = [];
        for (let d = range.start; d <= range.end; d++) {
            const date = new Date(d * DAY_MS);
            if (date.getUTCDate() === 1) out.push({ day: d, kind: 'month', label: date.toLocaleDateString(undefined, { month: 'short', year: 'numeric', timeZone: 'UTC' }) });
            else if (zoom !== 'month' && date.getUTCDay() === 1) out.push({ day: d, kind: 'week', label: zoom === 'day' ? String(date.getUTCDate()) : '' });
        }
        return out;
    }, [range, zoom]);

    // Arrow from the predecessor's start or end to the successor's start or end.
    const arrows = links.map((l) => {
        const a = dated.find((p) => p.id === l.predecessor_id);
        const b = dated.find((p) => p.id === l.successor_id);
        if (!a || !b) return null;
        const fromEnd = l.type === 'FS' || l.type === 'FF';
        const toEnd = l.type === 'FF' || l.type === 'SF';
        const x1 = fromEnd ? x(toDay(a.planned_end_at) + 1) : x(toDay(a.planned_start_at));
        const x2 = toEnd ? x(toDay(b.planned_end_at) + 1) : x(toDay(b.planned_start_at));
        const y1 = top(rowIndex[a.id]) + ROW / 2;
        const y2 = top(rowIndex[b.id]) + ROW / 2;
        const mid = Math.max(x1, x2 - 8) + 6;
        return { id: l.id, d: `M ${x1} ${y1} H ${mid} V ${y2} H ${x2}`, critical: a.cpm?.critical && b.cpm?.critical };
    }).filter(Boolean);

    const today = Math.floor(Date.now() / DAY_MS);

    return (
        <>
            <Head title={`${project.code} · ${__('Gantt')}`} />
            <ProjectHeader
                project={project}
                active="gantt"
                actions={(
                    <div className="flex rounded-om border border-om-line overflow-hidden text-[12.5px]">
                        {Object.keys(ZOOM).map((z) => (
                            <button
                                key={z}
                                type="button"
                                onClick={() => setZoom(z)}
                                className={`px-3 py-1.5 ${zoom === z ? 'bg-om-chip text-om-ink font-medium' : 'text-om-muted hover:text-om-ink'}`}
                            >
                                {__({ day: 'Days', week: 'Weeks', month: 'Months' }[z])}
                            </button>
                        ))}
                    </div>
                )}
            />

            <div className="flex flex-wrap gap-x-5 gap-y-1 text-[12.5px] text-om-muted mb-3">
                <span><span className="inline-block w-3 h-3 align-middle rounded-sm bg-om-blocked mr-1.5" />{__('Critical')}</span>
                <span><span className="inline-block w-3 h-3 align-middle rounded-sm bg-om-faint mr-1.5" />{__('Has float')}</span>
                <span><span className="inline-block w-3 h-3 align-middle rounded-sm border-2 border-om-pending mr-1.5" />{__('Planned too early')}</span>
                <span>◆ {__('Milestone')}</span>
                {finish && <span>{__('Finish by logic')}: <span className="text-om-ink">{finish}</span></span>}
                {undated > 0 && <span className="text-om-pending">{__(':count packages without planned dates are not shown.', { count: undated })}</span>}
                {cyclic && <span className="text-om-blocked">{__('The dependencies contain a loop; the critical path cannot be calculated.')}</span>}
            </div>

            {dated.length === 0 ? (
                <div className="bg-om-card border border-om-line rounded-om p-8 text-center text-om-muted text-[13px]">
                    {__('No work packages with planned dates yet.')}{' '}
                    <Link href={`/admin/shipbuilding/projects/${project.id}/work-packages`} className="text-om-ink underline">{__('Add work packages')}</Link>
                </div>
            ) : (
                <div className="bg-om-card border border-om-line rounded-om flex overflow-hidden">
                    {/* Labels */}
                    <div className="shrink-0 border-r border-om-line" style={{ width: LABEL_WIDTH }}>
                        <div style={{ height: HEAD + MILESTONE_ROW }} className="border-b border-om-line px-3 flex items-end pb-1.5 text-[11.5px] uppercase tracking-wide text-om-faint">
                            {__('Work package')}
                        </div>
                        {dated.map((p) => (
                            <div key={p.id} style={{ height: ROW }} className="px-3 flex items-center gap-2 text-[12.5px] border-b border-om-line/50">
                                <Link href={`/admin/shipbuilding/work-packages/${p.id}`} className="font-mono text-om-ink hover:underline shrink-0">{p.order_no}</Link>
                                <span className="text-om-faint truncate" title={p.description ?? ''}>{__(STAGE_LABELS[p.stage] ?? p.stage)}</span>
                            </div>
                        ))}
                    </div>

                    {/* Timeline */}
                    <div className="overflow-x-auto flex-1">
                        <div className="relative" style={{ width, height }}>
                            {ticks.map((t) => (
                                <div key={t.day} className={`absolute top-0 bottom-0 border-l ${t.kind === 'month' ? 'border-om-line' : 'border-om-line/40'}`} style={{ left: x(t.day) }}>
                                    {t.label && <span className={`absolute ${t.kind === 'month' ? 'top-1.5 text-om-muted' : 'top-[24px] text-om-faint'} left-1 text-[11px] whitespace-nowrap`}>{t.label}</span>}
                                </div>
                            ))}
                            <div className="absolute left-0 right-0 border-b border-om-line" style={{ top: HEAD + MILESTONE_ROW }} />

                            {today >= range.start && today <= range.end && (
                                <div className="absolute top-0 bottom-0 border-l-2 border-om-running/70" style={{ left: x(today) }} title={__('Today')} />
                            )}

                            {milestones.map((m) => (
                                <div
                                    key={m.id}
                                    className={`absolute -translate-x-1/2 text-[14px] leading-none ${m.reached ? 'text-om-running' : m.is_contractual ? 'text-om-blocked' : 'text-om-ink'}`}
                                    style={{ left: x(toDay(m.date)), top: HEAD + 6 }}
                                    title={`${m.name} · ${m.date}${m.reached ? ` · ${__('reached')}` : ''}${m.is_contractual ? ` · ${__('contractual')}` : ''}`}
                                >
                                    ◆
                                </div>
                            ))}

                            <svg className="absolute inset-0 pointer-events-none" width={width} height={height}>
                                <defs>
                                    <marker id="gantt-arrow" viewBox="0 0 6 6" refX="6" refY="3" markerWidth="6" markerHeight="6" orient="auto">
                                        <path d="M0,0 L6,3 L0,6 z" fill="currentColor" />
                                    </marker>
                                </defs>
                                {arrows.map((a) => (
                                    <path key={a.id} d={a.d} fill="none" strokeWidth="1.25" markerEnd="url(#gantt-arrow)"
                                        className={a.critical ? 'text-om-blocked' : 'text-om-faint'} stroke="currentColor" />
                                ))}
                            </svg>

                            {dated.map((p, i) => {
                                const left = x(toDay(p.planned_start_at));
                                const barWidth = Math.max(4, (toDay(p.planned_end_at) - toDay(p.planned_start_at) + 1) * pxPerDay);
                                const critical = p.cpm?.critical;
                                const conflict = p.cpm?.conflict_days > 0;
                                const progress = Math.min(100, Math.max(0, Number(p.progress_pct ?? 0)));
                                return (
                                    <Link
                                        key={p.id}
                                        href={`/admin/shipbuilding/work-packages/${p.id}`}
                                        className={`absolute rounded-[4px] overflow-hidden ${critical ? 'bg-om-blocked/25' : 'bg-om-faint/25'} ${conflict ? 'ring-2 ring-om-pending' : ''}`}
                                        style={{ left, width: barWidth, top: top(i) + 8, height: ROW - 16 }}
                                        title={[
                                            `${p.order_no}${p.description ? ` — ${p.description}` : ''}`,
                                            `${__('Planned')}: ${p.planned_start_at} → ${p.planned_end_at}`,
                                            p.cpm ? `${__('Float')}: ${critical ? __('none — critical') : `${p.cpm.float_days} ${__('d')}`}` : null,
                                            conflict ? __('Planned to start :days days before its predecessors allow.', { days: p.cpm.conflict_days }) : null,
                                            `${__('Progress')}: ${Math.round(progress)} %`,
                                        ].filter(Boolean).join('\n')}
                                    >
                                        <span className={`block h-full ${critical ? 'bg-om-blocked' : 'bg-om-faint'}`} style={{ width: `${progress}%` }} />
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                </div>
            )}
            <p className="mt-2 text-[12px] text-om-faint">
                {__('Range')}: {isoOf(range.start)} → {isoOf(range.end)}
            </p>
        </>
    );
}

ProjectGantt.layout = (page) => <AppLayout>{page}</AppLayout>;
