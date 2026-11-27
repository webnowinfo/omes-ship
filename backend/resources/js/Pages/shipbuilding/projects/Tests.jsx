import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { TEST_STAGE_LABELS, TEST_STATUS_LABELS, TEST_STATUS_TONE } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

/** The project's system tests: what is planned, ready, running and done, and what still blocks readiness. */
export default function ProjectTests() {
    const { project, rows = [], systems = [], procedures = [], stages = [], statuses = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'system_id', label: 'System', type: 'select', required: true, options: systems.map((s) => ({ value: s.id, label: `${s.code} — ${s.name}` })) },
        {
            name: 'test_procedure_id', label: 'Procedure', type: 'select', required: true,
            options: procedures.map((p) => ({ value: p.id, label: `${p.code} rev ${p.revision} — ${p.title}${p.items_count ? '' : ` (${__('no items')})`}` })),
        },
        { name: 'planned_at', label: 'Planned for', type: 'datetime' },
    ];

    const columns = [
        { key: 'test_no', label: __('Test'), className: 'font-mono text-om-ink' },
        { key: 'system', label: __('System'), render: (r) => r.system ?? '—' },
        { key: 'title', label: __('Procedure'), render: (r) => <span>{r.title} <span className="text-om-faint font-mono">{r.procedure_code} rev {r.procedure_revision}</span></span> },
        { key: 'stage', label: __('Stage'), filter: 'select', options: stages.map((s) => ({ value: s, label: TEST_STAGE_LABELS[s] ?? s })), render: (r) => __(TEST_STAGE_LABELS[r.stage] ?? r.stage) },
        { key: 'planned_at', label: __('Planned'), render: (r) => r.planned_at ?? '—' },
        { key: 'progress', label: __('Results'), filter: false, sortable: false, className: 'tabular-nums' },
        {
            key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: TEST_STATUS_LABELS[s] ?? s })),
            render: (r) => (
                <span className={TEST_STATUS_TONE[r.status] ?? ''}>
                    {__(TEST_STATUS_LABELS[r.status] ?? r.status)}
                    {r.missing > 0 && <span className="ml-1 text-om-pending">· {__(':n outstanding', { n: r.missing })}</span>}
                    {r.missing === 0 && <span className="ml-1 text-om-running">· {__('can be made ready')}</span>}
                </span>
            ),
        },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Tests')}`} />
            <ProjectHeader project={project} active="tests" />
            <ResourceTable
                rows={rows}
                title={__('System tests')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }, { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` }]}
                detailHref={(r) => `/admin/shipbuilding/tests/${r.id}`}
                onCreate={drawer.create}
                createLabel={__('Plan a test')}
                columns={columns}
                actions={(r) => (['planned', 'ready'].includes(r.status)
                    ? [{ label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete test :test?', { test: r.test_no }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/tests/${r.id}`, { preserveScroll: true }) }]
                    : [])}
                emptyText={__('No tests planned yet. Plan one per system from a test procedure.')}
            />
            <ResourceFormDrawer {...drawer.props} action={`/admin/shipbuilding/projects/${project.id}/tests`} fields={fields} initial={() => ({ system_id: '', test_procedure_id: '', planned_at: '' })} title={{ create: __('Plan a test'), edit: __('Plan a test') }} />
        </>
    );
}

ProjectTests.layout = (page) => <AppLayout>{page}</AppLayout>;
