import { Head, usePage } from '@inertiajs/react';
import { StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { workPackageFields, workPackageInitial } from '../../../components/shipbuilding/workPackageForm';
import { DISCIPLINE_LABELS, ORDER_STATUS_LABELS, ORDER_STATUS_PILL, STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

function SummaryChip({ label, value, tone = 'text-om-ink' }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-2.5">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className={`text-[17px] font-semibold ${tone}`}>{value}</div>
        </div>
    );
}

/** Float in days, or "critical"; a conflict means the plan starts too early. */
function FloatCell({ cpm }) {
    if (!cpm) return <span className="text-om-faint">—</span>;
    return (
        <span>
            {cpm.critical
                ? <span className="text-om-blocked font-medium">{__('critical')}</span>
                : <span className="text-om-muted">{__(':days d float', { days: cpm.float_days })}</span>}
            {cpm.conflict_days > 0 && (
                <span className="ml-1.5 text-om-pending" title={__('Planned to start before its predecessors allow')}>
                    {__(':days d too early', { days: cpm.conflict_days })}
                </span>
            )}
        </span>
    );
}

/** A project's work packages, page by page, with float from the critical path. */
export default function ProjectWorkPackages() {
    const props = usePage().props;
    const { project, summary, stages = [], disciplines = [] } = props;
    const drawer = useResourceDrawer();

    const columns = [
        { key: 'order_no', label: __('Code'), className: 'font-mono text-om-ink', link: true },
        { key: 'description', label: __('Description'), render: (r) => r.description ?? '—' },
        { key: 'stage', label: __('Stage'), filter: 'select', options: stages.map((s) => ({ value: s, label: STAGE_LABELS[s] ?? s })), render: (r) => __(STAGE_LABELS[r.stage] ?? r.stage) },
        { key: 'discipline', label: __('Discipline'), filter: 'select', options: disciplines.map((d) => ({ value: d, label: DISCIPLINE_LABELS[d] ?? d })), render: (r) => __(DISCIPLINE_LABELS[r.discipline] ?? r.discipline) },
        { key: 'line_name', label: __('Shop / line') },
        { key: 'planned_start_at', label: __('Planned start'), filter: 'date' },
        { key: 'planned_end_at', label: __('Planned end'), filter: 'date' },
        { key: 'budget_hours', label: __('Budget (h)'), filter: 'number', render: (r) => Number(r.budget_hours).toLocaleString() },
        { key: 'booked_hours', label: __('Booked (h)'), filter: false, sortable: false, render: (r) => <span className={Number(r.booked_hours) > Number(r.budget_hours) && Number(r.budget_hours) > 0 ? 'text-om-blocked' : ''}>{Number(r.booked_hours).toLocaleString()}</span> },
        { key: 'progress_pct', label: __('Progress'), filter: 'number', render: (r) => `${Math.round(Number(r.progress_pct))} %` },
        {
            key: 'critical',
            label: __('Float'),
            sortable: false,
            filter: 'select',
            options: [{ value: 'true', label: 'Critical' }, { value: 'false', label: 'Has float' }],
            render: (r) => <FloatCell cpm={r.cpm} />,
        },
        {
            key: 'order_status',
            label: __('Status'),
            filter: 'select',
            options: Object.keys(ORDER_STATUS_LABELS).map((s) => ({ value: s, label: ORDER_STATUS_LABELS[s] })),
            render: (r) => <StatusPill status={ORDER_STATUS_PILL[r.order_status] ?? 'pending'} pulse={false} label={__(ORDER_STATUS_LABELS[r.order_status] ?? r.order_status)} />,
        },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Work packages')}`} />
            <ProjectHeader project={project} active="work-packages" />

            <div className="flex flex-wrap gap-3 mb-4">
                <SummaryChip label={__('Work packages')} value={summary.count} />
                <SummaryChip label={__('Critical')} value={summary.critical} tone={summary.critical ? 'text-om-blocked' : 'text-om-ink'} />
                <SummaryChip label={__('Planned too early')} value={summary.conflicts} tone={summary.conflicts ? 'text-om-pending' : 'text-om-ink'} />
                <SummaryChip label={__('Finish by logic')} value={summary.finish ?? '—'} />
                {summary.cyclic && <SummaryChip label={__('Dependencies')} value={__('contain a loop')} tone="text-om-blocked" />}
            </div>

            <ResourceTable
                endpoint={`/admin/shipbuilding/projects/${project.id}/work-packages/rows`}
                title={__('Work packages')}
                breadcrumbs={[
                    { label: 'Shipbuilding', href: '/admin/shipbuilding' },
                    { label: 'Projects', href: '/admin/shipbuilding/projects' },
                    { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` },
                ]}
                onCreate={drawer.create}
                createLabel={__('New work package')}
                columns={columns}
                detailHref={(r) => `/admin/shipbuilding/work-packages/${r.id}`}
                actions={(r) => [{ label: __('Open'), icon: 'open', href: `/admin/shipbuilding/work-packages/${r.id}` }]}
                bodyMaxHeight="none"
                emptyText={__('No work packages yet.')}
            />

            <ResourceFormDrawer
                {...drawer.props}
                action={`/admin/shipbuilding/projects/${project.id}/work-packages`}
                fields={(mode) => workPackageFields(mode, props)}
                initial={workPackageInitial}
                title={{ create: __('New work package'), edit: __('Edit work package') }}
            />
        </>
    );
}

ProjectWorkPackages.layout = (page) => <AppLayout>{page}</AppLayout>;
