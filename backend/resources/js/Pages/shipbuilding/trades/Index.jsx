import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable, { ActiveBadge } from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

const FIELDS = [
    { name: 'code', label: 'Code', required: true },
    { name: 'name', label: 'Name', required: true },
    { name: 'is_active', label: 'Active', type: 'checkbox' },
];

const initial = (r) => ({ code: r?.code ?? '', name: r?.name ?? '', is_active: r?.is_active ?? true });

/** Shipyard trades — a small dictionary, delivered whole as a prop. */
export default function TradesIndex() {
    const { trades = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-muted' },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink' },
        { key: 'profiles_count', label: __('Workers') },
        { key: 'is_active', label: __('Status'), value: (r) => __(r.is_active ? 'Active' : 'Inactive'), render: (r) => <ActiveBadge active={r.is_active} /> },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        {
            label: r.is_active ? __('Deactivate') : __('Activate'),
            icon: r.is_active ? 'deactivate' : 'activate',
            onClick: () => router.post(`/admin/shipbuilding/trades/${r.id}/toggle-active`, {}, { preserveScroll: true }),
        },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete trade ":name"?', { name: r.name }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/trades/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Trades')} />
            <ResourceTable
                rows={trades}
                title={__('Trades')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                onCreate={drawer.create}
                createLabel={__('New trade')}
                columns={columns}
                actions={actions}
                emptyText={__('No trades yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/trades"
                fields={FIELDS}
                initial={initial}
                title={{ create: __('New trade'), edit: __('Edit trade') }}
            />
        </>
    );
}

TradesIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
