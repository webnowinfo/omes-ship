import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { DISCIPLINE_LABELS, STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/** Inspection and test plans per stage and discipline; a work package follows the plan of its stage and discipline. */
export default function ItpTemplates() {
    const { rows = [], stages = [], disciplines = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'code', label: 'Code', required: true, help: 'e.g. ITP-HULL-BLOCK' },
        { name: 'name', label: 'Name', required: true },
        { name: 'stage', label: 'Stage', type: 'select', required: true, options: stages.map((s) => ({ value: s, label: STAGE_LABELS[s] ?? s })) },
        { name: 'discipline', label: 'Discipline', type: 'select', required: true, options: disciplines.map((d) => ({ value: d, label: DISCIPLINE_LABELS[d] ?? d })) },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ];

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-ink' },
        { key: 'name', label: __('Name') },
        { key: 'stage', label: __('Stage'), render: (r) => __(STAGE_LABELS[r.stage] ?? r.stage) },
        { key: 'discipline', label: __('Discipline'), render: (r) => __(DISCIPLINE_LABELS[r.discipline] ?? r.discipline) },
        { key: 'items_count', label: __('Items'), filter: false },
        { key: 'holds', label: __('Hold points'), filter: false },
        { key: 'is_active', label: __('Active'), render: (r) => (r.is_active ? __('Yes') : __('No')) },
    ];

    return (
        <>
            <Head title={__('Inspection and test plans')} />
            <ResourceTable
                rows={rows}
                title={__('Inspection and test plans')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                detailHref={(r) => `/admin/shipbuilding/itp-templates/${r.id}`}
                onCreate={drawer.create}
                createLabel={__('New ITP')}
                columns={columns}
                actions={(r) => [
                    { label: __('Open'), icon: 'open', href: `/admin/shipbuilding/itp-templates/${r.id}` },
                    { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
                    { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete ITP :code?', { code: r.code }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/itp-templates/${r.id}`) },
                ]}
                bodyMaxHeight="none"
                emptyText={__('No inspection and test plans yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/itp-templates"
                fields={fields}
                initial={(r) => ({ code: str(r?.code), name: str(r?.name), stage: str(r?.stage ?? 'block_assembly'), discipline: str(r?.discipline ?? 'hull'), is_active: r?.is_active ?? true })}
                title={{ create: __('New ITP'), edit: __('Edit ITP') }}
            />
        </>
    );
}

ItpTemplates.layout = (page) => <AppLayout>{page}</AppLayout>;
