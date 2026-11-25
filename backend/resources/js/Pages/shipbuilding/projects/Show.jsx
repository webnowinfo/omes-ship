import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';
import { projectFields, projectInitial, STATUS_LABELS, STATUS_PILL, TYPE_LABELS } from './fields';

const MILESTONE_LABELS = {
    contract: 'Contract signing',
    steel_cutting: 'Steel cutting',
    keel_laying: 'Keel laying',
    launching: 'Launching',
    sea_trials: 'Sea trials',
    delivery: 'Delivery',
    custom: 'Custom',
};

const str = (v) => (v === null || v === undefined ? '' : String(v));

function Fact({ label, children }) {
    return (
        <div>
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[13.5px] text-om-ink">{children || '—'}</div>
        </div>
    );
}

/** "+12 d late", "3 d early", "on plan" — against actual, else forecast. */
function Slip({ days }) {
    if (days === null || days === undefined) return <span className="text-om-faint">—</span>;
    if (days === 0) return <span className="text-om-running">{__('on plan')}</span>;
    return days > 0
        ? <span className="text-om-blocked">{__('+:days d late', { days })}</span>
        : <span className="text-om-running">{__(':days d early', { days: -days })}</span>;
}

/** One project: its facts, and its milestones with slip against plan. */
export default function ProjectShow() {
    const props = usePage().props;
    const { project, milestones = [], milestoneTypes = [] } = props;
    const projectDrawer = useResourceDrawer();
    const milestoneDrawer = useResourceDrawer();

    const paymentTotal = milestones.reduce((sum, m) => sum + Number(m.payment_pct ?? 0), 0);
    const money = project.contract_value == null
        ? null
        : `${Number(project.contract_value).toLocaleString(undefined, { maximumFractionDigits: 0 })} ${project.currency ?? ''}`.trim();

    const milestoneFields = [
        { name: 'type', label: 'Milestone', type: 'select', required: true, options: milestoneTypes.map((t) => ({ value: t, label: MILESTONE_LABELS[t] ?? t })) },
        { name: 'name', label: 'Name (blank: standard name)' },
        { name: 'planned_date', label: 'Planned', type: 'date' },
        { name: 'forecast_date', label: 'Forecast', type: 'date' },
        { name: 'actual_date', label: 'Actual', type: 'date' },
        { name: 'is_contractual', label: 'Contractual date', type: 'checkbox' },
        { name: 'payment_pct', label: 'Payment share (%)', type: 'number', min: 0, max: 100, step: 0.01 },
        { name: 'invoiced_at', label: 'Invoiced on', type: 'date' },
        { name: 'sort_order', label: 'Order', type: 'number', min: 0, step: 1 },
    ];

    const milestoneInitial = (r) => ({
        type: r?.type ?? 'custom',
        name: str(r?.name),
        planned_date: str(r?.planned_date),
        forecast_date: str(r?.forecast_date),
        actual_date: str(r?.actual_date),
        is_contractual: r?.is_contractual ?? false,
        payment_pct: str(r?.payment_pct),
        invoiced_at: str(r?.invoiced_at),
        sort_order: str(r?.sort_order),
    });

    const columns = [
        { key: 'name', label: __('Milestone'), className: 'font-medium text-om-ink', render: (r) => <span>{r.name}{r.is_contractual && <span className="ml-1.5 text-[11px] text-om-pending">{__('contractual')}</span>}</span> },
        { key: 'planned_date', label: __('Planned'), filter: 'date', render: (r) => r.planned_date ?? '—' },
        { key: 'forecast_date', label: __('Forecast'), filter: 'date', render: (r) => r.forecast_date ?? '—' },
        { key: 'actual_date', label: __('Actual'), filter: 'date', render: (r) => r.actual_date ?? '—' },
        { key: 'slip_days', label: __('Against plan'), filter: false, render: (r) => <Slip days={r.slip_days} /> },
        { key: 'payment_pct', label: __('Payment'), filter: false, render: (r) => (r.payment_pct == null ? '—' : `${Number(r.payment_pct)} %`) },
        { key: 'invoiced_at', label: __('Invoiced'), filter: false, render: (r) => r.invoiced_at ?? (r.payment_pct ? __('not yet') : '—') },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => milestoneDrawer.edit(r) },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete milestone ":name"?', { name: r.name }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/projects/${project.id}/milestones/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={project.code} />

            <div className="bg-om-card border border-om-line rounded-om p-5 mb-4">
                <div className="flex items-start justify-between gap-4 mb-4">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-[22px] font-semibold tracking-[-0.02em] text-om-ink">{project.code}</h1>
                            <StatusPill status={STATUS_PILL[project.status]} pulse={false} label={__(STATUS_LABELS[project.status] ?? project.status)} />
                        </div>
                        <p className="text-om-muted text-[13.5px]">{project.name}</p>
                    </div>
                    <Button variant="secondary" leftIcon={<Icon name="square-pen" size={14} />} onClick={() => projectDrawer.edit(project)}>
                        {__('Edit project')}
                    </Button>
                </div>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <Fact label={__('Type')}>{__(TYPE_LABELS[project.type] ?? project.type)}</Fact>
                    <Fact label={__('Vessel')}>{project.vessel}{project.vessel_type ? ` · ${project.vessel_type}` : ''}</Fact>
                    <Fact label={__('Customer')}>{project.customer_name}</Fact>
                    <Fact label={__('Series')}>{project.series_code}</Fact>
                    <Fact label={__('Contract signed on')}>{project.contract_signed_at}</Fact>
                    <Fact label={__('Planned')}>{project.planned_start_date} → {project.planned_end_date}</Fact>
                    <Fact label={__('Budget (man-hours)')}>{project.budget_hours ? Number(project.budget_hours).toLocaleString() : null}</Fact>
                    <Fact label={__('Contract value')}>{money}</Fact>
                    <Fact label={__('Project manager')}>{project.project_manager_name}</Fact>
                    <Fact label={__('Payment shares planned')}>{milestones.length ? `${paymentTotal} %` : null}</Fact>
                </div>
                {project.notes && <p className="mt-4 text-[13px] text-om-muted whitespace-pre-line">{project.notes}</p>}
            </div>

            <ResourceTable
                rows={milestones}
                title={__('Milestones')}
                breadcrumbs={[
                    { label: 'Shipbuilding', href: '/admin/shipbuilding' },
                    { label: 'Projects', href: '/admin/shipbuilding/projects' },
                    { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` },
                ]}
                onCreate={milestoneDrawer.create}
                createLabel={__('Add milestone')}
                toolbarActions={(
                    <Button
                        variant="secondary"
                        className="py-[9px]!"
                        onClick={() => router.post(`/admin/shipbuilding/projects/${project.id}/milestones/standard`, {}, { preserveScroll: true })}
                    >
                        {__('Add standard milestones')}
                    </Button>
                )}
                columns={columns}
                actions={actions}
                orderBy="sort_order"
                enableSelection={false}
                bodyMaxHeight="none"
                emptyText={__('No milestones yet. "Add standard milestones" creates the usual newbuild set.')}
            />

            <ResourceFormDrawer
                {...milestoneDrawer.props}
                action={`/admin/shipbuilding/projects/${project.id}/milestones`}
                fields={milestoneFields}
                initial={milestoneInitial}
                title={{ create: __('Add milestone'), edit: __('Edit milestone') }}
            />
            <ResourceFormDrawer
                {...projectDrawer.props}
                action="/admin/shipbuilding/projects"
                fields={projectFields(props)}
                initial={(r) => projectInitial(r)}
                title={{ create: __('New project'), edit: __('Edit project') }}
            />
        </>
    );
}

ProjectShow.layout = (page) => <AppLayout>{page}</AppLayout>;
