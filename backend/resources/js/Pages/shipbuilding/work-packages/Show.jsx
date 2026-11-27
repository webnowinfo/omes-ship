import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import useConfirm from '../../../components/useConfirm';
import { workPackageFields, workPackageInitial } from '../../../components/shipbuilding/workPackageForm';
import { DEPENDENCY_LABELS, DISCIPLINE_LABELS, ORDER_STATUS_LABELS, ORDER_STATUS_PILL, PROGRESS_METHOD_LABELS, QUANTITY_SOURCE_LABELS, STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

function Fact({ label, children }) {
    return (
        <div>
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[13.5px] text-om-ink">{children ?? '—'}</div>
        </div>
    );
}

/** One side of the dependency picture: what this package waits for, or what waits for it. */
function LinkList({ title, links, empty, onRemove }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om p-4">
            <h3 className="text-[14px] font-semibold text-om-ink mb-2">{title}</h3>
            {links.length === 0 && <p className="text-[12.5px] text-om-faint">{empty}</p>}
            <ul className="divide-y divide-om-line">
                {links.map((l) => (
                    <li key={l.id} className="flex items-center justify-between gap-3 py-2">
                        <div className="text-[13px]">
                            <Link href={`/admin/shipbuilding/work-packages/${l.package_id}`} className="font-mono text-om-ink underline">{l.order_no}</Link>
                            {l.description && <span className="text-om-muted"> — {l.description}</span>}
                            <div className="text-[12px] text-om-faint">
                                {__(DEPENDENCY_LABELS[l.type] ?? l.type)}
                                {l.lag_days !== 0 && ` · ${l.lag_days > 0 ? '+' : ''}${l.lag_days} ${__('d')}`}
                            </div>
                        </div>
                        <button type="button" onClick={() => onRemove(l)} className="text-om-faint hover:text-om-blocked" title={__('Remove dependency')}>
                            <Icon name="x" size={16} />
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** One work package: its plan, hours, critical-path position and links. */
export default function WorkPackageShow() {
    const props = usePage().props;
    const { project, workPackage: wp, predecessors = [], successors = [], candidates = [], dependencyTypes = [], tradeHours = [], trades = [], liveProgress } = props;
    const editDrawer = useResourceDrawer();
    const linkDrawer = useResourceDrawer();
    const tradeDrawer = useResourceDrawer();
    const tradeTotal = tradeHours.reduce((sum, t) => sum + Number(t.budget_hours), 0);

    const removeTrade = (t) => confirm(
        { title: __('Remove the :trade hours from this package?', { trade: t.trade_name }), confirmLabel: __('Remove') },
        () => router.delete(`/admin/shipbuilding/work-packages/${wp.id}/trade-hours/${t.id}`, { preserveScroll: true }),
    );
    const { confirm, dialog } = useConfirm();
    const cpm = wp.cpm;

    const remove = (link) => confirm(
        { title: __('Remove this dependency?'), confirmLabel: __('Remove') },
        () => router.delete(`/admin/shipbuilding/work-packages/${wp.id}/dependencies/${link.id}`, { preserveScroll: true }),
    );

    const destroy = () => confirm(
        { title: __('Delete work package ":name"?', { name: wp.order_no }), body: __('Its work order and dependencies are deleted with it. Packages already started cannot be deleted — cancel the work order instead.'), confirmLabel: __('Delete') },
        () => router.delete(`/admin/shipbuilding/work-packages/${wp.id}`),
    );

    const linkFields = [
        { name: 'predecessor_id', label: 'Waits for', type: 'select', required: true, options: candidates.map((c) => ({ value: c.id, label: c.name })) },
        { name: 'type', label: 'Link', type: 'select', required: true, options: dependencyTypes.map((t) => ({ value: t, label: DEPENDENCY_LABELS[t] ?? t })) },
        { name: 'lag_days', label: 'Lag in days (negative: lead)', type: 'number', step: 1, min: -365, max: 365 },
    ];

    const progress = wp.progress_method === 'quantity' && wp.planned_quantity
        ? `${Number(wp.done_quantity ?? 0)} / ${Number(wp.planned_quantity)} ${wp.quantity_unit ?? ''}`
        : `${Math.round(Number(liveProgress ?? wp.progress_pct))} %`;

    return (
        <>
            <Head title={wp.order_no} />
            <ProjectHeader project={project} active="work-packages" />

            <div className="bg-om-card border border-om-line rounded-om p-5 mb-4">
                <div className="flex items-start justify-between gap-4 mb-4">
                    <div>
                        <div className="flex items-center gap-2">
                            <h2 className="text-[19px] font-semibold text-om-ink font-mono">{wp.order_no}</h2>
                            <StatusPill status={ORDER_STATUS_PILL[wp.order_status] ?? 'pending'} pulse={false} label={__(ORDER_STATUS_LABELS[wp.order_status] ?? wp.order_status)} />
                            {cpm?.critical && <span className="text-[12px] font-medium text-om-blocked">{__('critical')}</span>}
                        </div>
                        {wp.description && <p className="text-om-muted text-[13.5px] whitespace-pre-line">{wp.description}</p>}
                    </div>
                    <div className="flex gap-2">
                        <Button variant="secondary" leftIcon={<Icon name="square-pen" size={14} />} onClick={() => editDrawer.edit(wp)}>{__('Edit')}</Button>
                        <Button variant="danger" leftIcon={<Icon name="trash-2" size={14} />} onClick={destroy}>{__('Delete')}</Button>
                    </div>
                </div>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <Fact label={__('Stage')}>{__(STAGE_LABELS[wp.stage] ?? wp.stage)}</Fact>
                    <Fact label={__('Discipline')}>{__(DISCIPLINE_LABELS[wp.discipline] ?? wp.discipline)}</Fact>
                    <Fact label={__('Shop / line')}>{wp.line_name}</Fact>
                    <Fact label={__('Routing (product type)')}>{wp.product_type_name}</Fact>
                    <Fact label={__('Planned')}>{wp.planned_start_at} → {wp.planned_end_at}</Fact>
                    <Fact label={__('Hours')}>{`${Number(wp.booked_hours).toLocaleString()} / ${Number(wp.budget_hours).toLocaleString()} h`}</Fact>
                    <Fact label={__('Progress')}>{`${progress} · ${__(PROGRESS_METHOD_LABELS[wp.progress_method] ?? wp.progress_method)}`}{wp.quantity_source && <span className="text-om-faint"> · {__('fed from')} {__(QUANTITY_SOURCE_LABELS[wp.quantity_source] ?? wp.quantity_source).toLowerCase()}</span>}</Fact>
                    <Fact label={__('Subcontractor')}>{wp.contractor_name ?? __('Own staff')}</Fact>
                    <Fact label={__('Steel weight (t)')}>{wp.steel_weight_t}</Fact>
                    <Fact label={__('Earliest by logic')}>{cpm ? `${cpm.es} → ${cpm.ef}` : null}</Fact>
                    <Fact label={__('Latest without delay')}>{cpm ? `${cpm.ls} → ${cpm.lf}` : null}</Fact>
                    <Fact label={__('Float')}>{cpm ? (cpm.critical ? __('none — critical') : __(':days d', { days: cpm.float_days })) : null}</Fact>
                </div>
                {cpm?.conflict_days > 0 && (
                    <p className="mt-3 text-[13px] text-om-pending">
                        {__('Planned to start :days days before its predecessors allow.', { days: cpm.conflict_days })}
                    </p>
                )}
                <p className="mt-3 text-[12.5px]">
                    <Link href={`/admin/work-orders/${wp.work_order_id}`} className="text-om-ink underline">{__('Open the work order')}</Link>
                </p>
            </div>

            <div className="flex items-center justify-between mb-2">
                <h2 className="text-[15px] font-semibold text-om-ink">{__('Dependencies')}</h2>
                <Button variant="secondary" leftIcon={<Icon name="plus" size={14} />} onClick={linkDrawer.create} disabled={candidates.length === 0}>
                    {__('Add predecessor')}
                </Button>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <LinkList title={__('Waits for')} links={predecessors} empty={__('Nothing — it can start on its own.')} onRemove={remove} />
                <LinkList title={__('Holds up')} links={successors} empty={__('Nothing waits for this package.')} onRemove={remove} />
            </div>

            <div className="flex items-center justify-between mt-6 mb-2">
                <div>
                    <h2 className="text-[15px] font-semibold text-om-ink">{__('Hours by trade')}</h2>
                    <p className="text-[12.5px] text-om-muted">
                        {__(':split of :budget h split by trade.', { split: tradeTotal.toLocaleString(), budget: Number(wp.budget_hours).toLocaleString() })}
                        {Math.abs(tradeTotal - Number(wp.budget_hours)) > 0.05 && tradeHours.length > 0 && (
                            <span className="text-om-pending"> {__('Does not match the package budget.')}</span>
                        )}
                    </p>
                </div>
                <Button variant="secondary" leftIcon={<Icon name="plus" size={14} />} onClick={tradeDrawer.create}>{__('Add trade')}</Button>
            </div>
            <div className="bg-om-card border border-om-line rounded-om">
                {tradeHours.length === 0 && <p className="px-4 py-3 text-[12.5px] text-om-faint">{__('No trade split yet — trade loading counts this package only once it has one.')}</p>}
                <ul className="divide-y divide-om-line">
                    {tradeHours.map((t) => (
                        <li key={t.id} className="flex items-center justify-between px-4 py-2 text-[13px]">
                            <span className="text-om-ink">{t.trade_name}</span>
                            <span className="flex items-center gap-3">
                                <span className="tabular-nums">{Number(t.budget_hours).toLocaleString()} h</span>
                                <button type="button" className="text-om-muted hover:text-om-ink" onClick={() => tradeDrawer.edit(t)} title={__('Edit')}><Icon name="square-pen" size={15} /></button>
                                <button type="button" className="text-om-faint hover:text-om-blocked" onClick={() => removeTrade(t)} title={__('Remove')}><Icon name="trash-2" size={15} /></button>
                            </span>
                        </li>
                    ))}
                </ul>
            </div>

            <ResourceFormDrawer
                {...tradeDrawer.props}
                action={`/admin/shipbuilding/work-packages/${wp.id}/trade-hours`}
                fields={[
                    { name: 'trade_id', label: 'Trade', type: 'select', required: true, options: trades.map((t) => ({ value: t.id, label: t.name })) },
                    { name: 'budget_hours', label: 'Budget (man-hours)', type: 'number', required: true, min: 0, step: 0.5 },
                ]}
                initial={(r) => ({ trade_id: r ? String(r.trade_id) : '', budget_hours: r ? String(r.budget_hours) : '' })}
                title={{ create: __('Add trade'), edit: __('Edit trade hours') }}
            />
            <ResourceFormDrawer
                {...linkDrawer.props}
                action={`/admin/shipbuilding/work-packages/${wp.id}/dependencies`}
                fields={linkFields}
                initial={() => ({ predecessor_id: '', type: 'FS', lag_days: '0' })}
                title={{ create: __('Add predecessor'), edit: __('Add predecessor') }}
            />
            <ResourceFormDrawer
                {...editDrawer.props}
                action="/admin/shipbuilding/work-packages"
                fields={(mode) => workPackageFields(mode, props)}
                initial={workPackageInitial}
                title={{ create: __('Edit work package'), edit: __('Edit work package') }}
            />
            {dialog}
        </>
    );
}

WorkPackageShow.layout = (page) => <AppLayout>{page}</AppLayout>;
