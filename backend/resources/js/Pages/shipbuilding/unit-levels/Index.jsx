import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

const FIELDS = [
    { name: 'code', label: 'Code', required: true },
    { name: 'name', label: 'Name', required: true },
    { name: 'depth', label: 'Depth (0 = hull)', type: 'number', required: true, min: 0, max: 20, step: 1 },
    { name: 'is_erection_unit', label: 'Lifted into the dock or berth (erection unit)', type: 'checkbox' },
];

const initial = (r) => ({ code: r?.code ?? '', name: r?.name ?? '', depth: String(r?.depth ?? 0), is_erection_unit: r?.is_erection_unit ?? false });

/** The levels of the hull breakdown, in the yard's own words. */
export default function UnitLevelsIndex() {
    const { levels = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const columns = [
        { key: 'depth', label: __('Depth') },
        { key: 'code', label: __('Code'), className: 'font-mono text-om-ink' },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink' },
        { key: 'is_erection_unit', label: __('Erection unit'), value: (r) => __(r.is_erection_unit ? 'Yes' : 'No') },
        { key: 'units_count', label: __('Units') },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete level ":name"?', { name: r.name }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/unit-levels/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Hull breakdown levels')} />
            <ResourceTable
                rows={levels}
                title={__('Hull breakdown levels')}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('Levels can be skipped: a tug may go straight from hull to panels.')}</span>}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                onCreate={drawer.create}
                createLabel={__('New level')}
                columns={columns}
                actions={actions}
                orderBy="depth"
                emptyText={__('No levels yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/unit-levels"
                fields={FIELDS}
                initial={initial}
                title={{ create: __('New level'), edit: __('Edit level') }}
            />
        </>
    );
}

UnitLevelsIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
