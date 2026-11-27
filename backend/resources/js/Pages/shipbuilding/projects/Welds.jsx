import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Modal } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { JOINT_TYPE_LABELS, JOINT_STATUS_LABELS } from '../../../components/shipbuilding/welding';
import { mm } from '../../../components/shipbuilding/labels';
import { apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const STATUS_TONE = { repair: 'text-om-blocked font-medium', accepted: 'text-om-ink', vt_accepted: 'text-om-ink', ndt_pending: 'text-om-pending' };

/** The weld records of one joint, and a way to remove one entered by mistake. */
function RecordsModal({ joint, onClose }) {
    const [data, setData] = useState(null);
    useEffect(() => {
        setData(null);
        if (!joint) return undefined;
        let cancelled = false;
        apiGet(`/admin/shipbuilding/weld-joints/${joint.id}/records`).then((r) => r.json()).then((json) => { if (!cancelled) setData(json); });
        return () => { cancelled = true; };
    }, [joint]);
    const remove = (id) => router.delete(`/admin/shipbuilding/weld-records/${id}`, { preserveScroll: true, onSuccess: onClose });

    return (
        <Modal open={joint !== null} onClose={onClose} title={joint ? __('Weld records of :joint', { joint: joint.joint_no }) : ''}>
            {!data && <p className="text-[13px] text-om-muted">{__('Loading…')}</p>}
            {data && (
                <div className="space-y-3 text-[13px]">
                    <p className="text-om-muted">
                        {__('Group :group · :t mm', { group: data.joint.material_group ?? '—', t: data.joint.thickness_mm ?? '—' })}
                        {data.joint.parts.length > 0 && ` · ${data.joint.parts.join(' + ')}`}
                    </p>
                    {data.data.length === 0 && <p className="text-om-faint">{__('Not welded yet.')}</p>}
                    <ul className="divide-y divide-om-line">
                        {data.data.map((r) => (
                            <li key={r.id} className="py-2 flex items-start justify-between gap-3">
                                <span>
                                    <span className="text-om-ink">{r.worker}</span> <span className="font-mono text-[12px] text-om-faint">{r.worker_code}</span>
                                    {r.is_repair && <span className="ml-2 text-om-blocked text-[12px]">{__('repair')}</span>}
                                    <div className="text-[12px] text-om-muted">
                                        {r.welded_at} · {r.wps}{r.certificate && ` · ${r.certificate}`}{r.lot && ` · ${__('lot')} ${r.lot}`}
                                        {r.length_mm && ` · ${mm(r.length_mm)} mm`}{r.preheat_measured_c !== null && ` · ${r.preheat_measured_c} °C`}
                                    </div>
                                </span>
                                {['welded', 'repair'].includes(data.joint.status) && (
                                    <button type="button" className="text-[12px] text-om-faint hover:text-om-blocked underline" onClick={() => remove(r.id)}>{__('Remove')}</button>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </Modal>
    );
}

/** A project's weld map, page by page; `?unit=` narrows to a unit's subtree. */
export default function ProjectWelds() {
    const { project, unitFilter, units = [], wps = [], parts = [], spools = [], statuses = [], positions = [], jointTypes = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const [recordsOf, setRecordsOf] = useState(null);
    const [rejecting, setRejecting] = useState(null);
    const [reason, setReason] = useState('');

    const endpoint = `/admin/shipbuilding/projects/${project.id}/welds/rows${unitFilter ? `?filters[unit][eq]=${unitFilter.id}` : ''}`;
    const none = { value: '', label: '— None —' };
    const partOptions = [none, ...parts.map((p) => ({ value: p.id, label: p.part_no }))];

    const fields = [
        { name: 'joint_no', label: 'Joint no.', required: true },
        { name: 'hull_unit_id', label: 'Hull unit', type: 'select', required: true, options: units.map((u) => ({ value: u.id, label: `${u.code}${u.name ? ` — ${u.name}` : ''}` })) },
        { name: 'spool_id', label: 'Pipe spool', type: 'select', options: [none, ...spools.map((s) => ({ value: s.id, label: s.spool_no }))], help: 'For a pipe weld: the spool it belongs to' },
        { name: 'joint_type', label: 'Joint type', type: 'select', required: true, options: jointTypes.map((j) => ({ value: j, label: __(JOINT_TYPE_LABELS[j] ?? j) })) },
        { name: 'drawing_no', label: 'Drawing no.' },
        { name: 'drawing_revision', label: 'Drawing revision' },
        { name: 'part_a_id', label: 'Part A', type: 'select', options: partOptions },
        { name: 'part_b_id', label: 'Part B', type: 'select', options: partOptions },
        { name: 'material_group', label: 'Material group (ISO/TR 15608)', help: 'Leave empty to take it from the parts\' steel grade' },
        { name: 'thickness_mm', label: 'Thickness (mm)', type: 'number', min: 0, step: 0.5, help: 'Leave empty to take the thinner part' },
        { name: 'length_mm', label: 'Length (mm)', type: 'number', min: 0, step: 1 },
        { name: 'position', label: 'Position (ISO 6947)', type: 'select', options: [none, ...positions.map((p) => ({ value: p, label: p }))] },
        { name: 'wps_id', label: 'WPS', type: 'select', options: [none, ...wps.map((w) => ({ value: w.id, label: `${w.code} rev ${w.revision} (${w.process} ${w.joint_type})` }))] },
        { name: 'ndt', label: 'NDT (method and extent %)', help: 'e.g. UT 10, VT 100' },
    ];

    const initial = (r) => ({
        joint_no: str(r?.joint_no), hull_unit_id: str(r?.hull_unit_id ?? unitFilter?.id), spool_id: str(r?.spool_id), joint_type: str(r?.joint_type ?? 'BW'),
        drawing_no: str(r?.drawing_no), drawing_revision: str(r?.drawing_revision), part_a_id: str(r?.part_a_id), part_b_id: str(r?.part_b_id),
        material_group: str(r?.material_group), thickness_mm: str(r?.thickness_mm), length_mm: str(r?.length_mm), position: str(r?.position),
        wps_id: str(r?.wps_id), ndt: r ? (r.ndt ?? '').replace(/ %/g, '').replace(/ · /g, ', ') : 'VT 100',
    });

    const post = (r, action) => router.post(`/admin/shipbuilding/weld-joints/${r.id}/${action}`, {}, { preserveScroll: true });

    const columns = [
        { key: 'joint_no', label: __('Joint'), className: 'font-mono text-om-ink' },
        { key: 'unit_code', label: __('Unit'), className: 'font-mono' },
        { key: 'spool_no', label: __('Spool'), className: 'font-mono', render: (r) => r.spool_no ?? '—' },
        { key: 'joint_type', label: __('Type'), filter: 'select', options: jointTypes.map((j) => ({ value: j, label: j })), render: (r) => r.joint_type },
        { key: 'thickness_mm', label: __('t (mm)'), filter: 'number', render: (r) => mm(r.thickness_mm) },
        { key: 'length_mm', label: __('L (mm)'), filter: 'number', render: (r) => mm(r.length_mm) },
        { key: 'position', label: __('Pos.'), filter: 'select', options: positions.map((p) => ({ value: p, label: p })), render: (r) => r.position ?? '—' },
        { key: 'wps_code', label: __('WPS'), render: (r) => r.wps_label ?? <span className="text-om-pending">{__('none')}</span> },
        { key: 'ndt', label: __('NDT'), filter: false, sortable: false },
        { key: 'welder_count', label: __('Welders'), filter: false, sortable: false, render: (r) => r.welder_count || '—' },
        {
            key: 'status',
            label: __('Status'),
            filter: 'select',
            options: statuses.map((s) => ({ value: s, label: JOINT_STATUS_LABELS[s] ?? s })),
            render: (r) => <span className={STATUS_TONE[r.status] ?? ''}>{__(JOINT_STATUS_LABELS[r.status] ?? r.status)}{r.repair_count > 0 && ` R${r.repair_count}`}</span>,
        },
    ];

    const actions = (r) => [
        ...(r.status === 'planned' ? [{ label: __('Mark fitted'), icon: 'check', onClick: () => post(r, 'fitted') }] : []),
        ...(['fitted', 'welded', 'repair'].includes(r.status) ? [{ label: __('Record weld'), icon: 'flame', href: `/admin/shipbuilding/weld-station?joint=${r.id}` }] : []),
        ...(r.status === 'welded' ? [{ label: __('VT accepted'), icon: 'check', onClick: () => post(r, 'vt-accept') }] : []),
        ...(['welded', 'vt_accepted'].includes(r.status) ? [{ label: __('VT rejected'), icon: 'x', onClick: () => { setRejecting(r); setReason(''); } }] : []),
        { label: __('Weld records'), icon: 'list', onClick: () => setRecordsOf(r) },
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        ...(r.welder_count === 0 ? [{ label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete joint :joint?', { joint: r.joint_no }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/weld-joints/${r.id}`, { preserveScroll: true }) }] : []),
    ];

    const reject = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/weld-joints/${rejecting.id}/vt-reject`, { reason }, { preserveScroll: true, onSuccess: () => setRejecting(null) });
    };

    return (
        <>
            <Head title={`${project.code} · ${__('Weld map')}`} />
            <ProjectHeader project={project} active="welds" />
            <ResourceTable
                endpoint={endpoint}
                title={__('Weld map')}
                breadcrumbs={[
                    { label: 'Shipbuilding', href: '/admin/shipbuilding' },
                    { label: 'Projects', href: '/admin/shipbuilding/projects' },
                    { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` },
                ]}
                subtitle={(
                    <span className="text-[12.5px] text-om-muted">
                        {unitFilter && <>{__(':code and everything under it.', { code: unitFilter.code })} <Link href={`/admin/shipbuilding/projects/${project.id}/welds`} className="text-om-ink underline">{__('All joints')}</Link> · </>}
                        <Link href="/admin/shipbuilding/weld-station" className="text-om-ink underline">{__('Weld station')}</Link>
                    </span>
                )}
                onCreate={drawer.create}
                createLabel={__('New joint')}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No joints yet. Import the weld list under Admin → Import, or add joints here.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/weld-joints' : `/admin/shipbuilding/projects/${project.id}/welds`}
                fields={fields}
                initial={initial}
                title={{ create: __('New joint'), edit: __('Edit joint') }}
            />
            <RecordsModal joint={recordsOf} onClose={() => setRecordsOf(null)} />
            <Modal open={rejecting !== null} onClose={() => setRejecting(null)} title={rejecting ? __('Reject :joint at VT', { joint: rejecting.joint_no }) : ''}>
                <form onSubmit={reject} className="space-y-3">
                    <p className="text-[13px] text-om-muted">{__('The joint goes to repair and a blocking weld-defect issue is raised on its work package.')}</p>
                    <label className="block text-[12.5px] text-om-muted">{__('Imperfection and location (ISO 6520-1)')}
                        <textarea value={reason} onChange={(e) => setReason(e.target.value)} rows={3} className="mt-1 block w-full rounded-om border border-om-line bg-om-bg px-3 py-2 text-[14px]" placeholder={__('e.g. 5011 undercut, 300–450 mm from the aft end')} autoFocus />
                    </label>
                    <div className="flex justify-end gap-2">
                        <Button variant="secondary" type="button" onClick={() => setRejecting(null)}>{__('Cancel')}</Button>
                        <Button variant="danger" type="submit" disabled={reason.trim() === ''}>{__('Reject and send to repair')}</Button>
                    </div>
                </form>
            </Modal>
        </>
    );
}

ProjectWelds.layout = (page) => <AppLayout>{page}</AppLayout>;
