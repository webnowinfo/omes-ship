import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import { PART_STATUS_LABELS, mm } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const FILTER_STATUSES = ['planned', 'nested', 'cut', 'formed', 'fitted'];

/**
 * The plate-forming station's queue: parts that need rolling or pressing,
 * oldest cut first.
 */
export default function Forming() {
    const { projects = [] } = usePage().props;

    const columns = [
        { key: 'part_no', label: __('Part no.'), className: 'font-mono text-om-ink' },
        { key: 'project_code', label: __('Project'), filter: 'select', options: projects.map((p) => ({ value: p.code, label: p.code })) },
        { key: 'unit_code', label: __('Unit'), className: 'font-mono' },
        { key: 'drawing_no', label: __('Drawing'), render: (r) => (r.drawing_no ? `${r.drawing_no}${r.drawing_revision ? ` rev ${r.drawing_revision}` : ''}` : '—') },
        { key: 'material_code', label: __('Material'), render: (r) => r.material_code ?? '—' },
        { key: 'thickness_mm', label: __('t (mm)'), filter: 'number', render: (r) => mm(r.thickness_mm) },
        { key: 'length_mm', label: __('Size (mm)'), filter: false, render: (r) => `${mm(r.length_mm)} × ${mm(r.width_mm)}` },
        { key: 'heat_no', label: __('Heat'), className: 'font-mono', render: (r) => r.heat_no ?? '—' },
        { key: 'status', label: __('Status'), filter: 'select', options: FILTER_STATUSES.map((s) => ({ value: s, label: PART_STATUS_LABELS[s] })), render: (r) => __(PART_STATUS_LABELS[r.status] ?? r.status) },
        { key: 'cut_at', label: __('Cut'), filter: 'date', render: (r) => r.cut_at ?? '—' },
    ];

    const actions = (r) => (r.status === 'cut'
        ? [{ label: __('Mark formed'), icon: 'check', onClick: () => router.post(`/admin/shipbuilding/parts/${r.id}/formed`, {}, { preserveScroll: true }) }]
        : []);

    return (
        <>
            <Head title={__('Forming')} />
            <ResourceTable
                endpoint="/admin/shipbuilding/forming/rows"
                title={__('Forming')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('Curved shell plates and bent profiles to roll or press before assembly. Filter the status on Cut to see what is waiting.')}</span>}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No parts need forming.')}
            />
        </>
    );
}

Forming.layout = (page) => <AppLayout>{page}</AppLayout>;
