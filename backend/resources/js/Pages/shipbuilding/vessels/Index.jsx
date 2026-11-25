import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

const initial = (r) => ({
    name: str(r?.name),
    hull_no: str(r?.hull_no),
    imo_no: str(r?.imo_no),
    vessel_type_id: str(r?.vessel_type_id),
    owner_company_id: str(r?.owner_company_id),
    class_society: str(r?.class_society),
    class_notation: str(r?.class_notation),
    flag: str(r?.flag),
    loa_m: str(r?.loa_m),
    beam_m: str(r?.beam_m),
    depth_m: str(r?.depth_m),
    design_draft_m: str(r?.design_draft_m),
    lightship_t: str(r?.lightship_t),
    dwt_t: str(r?.dwt_t),
    gt: str(r?.gt),
    built_by_us: r?.built_by_us ?? true,
    delivered_at: str(r?.delivered_at),
});

/**
 * The vessel register — the yard's newbuilds and ships in for repair. Served
 * page by page; main dimensions are kept for dock and berth fit checks later.
 */
export default function VesselsIndex() {
    const { vesselTypes = [], owners = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'hull_no', label: 'Hull no.' },
        { name: 'name', label: 'Name' },
        { name: 'imo_no', label: 'IMO no.' },
        { name: 'vessel_type_id', label: 'Vessel type', type: 'select', required: true, options: vesselTypes.map((t) => ({ value: t.id, label: t.name })) },
        { name: 'owner_company_id', label: 'Owner', type: 'select', options: [{ value: '', label: '— None —' }, ...owners.map((c) => ({ value: c.id, label: c.name }))] },
        { name: 'class_society', label: 'Class society' },
        { name: 'class_notation', label: 'Class notation' },
        { name: 'flag', label: 'Flag (country code)', maxLength: 2 },
        { name: 'loa_m', label: 'Length overall (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'beam_m', label: 'Beam (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'depth_m', label: 'Depth (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'design_draft_m', label: 'Design draft (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'lightship_t', label: 'Lightship (t)', type: 'number', min: 0, step: 0.01 },
        { name: 'dwt_t', label: 'Deadweight (t)', type: 'number', min: 0, step: 0.01 },
        { name: 'gt', label: 'Gross tonnage', type: 'number', min: 0, step: 1 },
        { name: 'built_by_us', label: 'Built by this yard', type: 'checkbox' },
        { name: 'delivered_at', label: 'Delivered on', type: 'date' },
    ];

    const columns = [
        { key: 'hull_no', label: __('Hull no.'), className: 'font-mono text-om-ink', render: (r) => r.hull_no ?? '—' },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink', render: (r) => r.name ?? '—' },
        { key: 'imo_no', label: __('IMO no.'), className: 'font-mono', render: (r) => r.imo_no ?? '—' },
        { key: 'type_name', label: __('Type'), filter: 'select', options: vesselTypes.map((t) => ({ value: t.name, label: t.name })) },
        { key: 'owner_name', label: __('Owner'), render: (r) => r.owner_name ?? '—' },
        { key: 'class_society', label: __('Class'), render: (r) => r.class_society ?? '—' },
        { key: 'flag', label: __('Flag'), render: (r) => r.flag ?? '—' },
        { key: 'loa_m', label: __('LOA (m)'), filter: 'number', render: (r) => r.loa_m ?? '—' },
        { key: 'dwt_t', label: __('DWT (t)'), filter: 'number', render: (r) => r.dwt_t ?? '—' },
        { key: 'projects_count', label: __('Projects'), filter: false, sortable: false },
        {
            key: 'built_by_us',
            label: __('Origin'),
            filter: 'select',
            options: [{ value: 'true', label: 'Our newbuild' }, { value: 'false', label: 'Visiting' }],
            render: (r) => __(r.built_by_us ? 'Our newbuild' : 'Visiting'),
        },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        { label: __('Projects'), icon: 'open', href: `/admin/shipbuilding/projects?vessel=${r.id}` },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete vessel ":name"?', { name: r.display_name }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/vessels/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Vessels')} />
            <ResourceTable
                endpoint="/admin/shipbuilding/vessels/rows"
                title={__('Vessels')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                onCreate={drawer.create}
                createLabel={__('Register vessel')}
                columns={columns}
                actions={actions}
                emptyText={__('No vessels registered yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/vessels"
                fields={fields}
                initial={initial}
                title={{ create: __('Register vessel'), edit: __('Edit vessel') }}
            />
        </>
    );
}

VesselsIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
