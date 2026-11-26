import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Button, Modal, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { JOINT_TYPE_LABELS, PROCESS_LABELS, WPS_STATUS_LABELS, WPS_STATUS_PILL, thicknessRange } from '../../../components/shipbuilding/welding';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/**
 * The WPS register: one row per revision. A draft is edited and approved
 * (with a PQR or a class approval behind it); approving withdraws the code's
 * earlier revision. Approved and withdrawn revisions are changed by making a
 * new revision.
 */
export default function WpsRegister() {
    const { rows = [], pqrs = [], consumables = [], processes = [], jointTypes = [], positions = [], statuses = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const [revising, setRevising] = useState(null);
    const [revision, setRevision] = useState('');
    const [revisionError, setRevisionError] = useState(null);

    const none = { value: '', label: '— None —' };
    const fields = [
        { name: 'code', label: 'WPS no.', required: true },
        { name: 'revision', label: 'Revision', required: true },
        { name: 'standard', label: 'Standard', required: true, help: 'e.g. ISO 15609-1, AWS D1.1 or class rules' },
        { name: 'pqr_id', label: 'Qualified by PQR', type: 'select', options: [none, ...pqrs.map((p) => ({ value: p.id, label: `${p.code} (${p.standard})` }))] },
        { name: 'class_approval', label: 'Class approval', help: 'Approval reference when the WPS rests on class approval rather than a PQR' },
        { name: 'process', label: 'Process (ISO 4063)', type: 'select', required: true, options: processes.map((p) => ({ value: p, label: `${p} ${PROCESS_LABELS[p] ?? ''}` })) },
        { name: 'joint_type', label: 'Joint type', type: 'select', required: true, options: jointTypes.map((j) => ({ value: j, label: __(JOINT_TYPE_LABELS[j] ?? j) })) },
        { name: 'material_group', label: 'Material group (ISO/TR 15608)', required: true, help: 'e.g. 1.2' },
        { name: 'thickness_min_mm', label: 'Thickness from (mm)', type: 'number', required: true, min: 0, step: 0.5 },
        { name: 'thickness_max_mm', label: 'Thickness to (mm)', type: 'number', required: true, min: 0, step: 0.5 },
        { name: 'positions', label: 'Positions (ISO 6947)', type: 'checkbox-group', required: true, options: positions.map((p) => ({ value: p, label: p })) },
        { name: 'consumable_classification', label: 'Consumable classification', help: 'e.g. ISO 17632-A T 46 3 P M 1 H5' },
        { name: 'consumable_material_id', label: 'Consumable stock item', type: 'select', options: [none, ...consumables.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}` }))] },
        { name: 'shielding_gas', label: 'Shielding gas' },
        { name: 'preheat_min_c', label: 'Preheat min (°C)', type: 'number', step: 1 },
        { name: 'interpass_max_c', label: 'Interpass max (°C)', type: 'number', step: 1 },
        { name: 'heat_input_min', label: 'Heat input min (kJ/mm)', type: 'number', min: 0, step: 0.1 },
        { name: 'heat_input_max', label: 'Heat input max (kJ/mm)', type: 'number', min: 0, step: 0.1 },
    ];

    const initial = (r) => ({
        code: str(r?.code), revision: str(r?.revision ?? 'A'), standard: str(r?.standard ?? 'ISO 15609-1'), pqr_id: str(r?.pqr_id), class_approval: str(r?.class_approval),
        process: str(r?.process ?? '135'), joint_type: str(r?.joint_type ?? 'BW'), material_group: str(r?.material_group ?? '1.2'),
        thickness_min_mm: str(r?.thickness_min_mm), thickness_max_mm: str(r?.thickness_max_mm), positions: r?.positions ?? [],
        consumable_classification: str(r?.consumable_classification), consumable_material_id: str(r?.consumable_material_id), shielding_gas: str(r?.shielding_gas),
        preheat_min_c: str(r?.preheat_min_c), interpass_max_c: str(r?.interpass_max_c), heat_input_min: str(r?.heat_input_min), heat_input_max: str(r?.heat_input_max),
    });

    const columns = [
        { key: 'code', label: __('WPS'), className: 'font-mono text-om-ink', render: (r) => `${r.code} rev ${r.revision}` },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: WPS_STATUS_LABELS[s] ?? s })), render: (r) => <StatusPill status={WPS_STATUS_PILL[r.status]} pulse={false} label={__(WPS_STATUS_LABELS[r.status] ?? r.status)} /> },
        { key: 'process', label: __('Process'), render: (r) => `${r.process} ${PROCESS_LABELS[r.process] ?? ''}` },
        { key: 'joint_type', label: __('Joint'), render: (r) => __(JOINT_TYPE_LABELS[r.joint_type] ?? r.joint_type) },
        { key: 'material_group', label: __('Group') },
        { key: 'thickness_min_mm', label: __('Thickness (mm)'), filter: false, render: (r) => thicknessRange(r.thickness_min_mm, r.thickness_max_mm) },
        { key: 'positions', label: __('Positions'), filter: false, sortable: false, value: (r) => (r.positions ?? []).join(' '), render: (r) => (r.positions ?? []).join(', ') },
        { key: 'consumable_classification', label: __('Consumable'), render: (r) => r.consumable_code ?? r.consumable_classification ?? '—' },
        { key: 'pqr_code', label: __('PQR / approval'), render: (r) => r.pqr_code ?? r.class_approval ?? '—' },
        { key: 'qualified_welders', label: __('Qualified welders'), filter: false, render: (r) => (r.qualified_welders === null ? '—' : <span className={r.qualified_welders === 0 ? 'text-om-pending font-medium' : ''}>{r.qualified_welders}</span>) },
    ];

    const actions = (r) => [
        ...(r.status === 'draft' ? [
            { label: __('Approve'), icon: 'check', confirm: { title: __('Approve :wps?', { wps: `${r.code} rev ${r.revision}` }), body: __('An earlier approved revision of :code is withdrawn.', { code: r.code }), confirmLabel: __('Approve') }, onClick: () => router.post(`/admin/shipbuilding/wps/${r.id}/approve`, {}, { preserveScroll: true }) },
            { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        ] : []),
        ...(r.status === 'approved' ? [
            { label: __('Withdraw'), icon: 'ban', confirm: { title: __('Withdraw :wps?', { wps: `${r.code} rev ${r.revision}` }), body: __('It can no longer be assigned to joints or welded to.'), confirmLabel: __('Withdraw') }, onClick: () => router.post(`/admin/shipbuilding/wps/${r.id}/withdraw`, {}, { preserveScroll: true }) },
        ] : []),
        { label: __('New revision'), icon: 'copy', onClick: () => { setRevising(r); setRevision(''); setRevisionError(null); } },
        ...(r.status === 'draft' ? [
            { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete :wps?', { wps: `${r.code} rev ${r.revision}` }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/wps/${r.id}`, { preserveScroll: true }) },
        ] : []),
    ];

    const revise = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/wps/${revising.id}/revisions`, { revision }, {
            preserveScroll: true,
            onSuccess: () => setRevising(null),
            onError: (errors) => setRevisionError(errors.revision ?? Object.values(errors)[0]),
        });
    };

    return (
        <>
            <Head title={__('WPS register')} />
            <ResourceTable
                rows={rows}
                title={__('WPS register')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('Only an approved revision can be assigned to a joint or welded to. "Qualified welders" counts the welders whose certificate covers it and who may weld today.')}</span>}
                onCreate={drawer.create}
                createLabel={__('New WPS')}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No welding procedures yet.')}
            />
            <ResourceFormDrawer {...drawer.props} action="/admin/shipbuilding/wps" fields={fields} initial={initial} title={{ create: __('New WPS'), edit: __('Edit WPS') }} />
            <Modal open={revising !== null} onClose={() => setRevising(null)} title={revising ? __('New revision of :code', { code: revising.code }) : ''}>
                <form onSubmit={revise} className="space-y-3">
                    <p className="text-[13px] text-om-muted">{__('A draft copy of rev :rev. Approve it when it is ready; that withdraws the current revision.', { rev: revising?.revision ?? '' })}</p>
                    <label className="block text-[12.5px] text-om-muted">{__('Revision')}
                        <input value={revision} onChange={(e) => setRevision(e.target.value)} className="mt-1 block w-full rounded-om border border-om-line bg-om-bg px-3 py-2 text-[14px] font-mono" autoFocus />
                    </label>
                    {revisionError && <p className="text-[12.5px] text-om-blocked">{revisionError}</p>}
                    <div className="flex justify-end gap-2">
                        <Button variant="secondary" type="button" onClick={() => setRevising(null)}>{__('Cancel')}</Button>
                        <Button type="submit" disabled={revision.trim() === ''}>{__('Create draft')}</Button>
                    </div>
                </form>
            </Modal>
        </>
    );
}

WpsRegister.layout = (page) => <AppLayout>{page}</AppLayout>;
