import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Modal } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { CABLE_STATUS_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const TONE = { insulation_tested: 'text-om-running', connected: 'text-om-done' };

/** Asks for the one number a cable step needs: metres pulled, or insulation resistance. */
export function CableStepModal({ step, onClose }) {
    const [value, setValue] = useState('');
    const [busy, setBusy] = useState(false);
    if (!step) return null;
    const isPull = step.kind === 'pull';
    const submit = (e) => {
        e.preventDefault();
        setBusy(true);
        router.post(`/admin/shipbuilding/cables/${step.cable.id}/step`, isPull ? { step: 'pull', pulled_length_m: value } : { step: 'test', insulation_resistance_mohm: value }, {
            preserveScroll: true,
            onFinish: () => setBusy(false),
            onSuccess: () => { setValue(''); onClose(); },
        });
    };

    return (
        <Modal open onClose={onClose} title={`${step.cable.cable_no} · ${isPull ? __('Record pull') : __('Insulation test')}`}>
            <form onSubmit={submit} className="space-y-3 text-[13px]">
                <p className="text-om-muted">
                    {isPull
                        ? __('Design length :m m. Enter the metres actually pulled.', { m: step.cable.design_length_m })
                        : __('Both ends are terminated. Enter the insulation resistance measured; at least 1 MΩ passes.')}
                </p>
                <label className="block">
                    <span className="text-om-muted">{isPull ? __('Pulled length (m)') : __('Insulation resistance (MΩ)')}</span>
                    <input autoFocus type="number" min="0" step={isPull ? '0.1' : '0.01'} required value={value} onChange={(e) => setValue(e.target.value)} className="mt-1 w-full rounded-om border border-om-line bg-om-bg px-2 py-1.5 tabular-nums" />
                </label>
                <div className="flex justify-end gap-2">
                    <Button variant="secondary" type="button" onClick={onClose}>{__('Cancel')}</Button>
                    <Button type="submit" disabled={busy || value === ''}>{__('Save')}</Button>
                </div>
            </form>
        </Modal>
    );
}

/** The step actions of one cable, in the order the work is done. */
export function cableActions(r, setStep) {
    const post = (data) => router.post(`/admin/shipbuilding/cables/${r.id}/step`, data, { preserveScroll: true });
    const pulled = r.status !== 'planned';
    const tested = ['insulation_tested', 'connected'].includes(r.status);
    return [
        ...(!r.from_terminated && !r.to_terminated ? [{ label: pulled ? __('Correct pulled length') : __('Record pull'), icon: 'arrow-right', onClick: () => setStep({ kind: 'pull', cable: r }) }] : []),
        ...(pulled && !r.from_terminated ? [{ label: __('Terminated at :end', { end: r.from ?? __('from end') }), icon: 'check', onClick: () => post({ step: 'terminate', end: 'from' }) }] : []),
        ...(pulled && !r.to_terminated ? [{ label: __('Terminated at :end', { end: r.to ?? __('to end') }), icon: 'check', onClick: () => post({ step: 'terminate', end: 'to' }) }] : []),
        ...(r.from_terminated && r.to_terminated && !tested ? [{ label: __('Insulation test'), icon: 'check', onClick: () => setStep({ kind: 'test', cable: r }) }] : []),
        ...(r.status === 'insulation_tested' ? [{ label: __('Connected'), icon: 'check', onClick: () => post({ step: 'connect' }) }] : []),
    ];
}

/** The cable schedule, page by page: ends, route, metres and the steps from pulled to connected. */
export default function ProjectCables() {
    const { project, systems = [], zones = [], equipment = [], materials = [], statuses = [], summary } = usePage().props;
    const drawer = useResourceDrawer();
    const [step, setStep] = useState(null);
    const none = { value: '', label: '— None —' };
    const equipmentOptions = [none, ...equipment.map((e) => ({ value: e.id, label: `${e.tag_no} — ${e.name}` }))];

    const fields = [
        { name: 'cable_no', label: 'Cable no.', required: true, help: 'e.g. C-721-001' },
        { name: 'cable_type', label: 'Cable type', required: true, help: 'e.g. MGCG 3x2.5' },
        { name: 'system_id', label: 'System', type: 'select', options: [none, ...systems.map((s) => ({ value: s.id, label: `${s.code} — ${s.name}` }))] },
        { name: 'from_equipment_id', label: 'From equipment', type: 'select', options: equipmentOptions },
        { name: 'from_location', label: 'From location', help: 'When the end is not a tagged piece of equipment, e.g. MSB-1 panel 3' },
        { name: 'to_equipment_id', label: 'To equipment', type: 'select', options: equipmentOptions },
        { name: 'to_location', label: 'To location' },
        { name: 'design_length_m', label: 'Design length (m)', type: 'number', required: true, min: 0, step: 0.1 },
        { name: 'route', label: 'Route (zones in order)', help: `e.g. ${zones.slice(0, 3).map((z) => z.code).join(', ') || 'ER, ER-FL2'}` },
        { name: 'material_id', label: 'Drum stock (catalogue item)', type: 'select', options: [none, ...materials.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}` }))] },
    ];
    const initial = (r) => ({
        cable_no: str(r?.cable_no), cable_type: str(r?.cable_type), system_id: str(r?.system_id), from_equipment_id: str(r?.from_equipment_id),
        from_location: str(r?.from_location), to_equipment_id: str(r?.to_equipment_id), to_location: str(r?.to_location),
        design_length_m: str(r?.design_length_m), route: (r?.route ?? []).join(', '), material_id: str(r?.material_id),
    });

    const columns = [
        { key: 'cable_no', label: __('Cable'), className: 'font-mono text-om-ink' },
        { key: 'cable_type', label: __('Type') },
        { key: 'system_code', label: __('System'), className: 'font-mono', render: (r) => r.system_code ?? '—' },
        { key: 'ends', label: __('From → to'), filter: false, sortable: false, render: (r) => <span className="font-mono">{r.from ?? '—'} → {r.to ?? '—'}</span> },
        { key: 'route', label: __('Route'), filter: false, sortable: false, render: (r) => (r.route.length ? <span className="font-mono text-om-muted">{r.route.join(' › ')}</span> : '—') },
        { key: 'design_length_m', label: __('Design (m)'), filter: 'number', className: 'tabular-nums' },
        { key: 'pulled_length_m', label: __('Pulled (m)'), filter: 'number', className: 'tabular-nums', render: (r) => r.pulled_length_m ?? '—' },
        { key: 'insulation', label: __('Insulation'), filter: false, sortable: false, render: (r) => (r.insulation_resistance_mohm ? `${r.insulation_resistance_mohm} MΩ` : '—') },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: CABLE_STATUS_LABELS[s] ?? s })), render: (r) => <span className={TONE[r.status] ?? ''}>{__(CABLE_STATUS_LABELS[r.status] ?? r.status)}</span> },
    ];

    const tile = (label, value) => (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[22px] font-semibold tabular-nums text-om-ink">{value}</div>
        </div>
    );

    return (
        <>
            <Head title={`${project.code} · ${__('Cables')}`} />
            <ProjectHeader project={project} active="cables" />
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                {tile(__('Cables'), summary.total)}
                {tile(__('Metres pulled'), <>{Number(summary.pulled_m).toLocaleString()}<span className="text-[14px] text-om-faint"> / {Number(summary.design_m).toLocaleString()} m</span></>)}
                {tile(__('Ends terminated'), <>{summary.ends_terminated}<span className="text-[14px] text-om-faint"> / {2 * summary.total}</span></>)}
                {tile(__('Insulation tested'), <>{summary.tested}<span className="text-[14px] text-om-faint"> / {summary.total}</span></>)}
            </div>
            <ResourceTable
                endpoint={`/admin/shipbuilding/projects/${project.id}/cables/rows`}
                title={__('Cable schedule')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }, { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` }]}
                onCreate={drawer.create}
                createLabel={__('New cable')}
                toolbarActions={<Link href={`/admin/shipbuilding/projects/${project.id}/cables/pulling`} className="text-[13px] underline text-om-muted">{__('Pulling list by zone')}</Link>}
                columns={columns}
                actions={(r) => [
                    ...cableActions(r, setStep),
                    { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
                    { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete cable :cable?', { cable: r.cable_no }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/cables/${r.id}`, { preserveScroll: true }) },
                ]}
                bodyMaxHeight="none"
                emptyText={__('No cables yet. Import the cable schedule under Admin → Import, or add them here.')}
            />
            <ResourceFormDrawer {...drawer.props} action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/cables' : `/admin/shipbuilding/projects/${project.id}/cables`} fields={fields} initial={initial} title={{ create: __('New cable'), edit: __('Edit cable') }} />
            <CableStepModal step={step} onClose={() => setStep(null)} />
        </>
    );
}

ProjectCables.layout = (page) => <AppLayout>{page}</AppLayout>;
