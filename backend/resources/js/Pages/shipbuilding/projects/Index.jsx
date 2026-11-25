import { Head, Link, router, usePage } from '@inertiajs/react';
import { StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';
import { projectFields, projectInitial, STATUS_LABELS, STATUS_PILL, TYPE_LABELS } from './fields';

/** Newbuild, repair and conversion projects, served page by page. */
export default function ProjectsIndex() {
    const props = usePage().props;
    const { statuses = [], types = [], vessels = [], defaultCurrency, vesselFilter = null } = props;
    const drawer = useResourceDrawer();

    const filteredVessel = vesselFilter ? vessels.find((v) => v.id === vesselFilter) : null;
    const endpoint = vesselFilter
        ? `/admin/shipbuilding/projects/rows?filters[vessel_id][eq]=${vesselFilter}`
        : '/admin/shipbuilding/projects/rows';

    const money = (r) => (r.contract_value == null
        ? '—'
        : `${Number(r.contract_value).toLocaleString(undefined, { maximumFractionDigits: 0 })} ${r.currency ?? ''}`.trim());

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-ink', link: true },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink' },
        { key: 'type', label: __('Type'), filter: 'select', options: types.map((t) => ({ value: t, label: TYPE_LABELS[t] ?? t })), render: (r) => __(TYPE_LABELS[r.type] ?? r.type) },
        { key: 'vessel', label: __('Vessel') },
        { key: 'customer_name', label: __('Customer'), render: (r) => r.customer_name ?? '—' },
        { key: 'series_code', label: __('Series'), render: (r) => r.series_code ?? '—' },
        { key: 'planned_start_date', label: __('Planned start'), filter: 'date' },
        { key: 'planned_end_date', label: __('Planned end'), filter: 'date' },
        { key: 'contract_value', label: __('Contract value'), filter: 'number', render: money },
        {
            key: 'status',
            label: __('Status'),
            filter: 'select',
            options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })),
            render: (r) => <StatusPill status={STATUS_PILL[r.status]} pulse={false} label={__(STATUS_LABELS[r.status] ?? r.status)} />,
        },
    ];

    const actions = (r) => [
        { label: __('Open'), icon: 'open', href: `/admin/shipbuilding/projects/${r.id}` },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete project ":name"?', { name: r.code }), body: __('Its milestones are deleted with it. Both can be restored from the trash.'), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/projects/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Projects')} />
            <ResourceTable
                endpoint={endpoint}
                title={__('Projects')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={filteredVessel && (
                    <span className="text-[12.5px] text-om-muted">
                        {__('Showing :name only.', { name: filteredVessel.name })}{' '}
                        <Link href="/admin/shipbuilding/projects" className="text-om-ink underline">{__('Show all projects')}</Link>
                    </span>
                )}
                onCreate={drawer.create}
                createLabel={__('New project')}
                columns={columns}
                actions={actions}
                detailHref={(r) => `/admin/shipbuilding/projects/${r.id}`}
                emptyText={__('No projects yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/projects"
                fields={projectFields(props)}
                initial={(r) => projectInitial(r, { defaultCurrency, vesselId: vesselFilter })}
                title={{ create: __('New project'), edit: __('Edit project') }}
            />
        </>
    );
}

ProjectsIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
