import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable, { ActiveBadge } from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { FACILITY_KIND_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

const initial = (r) => ({
    code: str(r?.code),
    name: str(r?.name),
    kind: r?.kind ?? 'building_berth',
    max_length_m: str(r?.max_length_m),
    max_beam_m: str(r?.max_beam_m),
    max_draft_m: str(r?.max_draft_m),
    lift_capacity_t: str(r?.lift_capacity_t),
    floor_area_m2: str(r?.floor_area_m2),
    line_id: str(r?.line_id),
    is_active: r?.is_active ?? true,
});

/** What a booking is checked against, per kind — shown under the limits. */
const limits = (r) => [
    r.max_length_m && `L ≤ ${Number(r.max_length_m)} m`,
    r.max_beam_m && `B ≤ ${Number(r.max_beam_m)} m`,
    r.max_draft_m && `T ≤ ${Number(r.max_draft_m)} m`,
    r.lift_capacity_t && `${Number(r.lift_capacity_t)} t`,
    r.floor_area_m2 && `${Number(r.floor_area_m2).toLocaleString()} m²`,
].filter(Boolean).join(' · ') || '—';

/** The yard's docks, berths, quays, assembly areas and cranes. */
export default function FacilitiesIndex() {
    const { facilities = [], kinds = [], lines = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'code', label: 'Code', required: true },
        { name: 'name', label: 'Name', required: true },
        { name: 'kind', label: 'Kind', type: 'select', required: true, options: kinds.map((k) => ({ value: k, label: FACILITY_KIND_LABELS[k] ?? k })) },
        { name: 'max_length_m', label: 'Max. vessel length (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'max_beam_m', label: 'Max. vessel beam (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'max_draft_m', label: 'Max. draft (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'lift_capacity_t', label: 'Lifting capacity (t)', type: 'number', min: 0, step: 0.1 },
        { name: 'floor_area_m2', label: 'Floor area (m²) — assembly areas', type: 'number', min: 0, step: 1 },
        { name: 'line_id', label: 'Production line', type: 'select', options: [{ value: '', label: '— None —' }, ...lines.map((l) => ({ value: l.id, label: l.name }))] },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ];

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-ink' },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink' },
        { key: 'kind', label: __('Kind'), value: (r) => __(FACILITY_KIND_LABELS[r.kind] ?? r.kind) },
        { key: 'limits', label: __('Limits'), filter: false, sortable: false, value: limits, render: limits },
        { key: 'upcoming_bookings', label: __('Upcoming bookings') },
        { key: 'is_active', label: __('Status'), value: (r) => __(r.is_active ? 'Active' : 'Inactive'), render: (r) => <ActiveBadge active={r.is_active} /> },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        {
            label: r.is_active ? __('Deactivate') : __('Activate'),
            icon: r.is_active ? 'deactivate' : 'activate',
            onClick: () => router.post(`/admin/shipbuilding/facilities/${r.id}/toggle-active`, {}, { preserveScroll: true }),
        },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete facility ":name"?', { name: r.code }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/facilities/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Facilities')} />
            <ResourceTable
                rows={facilities}
                title={__('Facilities')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                onCreate={drawer.create}
                createLabel={__('New facility')}
                columns={columns}
                actions={actions}
                orderBy="code"
                emptyText={__('No facilities yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/facilities"
                fields={fields}
                initial={initial}
                title={{ create: __('New facility'), edit: __('Edit facility') }}
            />
        </>
    );
}

FacilitiesIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
