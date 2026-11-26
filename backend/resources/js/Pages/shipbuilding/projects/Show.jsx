import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import SCurve from '../../../components/shipbuilding/SCurve';
import { STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';
import { projectFields, projectInitial, TYPE_LABELS } from './fields';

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

/** A headline figure; `note` explains an index below or above 1 in words, not colour alone. */
function Kpi({ label, value, note }) {
    return (
        <div className="border border-om-line rounded-om px-3 py-2">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[18px] font-semibold text-om-ink tabular-nums">{value}</div>
            {note && <div className={`text-[11.5px] ${note.bad ? 'text-om-blocked' : 'text-om-running'}`}>{note.bad ? '▼ ' : '▲ '}{__(note.text)}</div>}
        </div>
    );
}

/** SPI/CPI below 0.95 is a problem, above 1.05 a gain; in between says nothing. */
function indexNote(value, below, above) {
    if (value === null || value === undefined) return null;
    if (value < 0.95) return { bad: true, text: below };
    if (value > 1.05) return { bad: false, text: above };
    return null;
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
    const { project, milestones = [], milestoneTypes = [], progress, curve = [], stages = [], lastSnapshot } = props;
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

            <ProjectHeader
                project={project}
                active="overview"
                actions={(
                    <Button variant="secondary" leftIcon={<Icon name="square-pen" size={14} />} onClick={() => projectDrawer.edit(project)}>
                        {__('Edit project')}
                    </Button>
                )}
            />

            <div className="bg-om-card border border-om-line rounded-om p-5 mb-4">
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

            <div className="bg-om-card border border-om-line rounded-om p-5 mb-4">
                <div className="flex flex-wrap items-start justify-between gap-3 mb-4">
                    <div>
                        <h2 className="text-[15px] font-semibold text-om-ink">{__('Progress')}</h2>
                        <p className="text-[12.5px] text-om-muted">
                            {__('Earned value in man-hours.')}{' '}
                            {lastSnapshot ? __('Last weekly record: week of :date.', { date: lastSnapshot }) : __('No weekly record yet.')}
                        </p>
                    </div>
                    <Button variant="secondary" onClick={() => router.post(`/admin/shipbuilding/projects/${project.id}/progress-snapshot`, {}, { preserveScroll: true })}>
                        {__('Record this week')}
                    </Button>
                </div>
                <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3 mb-5">
                    <Kpi label={__('Complete')} value={`${progress.percent} %`} />
                    <Kpi label={__('Budget (h)')} value={Math.round(progress.budget).toLocaleString()} />
                    <Kpi label={__('Planned (PV)')} value={Math.round(progress.pv).toLocaleString()} />
                    <Kpi label={__('Earned (EV)')} value={Math.round(progress.ev).toLocaleString()} />
                    <Kpi label={__('Actual (AC)')} value={Math.round(progress.ac).toLocaleString()} />
                    <Kpi label={__('SPI')} value={progress.spi ?? '—'} note={indexNote(progress.spi, 'Behind schedule', 'Ahead of schedule')} />
                    <Kpi label={__('CPI')} value={progress.cpi ?? '—'} note={indexNote(progress.cpi, 'Over budget', 'Under budget')} />
                </div>
                <SCurve points={curve} />
                {stages.length > 0 && (
                    <table className="w-full text-[13px] mt-5">
                        <thead className="text-om-muted text-[12px]">
                            <tr>
                                <th className="text-left font-normal py-1">{__('Stage')}</th>
                                <th className="text-right font-normal py-1">{__('Budget (h)')}</th>
                                <th className="text-right font-normal py-1">{__('Earned (h)')}</th>
                                <th className="text-right font-normal py-1">{__('Actual (h)')}</th>
                                <th className="text-right font-normal py-1">{__('Complete')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {stages.map((s) => (
                                <tr key={s.stage} className="border-t border-om-line/60">
                                    <td className="py-1.5 text-om-ink">{__(STAGE_LABELS[s.stage] ?? s.stage)}</td>
                                    <td className="py-1.5 text-right tabular-nums">{Math.round(s.budget).toLocaleString()}</td>
                                    <td className="py-1.5 text-right tabular-nums">{Math.round(s.earned).toLocaleString()}</td>
                                    <td className={`py-1.5 text-right tabular-nums ${s.actual > s.earned && s.earned > 0 ? 'text-om-blocked' : ''}`}>{Math.round(s.actual).toLocaleString()}</td>
                                    <td className="py-1.5 text-right tabular-nums">{s.budget > 0 ? `${Math.round((100 * s.earned) / s.budget)} %` : '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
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
