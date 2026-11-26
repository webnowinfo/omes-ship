import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import useConfirm from '../../../components/useConfirm';
import { __ } from '../../../lib/i18n';

const STAGE_LABELS = { panel: 'Panel', block: 'Block', pre_erection: 'Before erection', erected: 'Erected' };
const n2 = (v) => (v === null || v === undefined ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: 2 }));

/** One check: its points, adding and pasting points while open, completing it. */
function Check({ check }) {
    const [point, setPoint] = useState({ name: '', nominal_mm: '', measured_mm: '', tolerance_minus_mm: '3', tolerance_plus_mm: '3' });
    const [csv, setCsv] = useState('');
    const [showImport, setShowImport] = useState(false);
    const { confirm, dialog } = useConfirm();
    const open = check.completed_at === null;
    const out = check.points.filter((p) => !p.is_within).length;
    const input = 'rounded-om border border-om-line bg-om-bg px-2 py-1 text-[13px]';

    const add = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/dimensional-checks/${check.id}/points`, point, { preserveScroll: true, onSuccess: () => setPoint({ ...point, name: '', nominal_mm: '', measured_mm: '' }) });
    };
    const complete = () => confirm(
        { title: __('Complete this check?'), body: out > 0 ? __(':n points are out of tolerance. A blocking issue goes to the unit\'s erection package.', { n: out }) : __('Every point is within tolerance.'), confirmLabel: __('Complete') },
        () => router.post(`/admin/shipbuilding/dimensional-checks/${check.id}/complete`, {}, { preserveScroll: true }),
    );

    return (
        <section className="bg-om-card border border-om-line rounded-om p-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-[15px] font-semibold text-om-ink">{__(STAGE_LABELS[check.stage] ?? check.stage)} · {check.measured_at}</h3>
                    <p className="text-[12.5px] text-om-muted">{[check.measured_by, check.tool, check.report_ref].filter(Boolean).join(' · ') || '—'}</p>
                </div>
                <div className="flex items-center gap-2">
                    {check.result && <span className={`text-[13px] font-medium ${check.result === 'accepted' ? 'text-om-ink' : 'text-om-blocked'}`}>{check.result === 'accepted' ? __('Accepted') : __('Rejected')} · {check.completed_at}</span>}
                    {open && <Button size="sm" variant="secondary" onClick={() => setShowImport((v) => !v)}>{__('Paste points')}</Button>}
                    {open && <Button size="sm" onClick={complete} disabled={check.points.length === 0}>{__('Complete check')}</Button>}
                    {open && <button type="button" className="text-om-faint hover:text-om-blocked" title={__('Delete')} onClick={() => confirm({ title: __('Delete this check?'), confirmLabel: __('Delete') }, () => router.delete(`/admin/shipbuilding/dimensional-checks/${check.id}`, { preserveScroll: true }))}><Icon name="trash-2" size={16} /></button>}
                </div>
            </div>

            {showImport && open && (
                <form onSubmit={(e) => { e.preventDefault(); router.post(`/admin/shipbuilding/dimensional-checks/${check.id}/import`, { csv }, { preserveScroll: true, onSuccess: () => { setCsv(''); setShowImport(false); } }); }} className="mt-3">
                    <textarea value={csv} onChange={(e) => setCsv(e.target.value)} rows={6} className={`${input} w-full font-mono`} placeholder={'FR112-DK2-P;12500;12503;5;5\nFR112-DK2-S;12500;12493;5;5'} />
                    <p className="text-[12px] text-om-muted">{__('One point per line: name; nominal; measured; tolerance −; tolerance + (mm). A header line is skipped.')}</p>
                    <Button size="sm" type="submit" disabled={csv.trim() === ''}>{__('Import points')}</Button>
                </form>
            )}

            <table className="w-full text-[13px] mt-3">
                <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                    <tr><th className="py-1">{__('Point')}</th><th className="py-1 text-right">{__('Nominal')}</th><th className="py-1 text-right">{__('Measured')}</th><th className="py-1 text-right">{__('Tolerance')}</th><th className="py-1 text-right">{__('Deviation')}</th><th className="py-1" /></tr>
                </thead>
                <tbody className="divide-y divide-om-line">
                    {check.points.map((p) => (
                        <tr key={p.id} className={p.is_within ? '' : 'text-om-blocked font-medium'}>
                            <td className="py-1 font-mono">{p.name}</td>
                            <td className="py-1 text-right tabular-nums">{n2(p.nominal_mm)}</td>
                            <td className="py-1 text-right tabular-nums">{n2(p.measured_mm)}</td>
                            <td className="py-1 text-right tabular-nums">−{n2(p.tolerance_minus_mm)} / +{n2(p.tolerance_plus_mm)}</td>
                            <td className="py-1 text-right tabular-nums">{Number(p.deviation_mm) > 0 ? '+' : ''}{n2(p.deviation_mm)}{!p.is_within && ' ▲'}</td>
                            <td className="py-1 text-right">{open && <button type="button" className="text-om-faint hover:text-om-blocked" onClick={() => router.delete(`/admin/shipbuilding/dimensional-points/${p.id}`, { preserveScroll: true })} title={__('Remove')}><Icon name="x" size={14} /></button>}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {check.points.length === 0 && <p className="text-[12.5px] text-om-faint mt-2">{__('No points yet.')}</p>}

            {open && (
                <form onSubmit={add} className="mt-3 flex flex-wrap items-end gap-2">
                    <input value={point.name} onChange={(e) => setPoint({ ...point, name: e.target.value })} placeholder={__('Point')} className={`${input} w-36 font-mono`} />
                    {['nominal_mm', 'measured_mm', 'tolerance_minus_mm', 'tolerance_plus_mm'].map((k) => (
                        <input key={k} type="number" step="0.1" value={point[k]} onChange={(e) => setPoint({ ...point, [k]: e.target.value })}
                            placeholder={{ nominal_mm: __('Nominal'), measured_mm: __('Measured'), tolerance_minus_mm: '−', tolerance_plus_mm: '+' }[k]} className={`${input} ${k.startsWith('tol') ? 'w-16' : 'w-28'}`} />
                    ))}
                    <Button size="sm" type="submit" variant="secondary" disabled={!point.name || point.nominal_mm === '' || point.measured_mm === ''}>{__('Add point')}</Button>
                </form>
            )}
            {dialog}
        </section>
    );
}

/** Dimensional control of one hull unit (docs/shipbuilding §5.2). */
export default function Dimensional() {
    const { project, unit, checks = [], stages = [], workers = [], tools = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'stage', label: 'Stage', type: 'select', required: true, options: stages.map((s) => ({ value: s, label: STAGE_LABELS[s] ?? s })) },
        { name: 'measured_at', label: 'Measured at', type: 'datetime', required: true },
        { name: 'measured_by_worker_id', label: 'Measured by', type: 'select', options: [{ value: '', label: '— None —' }, ...workers.map((w) => ({ value: w.id, label: `${w.name} (${w.code})` }))] },
        { name: 'tool_id', label: 'Instrument', type: 'select', options: [{ value: '', label: '— None —' }, ...tools.map((t) => ({ value: t.id, label: t.problem ? `${t.label} — ${t.problem}` : t.label }))] },
        { name: 'report_ref', label: 'Measurement file' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];
    const now = new Date();
    const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

    return (
        <>
            <Head title={`${unit.code} · ${__('Dimensional control')}`} />
            <ProjectHeader project={project} active="hull" />
            <div className="flex items-center justify-between mb-3">
                <div>
                    <h2 className="text-[17px] font-semibold text-om-ink">{__('Dimensional control of :unit', { unit: unit.code })}</h2>
                    <p className="text-[12.5px] text-om-muted">{unit.name} · <Link href={`/admin/shipbuilding/projects/${project.id}/hull`} className="underline">{__('Hull')}</Link></p>
                </div>
                <Button leftIcon={<Icon name="plus" size={14} />} onClick={drawer.create}>{__('New check')}</Button>
            </div>
            <div className="space-y-4">
                {checks.length === 0 && <p className="bg-om-card border border-om-line rounded-om px-4 py-3 text-[13px] text-om-muted">{__('No dimensional checks yet.')}</p>}
                {checks.map((c) => <Check key={c.id} check={c} />)}
            </div>
            <ResourceFormDrawer
                {...drawer.props}
                action={`/admin/shipbuilding/hull-units/${unit.id}/dimensional`}
                fields={fields}
                initial={() => ({ stage: 'block', measured_at: local, measured_by_worker_id: '', tool_id: '', report_ref: '', notes: '' })}
                title={{ create: __('New dimensional check'), edit: __('New dimensional check') }}
            />
        </>
    );
}

Dimensional.layout = (page) => <AppLayout>{page}</AppLayout>;
