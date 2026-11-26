import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import useConfirm from '../../../components/useConfirm';
import { __ } from '../../../lib/i18n';

const STATUS = { planned: 'Planned', in_fabrication: 'In fabrication', assembled: 'Assembled', outfitted: 'Outfitted', painted: 'Painted', erected: 'Erected' };
const PILL = { planned: 'pending', in_fabrication: 'running', assembled: 'running', outfitted: 'running', painted: 'running', erected: 'done' };
const str = (v) => (v === null || v === undefined ? '' : String(v));
const t = (v) => (v === null || v === undefined ? '—' : `${Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 })} t`);

/**
 * The erection sequence: erection units in order on each berth or dock, with
 * the planned window from their erection packages, the crane check, and what
 * each unit waits for. "Mark erected" is refused while a unit it waits for is
 * not up yet or its crane cannot lift it.
 */
export default function ProjectErection() {
    const { project, units = [], facilities = [], cranes = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const { confirm, dialog } = useConfirm();

    const groups = units.reduce((acc, u) => {
        const key = u.facility_code ?? '';
        (acc[key] ??= []).push(u);
        return acc;
    }, {});
    const move = (u, direction) => router.post(`/admin/shipbuilding/hull-units/${u.id}/erection/move`, { direction }, { preserveScroll: true });
    const erect = (u) => confirm(
        { title: __('Mark :unit erected?', { unit: u.code }), body: __('The unit is recorded as landed now, and its tonnes count as erected.'), confirmLabel: __('Mark erected') },
        () => router.post(`/admin/shipbuilding/hull-units/${u.id}/erect`, {}, { preserveScroll: true }),
    );

    const fields = [
        { name: 'erection_facility_id', label: 'Berth or dock', type: 'select', options: [{ value: '', label: '— Not placed —' }, ...facilities.map((f) => ({ value: f.id, label: `${f.code} — ${f.name}` }))] },
        { name: 'erection_crane_id', label: 'Crane', type: 'select', options: [{ value: '', label: '— None —' }, ...cranes.map((c) => ({ value: c.id, label: `${c.code} — ${c.name}${c.lift_capacity_t ? ` (${Number(c.lift_capacity_t)} t)` : ''}` }))] },
        { name: 'erection_seq', label: 'Place in the sequence', type: 'number', min: 1, step: 1 },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Erection')}`} />
            <ProjectHeader project={project} active="erection" />

            {units.length === 0 && (
                <p className="bg-om-card border border-om-line rounded-om px-4 py-3 text-[13px] text-om-muted">
                    {__('No erection units. Mark a hull breakdown level as an erection unit (Hull breakdown levels) to build the sequence.')}
                </p>
            )}

            <div className="space-y-4">
                {Object.entries(groups).map(([facility, row]) => (
                    <section key={facility} className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                        <h2 className="px-4 pt-3 text-[15px] font-semibold text-om-ink">{facility || __('Not placed on a berth yet')}</h2>
                        <table className="w-full text-[13px] mt-2">
                            <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                                <tr>
                                    <th className="px-4 py-2 w-12">#</th>
                                    <th className="px-4 py-2">{__('Unit')}</th>
                                    <th className="px-4 py-2">{__('Planned')}</th>
                                    <th className="px-4 py-2">{__('Erected')}</th>
                                    <th className="px-4 py-2">{__('Lift')}</th>
                                    <th className="px-4 py-2">{__('Waits for')}</th>
                                    <th className="px-4 py-2">{__('Status')}</th>
                                    <th className="px-4 py-2" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-om-line">
                                {row.map((u, i) => {
                                    const weight = u.gross_weight_t ?? u.net_weight_t;
                                    const over = u.crane_capacity_t !== null && u.crane_capacity_t !== undefined && weight !== null && Number(weight) > Number(u.crane_capacity_t);
                                    return (
                                        <tr key={u.id} className="align-top">
                                            <td className="px-4 py-2 tabular-nums text-om-muted">{u.erection_seq ?? '—'}</td>
                                            <td className="px-4 py-2">
                                                <span className="font-mono text-om-ink">{u.code}</span>
                                                {u.name && <div className="text-[12px] text-om-muted">{u.name}</div>}
                                            </td>
                                            <td className={`px-4 py-2 ${u.late ? 'text-om-pending font-medium' : ''}`}>
                                                {u.planned_start ? `${u.planned_start} → ${u.planned_end}` : '—'}
                                                {u.late && <div className="text-[12px]">{__('past its planned end')}</div>}
                                            </td>
                                            <td className="px-4 py-2">{u.erected_at ?? '—'}</td>
                                            <td className="px-4 py-2">
                                                {t(weight)}{u.gross_weight_t === null && u.net_weight_t !== null && <span className="text-om-faint"> {__('(net)')}</span>}
                                                {u.crane_code && (
                                                    <div className={`text-[12px] ${over ? 'text-om-blocked font-medium' : 'text-om-muted'}`}>
                                                        {over && <Icon name="triangle-alert" size={12} className="inline mr-1" />}
                                                        {u.crane_code} · {t(u.crane_capacity_t)}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-2">
                                                {u.waits_for.length === 0 ? '—' : u.waits_for.map((w) => (
                                                    <span key={w.code} className={`mr-2 font-mono ${w.erected ? 'text-om-muted line-through' : 'text-om-ink'}`} title={w.erected ? __('Erected') : __('Not erected yet')}>{w.code}</span>
                                                ))}
                                            </td>
                                            <td className="px-4 py-2">
                                                <StatusPill status={PILL[u.status] ?? 'pending'} pulse={false} label={__(STATUS[u.status] ?? u.status)} />
                                                {u.problems.map((p) => <div key={p} className="text-[12px] text-om-muted mt-1 max-w-[260px]">{p}</div>)}
                                            </td>
                                            <td className="px-4 py-2 whitespace-nowrap text-right">
                                                {facility && (
                                                    <>
                                                        <button type="button" className="text-om-faint hover:text-om-ink disabled:opacity-30" disabled={i === 0} onClick={() => move(u, -1)} title={__('Earlier')}><Icon name="arrow-up" size={16} /></button>
                                                        <button type="button" className="text-om-faint hover:text-om-ink disabled:opacity-30 ml-1" disabled={i === row.length - 1} onClick={() => move(u, 1)} title={__('Later')}><Icon name="arrow-down" size={16} /></button>
                                                    </>
                                                )}
                                                <button type="button" className="text-om-muted hover:text-om-ink ml-2" onClick={() => drawer.edit(u)} title={__('Plan the erection')}><Icon name="square-pen" size={16} /></button>
                                                {u.status !== 'erected' && (
                                                    <Button size="sm" variant="secondary" className="ml-2" onClick={() => erect(u)} disabled={u.problems.length > 0}>{__('Mark erected')}</Button>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </section>
                ))}
            </div>

            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/erection-plan"
                fields={fields}
                initial={(r) => ({ erection_facility_id: str(r?.erection_facility_id), erection_crane_id: str(r?.erection_crane_id), erection_seq: str(r?.erection_seq) })}
                title={{ create: __('Plan the erection'), edit: __('Plan the erection') }}
            />
            {dialog}
        </>
    );
}

ProjectErection.layout = (page) => <AppLayout>{page}</AppLayout>;
