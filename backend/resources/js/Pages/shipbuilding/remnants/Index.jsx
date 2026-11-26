import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { REMNANT_STATUS_LABELS, mm } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/**
 * The yard's offcuts. Each keeps the heat of its plate; filter length and
 * width with ">=" to find one big enough for the next nest.
 */
export default function Remnants() {
    const { warehouses = [], statuses = [], grades = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const columns = [
        { key: 'remnant_no', label: __('Remnant'), className: 'font-mono text-om-ink' },
        { key: 'grade', label: __('Grade'), filter: 'select', options: grades.map((g) => ({ value: g, label: g })), render: (r) => r.grade ?? r.material_code },
        { key: 'thickness_mm', label: __('t (mm)'), filter: 'number', render: (r) => mm(r.thickness_mm) },
        { key: 'length_mm', label: __('L (mm)'), filter: 'number', render: (r) => mm(r.length_mm) },
        { key: 'width_mm', label: __('B (mm)'), filter: 'number', render: (r) => mm(r.width_mm) },
        { key: 'area_m2', label: __('Area (m²)'), filter: 'number', render: (r) => Number(r.area_m2).toLocaleString() },
        { key: 'heat_no', label: __('Heat'), className: 'font-mono', render: (r) => r.heat_no ?? '—' },
        { key: 'lot_number', label: __('Plate lot'), className: 'font-mono' },
        {
            key: 'nest_no',
            label: __('From nest'),
            render: (r) => (r.nest_id ? <Link href={`/admin/shipbuilding/nests/${r.nest_id}`} className="underline">{r.project_code} · {r.nest_no}</Link> : '—'),
        },
        { key: 'warehouse_code', label: __('Location'), render: (r) => r.warehouse_code ?? '—' },
        {
            key: 'status',
            label: __('Status'),
            filter: 'select',
            options: statuses.map((s) => ({ value: s, label: REMNANT_STATUS_LABELS[s] ?? s })),
            render: (r) => (
                <span>
                    {__(REMNANT_STATUS_LABELS[r.status] ?? r.status)}
                    {r.used_in_nest_id && <> · <Link href={`/admin/shipbuilding/nests/${r.used_in_nest_id}`} className="underline">{r.used_in_nest_no}</Link></>}
                </span>
            ),
        },
        { key: 'created_at', label: __('Registered'), filter: 'date' },
    ];

    const actions = (r) => [
        { label: __('Print label'), icon: 'printer', onClick: () => window.open(`/admin/shipbuilding/remnants/labels?ids=${r.id}`, '_blank', 'noopener') },
        ...(r.status === 'available'
            ? [
                { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
                {
                    label: __('Mark scrapped'),
                    icon: 'trash-2',
                    confirm: { title: __('Scrap remnant :remnant?', { remnant: r.remnant_no }), confirmLabel: __('Mark scrapped') },
                    onClick: () => router.post(`/admin/shipbuilding/remnants/${r.id}/scrap`, {}, { preserveScroll: true }),
                },
            ]
            : []),
        ...(r.status !== 'used'
            ? [{
                label: __('Delete'),
                icon: 'delete',
                variant: 'danger',
                confirm: { title: __('Delete remnant :remnant?', { remnant: r.remnant_no }), body: __('Only for a remnant registered by mistake.'), confirmLabel: __('Delete') },
                onClick: () => router.delete(`/admin/shipbuilding/remnants/${r.id}`, { preserveScroll: true }),
            }]
            : []),
    ];

    return (
        <>
            <Head title={__('Remnants')} />
            <ResourceTable
                endpoint="/admin/shipbuilding/remnants/rows"
                title={__('Remnants')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('Offcuts keep the heat number of their plate. Filter length and width with >= to find one big enough, e.g. >=2000.')}</span>}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No remnants yet. They are registered at the cutting station after a nest is cut.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/remnants"
                fields={[
                    { name: 'length_mm', label: 'Length (mm)', type: 'number', required: true, min: 1, step: 1 },
                    { name: 'width_mm', label: 'Width (mm)', type: 'number', required: true, min: 1, step: 1 },
                    { name: 'warehouse_id', label: 'Storage location', type: 'select', options: [{ value: '', label: '— None —' }, ...warehouses.map((w) => ({ value: w.id, label: `${w.code} — ${w.name}` }))] },
                ]}
                initial={(r) => ({ length_mm: str(r?.length_mm), width_mm: str(r?.width_mm), warehouse_id: str(r?.warehouse_id) })}
                title={{ create: __('Edit remnant'), edit: __('Edit remnant') }}
            />
        </>
    );
}

Remnants.layout = (page) => <AppLayout>{page}</AppLayout>;
