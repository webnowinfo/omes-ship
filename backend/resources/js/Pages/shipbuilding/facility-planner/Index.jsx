import { useMemo } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import PageTitle from '../../../components/PageTitle';
import useConfirm from '../../../components/useConfirm';
import { BOOKING_STATUS_LABELS, FACILITY_KIND_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const DAY_MS = 86400000;
const LANE = 26;
const HEAD = 30;
const LABEL_WIDTH = 230;
const toDay = (iso) => Math.floor(Date.parse(`${iso}T00:00:00Z`) / DAY_MS);
const isoOf = (day) => new Date(day * DAY_MS).toISOString().slice(0, 10);
const str = (v) => (v === null || v === undefined ? '' : String(v));

/** Overlapping bookings stack into lanes, so a clash is visible rather than hidden. */
function lanesOf(bookings) {
    const ends = [];
    return bookings.map((b) => {
        const start = toDay(b.starts_at);
        let lane = ends.findIndex((end) => end < start);
        if (lane === -1) { lane = ends.length; ends.push(0); }
        ends[lane] = toDay(b.ends_at);
        return { ...b, lane };
    });
}

/**
 * Facility planner: who has which dock, berth, quay, area or crane when.
 * Confirmed bookings are solid, tentative ones light; a booking with a warning
 * (clash, area over capacity) is outlined in amber.
 */
export default function FacilityPlanner() {
    const { from, to, weeks, facilities = [], projects = [], statuses = [], highlightProject } = usePage().props;
    const drawer = useResourceDrawer();
    const { confirm, dialog } = useConfirm();

    const start = toDay(from);
    const end = toDay(to);
    const pxPerDay = weeks <= 8 ? 18 : weeks <= 16 ? 9 : weeks <= 26 ? 6 : 3;
    const width = (end - start + 1) * pxPerDay;
    const x = (day) => (Math.max(start, Math.min(end + 1, day)) - start) * pxPerDay;
    const today = Math.floor(Date.now() / DAY_MS);

    const rows = useMemo(() => facilities.map((f) => {
        const bookings = lanesOf(f.bookings);
        const lanes = Math.max(1, ...bookings.map((b) => b.lane + 1));
        return { ...f, bookings, lanes };
    }), [facilities]);

    const months = useMemo(() => {
        const out = [];
        for (let d = start; d <= end; d++) {
            const date = new Date(d * DAY_MS);
            if (d === start || date.getUTCDate() === 1) out.push({ day: d, label: date.toLocaleDateString(undefined, { month: 'short', year: 'numeric', timeZone: 'UTC' }) });
        }
        return out;
    }, [start, end]);

    const go = (params) => router.get('/admin/shipbuilding/facility-planner', { from, weeks, ...(highlightProject ? { project: highlightProject } : {}), ...params }, { preserveState: true, preserveScroll: true });
    const shift = (days) => go({ from: isoOf(start + days) });

    const fields = [
        { name: 'facility_id', label: 'Facility', type: 'select', required: true, options: facilities.map((f) => ({ value: f.id, label: `${f.code} — ${f.name}` })) },
        { name: 'project_id', label: 'Project', type: 'select', required: true, options: projects.map((p) => ({ value: p.id, label: `${p.code} — ${p.name}` })) },
        { name: 'starts_at', label: 'From', type: 'date', required: true },
        { name: 'ends_at', label: 'To', type: 'date', required: true },
        { name: 'status', label: 'Status', type: 'select', required: true, options: statuses.map((s) => ({ value: s, label: BOOKING_STATUS_LABELS[s] ?? s })) },
        { name: 'area_m2', label: 'Floor area (m²) — assembly areas', type: 'number', min: 0, step: 1 },
        { name: 'load_t', label: 'Heaviest lift (t) — cranes, shiplifts', type: 'number', min: 0, step: 0.1 },
        { name: 'purpose', label: 'Purpose' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];

    const initial = (r) => ({
        facility_id: str(r?.facility_id),
        project_id: str(r?.project_id ?? highlightProject),
        starts_at: str(r?.starts_at),
        ends_at: str(r?.ends_at),
        status: r?.status ?? 'tentative',
        area_m2: str(r?.area_m2),
        load_t: str(r?.load_t),
        purpose: str(r?.purpose),
        notes: str(r?.notes),
    });

    const remove = (b) => confirm(
        { title: __('Delete the booking of :facility for :project?', { facility: b.facility_code, project: b.project_code }), confirmLabel: __('Delete') },
        () => router.delete(`/admin/shipbuilding/facility-reservations/${b.id}`, { preserveScroll: true }),
    );

    const allBookings = rows.flatMap((f) => f.bookings.map((b) => ({ ...b, facility_code: f.code })));
    const warningCount = allBookings.filter((b) => b.warnings.length > 0).length;

    return (
        <>
            <Head title={__('Facility planner')} />
            <PageTitle>{__('Facility planner')}</PageTitle>

            <div className="flex flex-wrap items-center justify-between gap-3 mb-3">
                <div className="flex items-center gap-2">
                    <Button variant="secondary" onClick={() => shift(-weeks * 3.5)} title={__('Earlier')}><Icon name="chevron-left" size={14} /></Button>
                    <Button variant="secondary" onClick={() => go({ from: undefined })}>{__('Today')}</Button>
                    <Button variant="secondary" onClick={() => shift(weeks * 3.5)} title={__('Later')}><Icon name="chevron-right" size={14} /></Button>
                    <span className="text-[13px] text-om-muted ml-2">{from} → {to}</span>
                </div>
                <div className="flex items-center gap-2">
                    <select
                        value={weeks}
                        onChange={(e) => go({ weeks: Number(e.target.value) })}
                        className="border border-om-line rounded-om bg-om-card px-2 py-1.5 text-[13px]"
                    >
                        {[8, 16, 26, 52].map((w) => <option key={w} value={w}>{__(':count weeks', { count: w })}</option>)}
                    </select>
                    <Button variant="primary" leftIcon={<Icon name="plus" size={14} />} onClick={drawer.create}>{__('New booking')}</Button>
                </div>
            </div>

            <div className="flex flex-wrap gap-x-5 gap-y-1 text-[12.5px] text-om-muted mb-3">
                <span><span className="inline-block w-3 h-3 align-middle rounded-sm bg-om-running mr-1.5" />{__('Confirmed')}</span>
                <span><span className="inline-block w-3 h-3 align-middle rounded-sm bg-om-running/30 mr-1.5" />{__('Tentative')}</span>
                <span><span className="inline-block w-3 h-3 align-middle rounded-sm ring-2 ring-om-pending mr-1.5" />{__('Clash or over capacity')}</span>
                {warningCount > 0 && <span className="text-om-pending">{__(':count bookings need attention.', { count: warningCount })}</span>}
            </div>

            {rows.length === 0 ? (
                <div className="bg-om-card border border-om-line rounded-om p-8 text-center text-om-muted text-[13px]">{__('No active facilities. Add docks, berths and cranes under Facilities.')}</div>
            ) : (
                <div className="bg-om-card border border-om-line rounded-om flex overflow-hidden mb-6">
                    <div className="shrink-0 border-r border-om-line" style={{ width: LABEL_WIDTH }}>
                        <div style={{ height: HEAD }} className="border-b border-om-line" />
                        {rows.map((f) => (
                            <div key={f.id} style={{ height: f.lanes * LANE + 8 }} className="px-3 flex flex-col justify-center border-b border-om-line/60">
                                <span className="text-[12.5px] font-mono text-om-ink">{f.code}</span>
                                <span className="text-[11.5px] text-om-faint truncate">{__(FACILITY_KIND_LABELS[f.kind] ?? f.kind)} · {f.name}</span>
                            </div>
                        ))}
                    </div>
                    <div className="overflow-x-auto flex-1">
                        <div className="relative" style={{ width }}>
                            <div className="relative border-b border-om-line" style={{ height: HEAD }}>
                                {months.map((m) => (
                                    <span key={m.day} className="absolute top-2 text-[11px] text-om-muted whitespace-nowrap border-l border-om-line pl-1" style={{ left: x(m.day) }}>{m.label}</span>
                                ))}
                            </div>
                            {today >= start && today <= end && (
                                <div className="absolute bottom-0 border-l-2 border-om-running/70 z-10" style={{ left: x(today), top: HEAD }} title={__('Today')} />
                            )}
                            {rows.map((f) => (
                                <div key={f.id} className="relative border-b border-om-line/60" style={{ height: f.lanes * LANE + 8 }}>
                                    {f.bookings.map((b) => {
                                        const left = x(toDay(b.starts_at));
                                        const barWidth = Math.max(6, x(toDay(b.ends_at) + 1) - left);
                                        const dim = highlightProject && b.project_id !== highlightProject;
                                        return (
                                            <button
                                                key={b.id}
                                                type="button"
                                                onClick={() => drawer.edit(b)}
                                                className={`absolute rounded-[4px] px-1.5 text-left text-[11.5px] truncate ${b.status === 'confirmed' ? 'bg-om-running text-white' : 'bg-om-running/25 text-om-ink'} ${b.warnings.length ? 'ring-2 ring-om-pending' : ''} ${dim ? 'opacity-30' : ''}`}
                                                style={{ left, width: barWidth, top: 4 + b.lane * LANE, height: LANE - 6 }}
                                                title={[
                                                    `${b.project_code} — ${b.project_name}`,
                                                    `${b.starts_at} → ${b.ends_at} · ${__(BOOKING_STATUS_LABELS[b.status] ?? b.status)}`,
                                                    b.purpose,
                                                    b.area_m2 && `${Number(b.area_m2)} m²`,
                                                    b.load_t && `${Number(b.load_t)} t`,
                                                    ...b.warnings,
                                                ].filter(Boolean).join('\n')}
                                            >
                                                {b.project_code}{b.purpose ? ` · ${b.purpose}` : ''}
                                            </button>
                                        );
                                    })}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}

            {allBookings.length > 0 && (
                <div className="bg-om-card border border-om-line rounded-om">
                    <h2 className="text-[14px] font-semibold text-om-ink px-4 pt-3 pb-2">{__('Bookings in this window')}</h2>
                    <ul className="divide-y divide-om-line">
                        {[...allBookings].sort((a, b) => a.starts_at.localeCompare(b.starts_at)).map((b) => (
                            <li key={b.id} className="flex items-center justify-between gap-3 px-4 py-2 text-[13px]">
                                <div className="min-w-0">
                                    <span className="font-mono text-om-ink">{b.facility_code}</span>
                                    <span className="text-om-muted"> · {b.project_code} · {b.starts_at} → {b.ends_at}</span>
                                    {b.purpose && <span className="text-om-faint"> · {b.purpose}</span>}
                                    {b.warnings.map((w) => <div key={w} className="text-[12px] text-om-pending">{w}</div>)}
                                </div>
                                <div className="flex items-center gap-3 shrink-0">
                                    <StatusPill status={b.status === 'confirmed' ? 'running' : 'pending'} pulse={false} label={__(BOOKING_STATUS_LABELS[b.status] ?? b.status)} />
                                    <button type="button" className="text-om-muted hover:text-om-ink" onClick={() => drawer.edit(b)} title={__('Edit')}><Icon name="square-pen" size={15} /></button>
                                    <button type="button" className="text-om-faint hover:text-om-blocked" onClick={() => remove(b)} title={__('Delete')}><Icon name="trash-2" size={15} /></button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/facility-reservations"
                fields={fields}
                initial={initial}
                title={{ create: __('New booking'), edit: __('Edit booking') }}
            />
            {dialog}
        </>
    );
}

FacilityPlanner.layout = (page) => <AppLayout>{page}</AppLayout>;
