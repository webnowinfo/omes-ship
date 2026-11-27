import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Button, Modal, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { CHECKLIST_ITEM_LABELS } from '../../../components/shipbuilding/labels';
import { apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

export const EQUIPMENT_STATUS_LABELS = {
    ordered: 'Ordered', received: 'Received', in_store: 'In store', issued: 'Issued', installed: 'Installed', aligned: 'Aligned', connected: 'Connected', commissioned: 'Commissioned',
};
const str = (v) => (v === null || v === undefined ? '' : String(v));
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content ?? '';

/**
 * The installation checklist: foundation before "installed", the alignment
 * values before "aligned", the connections before "connected".
 */
function Checklist({ equipment, onDone }) {
    const [values, setValues] = useState({});
    const list = equipment.install_checklist ?? {};
    const post = (item, data) => router.post(`/admin/shipbuilding/equipment/${equipment.id}/checklist`, { item, ...data }, { preserveScroll: true, onSuccess: onDone });

    return (
        <section>
            <h3 className="font-semibold text-om-ink mb-1">{__('Installation checklist')}</h3>
            <ul className="divide-y divide-om-line">
                {Object.entries(CHECKLIST_ITEM_LABELS).map(([item, label]) => {
                    const entry = list[item];
                    return (
                        <li key={item} className="py-1.5 flex flex-wrap items-center gap-2">
                            <span className={`w-36 ${entry ? 'text-om-done' : 'text-om-ink'}`}>{entry ? '✓ ' : ''}{__(label)}</span>
                            {entry ? (
                                <>
                                    <span className="flex-1 text-om-muted">{[entry.value, entry.by, entry.done_at?.slice(0, 10)].filter(Boolean).join(' · ')}</span>
                                    <Button size="sm" variant="secondary" onClick={() => post(item, { clear: true })}>{__('Clear')}</Button>
                                </>
                            ) : (
                                <form className="flex-1 flex gap-2" onSubmit={(e) => { e.preventDefault(); post(item, { value: values[item] || null }); }}>
                                    <input value={values[item] ?? ''} onChange={(e) => setValues({ ...values, [item]: e.target.value })} required={item === 'alignment'}
                                        placeholder={item === 'alignment' ? __('e.g. offset 0.03 mm, angularity 0.02 mm/100 mm') : __('Note (optional)')}
                                        className="flex-1 min-w-0 rounded-om border border-om-line bg-om-bg px-2 py-1 text-[13px]" />
                                    <Button size="sm" type="submit">{__('Confirm')}</Button>
                                </form>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

/** Documents and the preservation log of one piece of equipment; upload and record a preservation round. */
function DetailsModal({ equipment, onClose }) {
    const [data, setData] = useState(null);
    const [note, setNote] = useState('');
    const file = useRef(null);
    const toast = useToast();
    const load = () => equipment && apiGet(`/admin/shipbuilding/equipment/${equipment.id}/details`).then((r) => r.json()).then(setData);
    useEffect(() => { setData(null); load(); /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, [equipment]);

    const upload = async (e) => {
        const f = e.target.files?.[0];
        e.target.value = '';
        if (!f) return;
        const body = new FormData();
        body.append('file', f);
        const res = await fetch(`/admin/shipbuilding/equipment/${equipment.id}/documents`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body });
        const json = await res.json().catch(() => ({}));
        toast({ severity: res.ok ? 'success' : 'error', title: res.ok ? json.message : (json.errors?.file?.[0] ?? json.message) });
        load();
    };

    return (
        <Modal open={equipment !== null} onClose={onClose} title={equipment ? `${equipment.tag_no} · ${equipment.name}` : ''}>
            {!data ? <p className="text-[13px] text-om-muted">{__('Loading…')}</p> : (
                <div className="space-y-4 text-[13px]">
                    <section>
                        <div className="flex items-center justify-between mb-1">
                            <h3 className="font-semibold text-om-ink">{__('Vendor documents and certificates')}</h3>
                            <Button size="sm" variant="secondary" onClick={() => file.current?.click()}>{__('Upload')}</Button>
                            <input ref={file} type="file" className="hidden" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={upload} />
                        </div>
                        {data.documents.length === 0 && <p className="text-om-faint">{__('None yet.')}</p>}
                        <ul>{data.documents.map((d) => <li key={d.id}><a href={`/admin/shipbuilding/equipment/${equipment.id}/documents/${d.id}`} className="underline">{d.name}</a> <span className="text-om-faint">{d.uploaded_at}</span></li>)}</ul>
                    </section>
                    <Checklist equipment={equipment} onDone={onClose} />
                    {equipment.preservation_interval_days && (
                        <section>
                            <h3 className="font-semibold text-om-ink mb-1">{__('Preservation every :n days', { n: equipment.preservation_interval_days })}</h3>
                            {equipment.preservation_task && <p className="text-om-muted mb-1">{equipment.preservation_task}</p>}
                            <form className="flex gap-2 mb-2" onSubmit={(e) => { e.preventDefault(); router.post(`/admin/shipbuilding/equipment/${equipment.id}/preserve`, { note: note || null }, { preserveScroll: true, onSuccess: () => { setNote(''); onClose(); } }); }}>
                                <input value={note} onChange={(e) => setNote(e.target.value)} placeholder={__('Note (optional)')} className="flex-1 rounded-om border border-om-line bg-om-bg px-2 py-1 text-[13px]" />
                                <Button size="sm" type="submit">{__('Preserved today')}</Button>
                            </form>
                            <ul className="divide-y divide-om-line">{data.preservations.map((p) => <li key={p.id} className="py-1">{p.preserved_on} · {p.by ?? '—'}{p.note && ` · ${p.note}`}</li>)}</ul>
                        </section>
                    )}
                </div>
            )}
        </Modal>
    );
}

/** The project's equipment list, page by page, with status, location and preservation. */
export default function ProjectEquipment() {
    const { project, systems = [], zones = [], units = [], suppliers = [], materials = [], statuses = [], summary } = usePage().props;
    const drawer = useResourceDrawer();
    const [details, setDetails] = useState(null);
    const none = { value: '', label: '— None —' };

    const fields = [
        { name: 'tag_no', label: 'Tag no.', required: true, help: 'e.g. P-721-01' },
        { name: 'name', label: 'Name', required: true },
        { name: 'system_id', label: 'System', type: 'select', options: [none, ...systems.map((s) => ({ value: s.id, label: `${s.code} — ${s.name}` }))] },
        { name: 'zone_id', label: 'Zone', type: 'select', options: [none, ...zones.map((z) => ({ value: z.id, label: `${z.code}${z.name ? ` — ${z.name}` : ''}` }))] },
        { name: 'hull_unit_id', label: 'Installed in hull unit', type: 'select', options: [none, ...units.map((u) => ({ value: u.id, label: u.code }))] },
        { name: 'supplier_company_id', label: 'Supplier', type: 'select', options: [none, ...suppliers.map((c) => ({ value: c.id, label: c.name }))] },
        { name: 'material_id', label: 'Catalogue item', type: 'select', options: [none, ...materials.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}` }))] },
        { name: 'purchase_ref', label: 'Purchase order' },
        { name: 'serial_no', label: 'Serial no.' },
        { name: 'weight_kg', label: 'Weight (kg)', type: 'number', min: 0, step: 1 },
        { name: 'owner_supplied', label: 'Owner-furnished equipment', type: 'checkbox' },
        { name: 'status', label: 'Status', type: 'select', required: true, options: statuses.map((s) => ({ value: s, label: EQUIPMENT_STATUS_LABELS[s] ?? s })) },
        { name: 'preservation_interval_days', label: 'Preservation every (days)', type: 'number', min: 1, step: 1 },
        { name: 'preservation_task', label: 'Preservation task', help: 'e.g. Turn the shaft by hand, check the desiccant' },
    ];
    const initial = (r) => ({
        tag_no: str(r?.tag_no), name: str(r?.name), system_id: str(r?.system_id), zone_id: str(r?.zone_id), hull_unit_id: str(r?.hull_unit_id),
        supplier_company_id: str(r?.supplier_company_id), material_id: str(r?.material_id), purchase_ref: str(r?.purchase_ref), serial_no: str(r?.serial_no),
        weight_kg: str(r?.weight_kg), owner_supplied: r?.owner_supplied ?? false, status: str(r?.status ?? 'ordered'),
        preservation_interval_days: str(r?.preservation_interval_days), preservation_task: str(r?.preservation_task),
    });

    const columns = [
        { key: 'tag_no', label: __('Tag'), className: 'font-mono text-om-ink' },
        { key: 'name', label: __('Name') },
        { key: 'system_code', label: __('System'), className: 'font-mono', render: (r) => r.system_code ?? '—' },
        { key: 'zone_code', label: __('Zone'), className: 'font-mono', render: (r) => r.zone_code ?? '—' },
        { key: 'unit_code', label: __('Unit'), className: 'font-mono', render: (r) => r.unit_code ?? '—' },
        { key: 'supplier_name', label: __('Supplier'), render: (r) => (r.owner_supplied ? <span>{r.supplier_name ?? '—'} <span className="text-om-faint">· {__('owner')}</span></span> : (r.supplier_name ?? '—')) },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: EQUIPMENT_STATUS_LABELS[s] ?? s })), render: (r) => __(EQUIPMENT_STATUS_LABELS[r.status] ?? r.status) },
        {
            key: 'last_preserved_at', label: __('Preservation'), filter: 'date',
            render: (r) => (r.preservation_due_on ? <span className={r.preservation_overdue ? 'text-om-blocked font-medium' : 'text-om-muted'}>{r.preservation_overdue ? __('overdue since :date', { date: r.preservation_due_on }) : __('due :date', { date: r.preservation_due_on })}</span> : '—'),
        },
        { key: 'documents', label: __('Docs'), filter: false, sortable: false, render: (r) => r.documents || '—' },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Equipment')}`} />
            <ProjectHeader project={project} active="equipment" />
            <div className="grid grid-cols-3 gap-3 mb-4">
                <div className="bg-om-card border border-om-line rounded-om px-4 py-3"><div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__('Equipment')}</div><div className="text-[24px] font-semibold tabular-nums text-om-ink">{summary.total}</div></div>
                <div className="bg-om-card border border-om-line rounded-om px-4 py-3"><div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__('Installed')}</div><div className="text-[24px] font-semibold tabular-nums text-om-ink">{summary.installed}</div></div>
                <div className="bg-om-card border border-om-line rounded-om px-4 py-3"><div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__('Preservation overdue')}</div><div className={`text-[24px] font-semibold tabular-nums ${summary.preservation_overdue ? 'text-om-blocked' : 'text-om-ink'}`}>{summary.preservation_overdue}</div></div>
            </div>
            <ResourceTable
                endpoint={`/admin/shipbuilding/projects/${project.id}/equipment/rows`}
                title={__('Equipment')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }, { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` }]}
                onCreate={drawer.create}
                createLabel={__('New equipment')}
                columns={columns}
                actions={(r) => [
                    ...(r.status !== 'commissioned' ? [{ label: __('Next status'), icon: 'arrow-right', onClick: () => router.post(`/admin/shipbuilding/equipment/${r.id}/advance`, {}, { preserveScroll: true }) }] : []),
                    { label: __('Checklist, documents and preservation'), icon: 'folder-open', onClick: () => setDetails(r) },
                    { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
                    { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete equipment :tag?', { tag: r.tag_no }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/equipment/${r.id}`, { preserveScroll: true }) },
                ]}
                bodyMaxHeight="none"
                emptyText={__('No equipment yet. Import the equipment list under Admin → Import, or add it here.')}
            />
            <ResourceFormDrawer {...drawer.props} action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/equipment' : `/admin/shipbuilding/projects/${project.id}/equipment`} fields={fields} initial={initial} title={{ create: __('New equipment'), edit: __('Edit equipment') }} />
            <DetailsModal equipment={details} onClose={() => setDetails(null)} />
        </>
    );
}

ProjectEquipment.layout = (page) => <AppLayout>{page}</AppLayout>;
