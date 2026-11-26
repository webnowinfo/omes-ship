import { Head, usePage } from '@inertiajs/react';
import { StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { NEST_STATUS_LABELS, NEST_STATUS_PILL, mm } from '../../../components/shipbuilding/labels';
import { nestFields, nestInitial } from '../nests/fields';
import { __ } from '../../../lib/i18n';

/** A project's cutting plans, page by page. A new nest opens on its own page to add the parts. */
export default function ProjectNests() {
    const props = usePage().props;
    const { project, statuses = [] } = props;
    const drawer = useResourceDrawer();

    const columns = [
        { key: 'nest_no', label: __('Nest'), className: 'font-mono text-om-ink' },
        { key: 'material_code', label: __('Plate material'), className: 'font-mono' },
        { key: 'plate_length_mm', label: __('Plate (mm)'), filter: 'number', render: (r) => `${mm(r.plate_length_mm)} × ${mm(r.plate_width_mm)}` },
        { key: 'piece_count', label: __('Pieces'), filter: false, sortable: false },
        { key: 'utilisation_pct', label: __('Utilisation'), filter: 'number', render: (r) => (r.utilisation_pct === null ? '—' : `${Number(r.utilisation_pct).toLocaleString()} %`) },
        { key: 'workstation_code', label: __('Machine'), render: (r) => r.workstation_code ?? '—' },
        { key: 'program_ref', label: __('CNC program'), render: (r) => r.program_ref ?? '—' },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: NEST_STATUS_LABELS[s] ?? s })), render: (r) => <StatusPill status={NEST_STATUS_PILL[r.status]} pulse={false} label={__(NEST_STATUS_LABELS[r.status] ?? r.status)} /> },
        { key: 'lot_number', label: __('Plate lot'), className: 'font-mono', render: (r) => r.lot_number ?? '—' },
        { key: 'heat_no', label: __('Heat'), className: 'font-mono', render: (r) => r.heat_no ?? '—' },
        { key: 'cut_at', label: __('Cut'), filter: 'date', render: (r) => (r.cut_at ? r.cut_at.slice(0, 10) : '—') },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Nests')}`} />
            <ProjectHeader project={project} active="nests" />
            <ResourceTable
                endpoint={`/admin/shipbuilding/projects/${project.id}/nests/rows`}
                title={__('Nests')}
                breadcrumbs={[
                    { label: 'Shipbuilding', href: '/admin/shipbuilding' },
                    { label: 'Projects', href: '/admin/shipbuilding/projects' },
                    { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` },
                ]}
                detailHref={(r) => `/admin/shipbuilding/nests/${r.id}`}
                onCreate={drawer.create}
                createLabel={__('New nest')}
                columns={columns}
                actions={(r) => [{ label: __('Open'), icon: 'open', href: `/admin/shipbuilding/nests/${r.id}` }]}
                bodyMaxHeight="none"
                emptyText={__('No nests yet. Import them from the nesting software under Admin → Import, or create one here.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action={`/admin/shipbuilding/projects/${project.id}/nests`}
                fields={nestFields(props)}
                initial={nestInitial}
                title={{ create: __('New nest'), edit: __('Edit nest') }}
            />
        </>
    );
}

ProjectNests.layout = (page) => <AppLayout>{page}</AppLayout>;
