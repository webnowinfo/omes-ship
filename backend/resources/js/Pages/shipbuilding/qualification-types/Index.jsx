import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable, { ActiveBadge } from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

export const CATEGORY_LABELS = {
    welding: 'Welding',
    ndt: 'NDT',
    lifting: 'Lifting',
    safety: 'Safety',
    other: 'Other',
};

const initial = (r) => ({
    code: r?.code ?? '',
    name: r?.name ?? '',
    category: r?.category ?? 'other',
    default_validity_months: r?.default_validity_months ?? '',
    warning_days: r?.warning_days ?? 30,
    requires_document: r?.requires_document ?? false,
    is_active: r?.is_active ?? true,
});

/** What workers can be certified for — a small dictionary, delivered whole. */
export default function QualificationTypesIndex() {
    const { types = [], categories = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'code', label: 'Code', required: true },
        { name: 'name', label: 'Name', required: true },
        {
            name: 'category',
            label: 'Category',
            type: 'select',
            required: true,
            options: categories.map((c) => ({ value: c, label: CATEGORY_LABELS[c] ?? c })),
        },
        { name: 'default_validity_months', label: 'Default validity (months)', type: 'number', min: 1, max: 240 },
        { name: 'warning_days', label: 'Warn days before expiry', type: 'number', required: true, min: 0, max: 365 },
        { name: 'requires_document', label: 'Certificate scan required', type: 'checkbox' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ];

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-muted' },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink' },
        { key: 'category', label: __('Category'), value: (r) => __(CATEGORY_LABELS[r.category] ?? r.category) },
        { key: 'default_validity_months', label: __('Validity (months)'), render: (r) => r.default_validity_months ?? '—' },
        { key: 'warning_days', label: __('Warn (days)') },
        { key: 'requires_document', label: __('Scan required'), value: (r) => __(r.requires_document ? 'Yes' : 'No') },
        { key: 'qualifications_count', label: __('Holders') },
        { key: 'is_active', label: __('Status'), value: (r) => __(r.is_active ? 'Active' : 'Inactive'), render: (r) => <ActiveBadge active={r.is_active} /> },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        {
            label: r.is_active ? __('Deactivate') : __('Activate'),
            icon: r.is_active ? 'deactivate' : 'activate',
            onClick: () => router.post(`/admin/shipbuilding/qualification-types/${r.id}/toggle-active`, {}, { preserveScroll: true }),
        },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete qualification type ":name"?', { name: r.name }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/qualification-types/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Qualification types')} />
            <ResourceTable
                rows={types}
                title={__('Qualification types')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                onCreate={drawer.create}
                createLabel={__('New qualification type')}
                columns={columns}
                actions={actions}
                emptyText={__('No qualification types yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/qualification-types"
                fields={fields}
                initial={initial}
                title={{ create: __('New qualification type'), edit: __('Edit qualification type') }}
            />
        </>
    );
}

QualificationTypesIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
