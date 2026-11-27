import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { TEST_STAGE_LABELS, VALUE_TYPE_LABELS } from '../../../components/shipbuilding/labels';
import { procedureFields, procedureInitial } from './Index';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const num = (v) => (v === null || v === undefined ? null : Number(v).toLocaleString(undefined, { maximumFractionDigits: 4 }));

/** One procedure: its header, the items a test copies, and its revisions. */
export default function TestProcedureShow() {
    const { procedure, items = [], revisions = [], stages = [], valueTypes = [], itpItems = [] } = usePage().props;
    const header = useResourceDrawer();
    const itemDrawer = useResourceDrawer();

    const itemFields = [
        { name: 'sort_order', label: 'Order', type: 'number', min: 0, step: 10, help: 'Left empty: after the last item' },
        { name: 'description', label: 'Check', required: true, type: 'textarea', help: 'e.g. Start pump No. 1 from the local panel; check direction of rotation' },
        { name: 'acceptance_criteria', label: 'Acceptance criteria', help: 'e.g. Discharge pressure 4–6 bar at rated flow' },
        { name: 'value_type', label: 'Result', type: 'select', required: true, options: valueTypes.map((t) => ({ value: t, label: VALUE_TYPE_LABELS[t] ?? t })) },
        { name: 'unit', label: 'Unit', help: 'For a measured value, e.g. bar, °C, A, dB(A)' },
        { name: 'min', label: 'Lower limit', type: 'number', step: 'any' },
        { name: 'max', label: 'Upper limit', type: 'number', step: 'any' },
        { name: 'witness_owner', label: 'Witnessed by the owner', type: 'checkbox' },
        { name: 'witness_class', label: 'Witnessed by class', type: 'checkbox' },
    ];
    const itemInitial = (r) => ({
        sort_order: str(r?.sort_order), description: str(r?.description), acceptance_criteria: str(r?.acceptance_criteria), value_type: str(r?.value_type ?? 'boolean'),
        unit: str(r?.unit), min: str(r?.min), max: str(r?.max), witness_owner: r?.witness_owner ?? false, witness_class: r?.witness_class ?? false,
    });

    const limits = (r) => {
        const unit = r.unit ? ` ${r.unit}` : '';
        if (r.min !== null && r.max !== null) return `${num(r.min)}–${num(r.max)}${unit}`;
        if (r.min !== null) return `≥ ${num(r.min)}${unit}`;
        if (r.max !== null) return `≤ ${num(r.max)}${unit}`;
        return r.unit ?? '';
    };

    const columns = [
        { key: 'sort_order', label: '#', filter: false, className: 'tabular-nums text-om-faint' },
        { key: 'description', label: __('Check'), render: (r) => <span className="text-om-ink">{r.description}</span> },
        { key: 'acceptance_criteria', label: __('Acceptance criteria'), render: (r) => r.acceptance_criteria ?? '—' },
        { key: 'value_type', label: __('Result'), render: (r) => <span>{__(VALUE_TYPE_LABELS[r.value_type] ?? r.value_type)}{r.value_type === 'number' && limits(r) && <span className="text-om-muted"> · {limits(r)}</span>}</span> },
        { key: 'witness', label: __('Witness'), filter: false, sortable: false, render: (r) => [r.witness_owner && __('Owner'), r.witness_class && __('Class')].filter(Boolean).join(', ') || '—' },
    ];

    return (
        <>
            <Head title={`${procedure.code} rev ${procedure.revision}`} />
            <div className="mb-4">
                <p className="text-[12.5px] text-om-faint"><Link href="/admin/shipbuilding/test-procedures" className="underline">{__('Test procedures')}</Link></p>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 className="text-[19px] font-semibold text-om-ink"><span className="font-mono">{procedure.code}</span> rev {procedure.revision} · {procedure.title}</h2>
                        <p className="text-[13px] text-om-muted">
                            {__(TEST_STAGE_LABELS[procedure.stage] ?? procedure.stage)}
                            {procedure.system_kind && ` · ${__('for systems named like “:kind”', { kind: procedure.system_kind })}`}
                            {` · ${procedure.witnesses ? __('witnessed through :itp', { itp: procedure.witnesses }) : __('no witnesses')}`}
                            {!procedure.is_active && <span className="ml-2 text-om-pending">{__('Retired')}</span>}
                        </p>
                        {procedure.notes && <p className="text-[13px] mt-1 whitespace-pre-line">{procedure.notes}</p>}
                        {revisions.length > 1 && (
                            <p className="text-[12.5px] text-om-faint mt-1">{__('Revisions')}: {revisions.map((r) => (r.id === procedure.id ? <strong key={r.id} className="mr-2 text-om-ink">{r.revision}</strong> : <Link key={r.id} href={`/admin/shipbuilding/test-procedures/${r.id}`} className="mr-2 underline">{r.revision}</Link>))}</p>
                        )}
                    </div>
                    <div className="flex gap-2">
                        <Button variant="secondary" onClick={() => header.edit(procedure)}>{__('Edit')}</Button>
                        <Button variant="secondary" onClick={() => router.post(`/admin/shipbuilding/test-procedures/${procedure.id}/revise`)}>{__('New revision')}</Button>
                        <Button variant="danger" onClick={() => window.confirm(__('Delete procedure :code?', { code: `${procedure.code} rev ${procedure.revision}` })) && router.delete(`/admin/shipbuilding/test-procedures/${procedure.id}`)}>{__('Delete')}</Button>
                    </div>
                </div>
                {procedure.tests > 0 && <p className="text-[12.5px] text-om-muted mt-1">{__(':n test(s) used this revision; they keep their own copy of the items.', { n: procedure.tests })}</p>}
            </div>

            <ResourceTable
                rows={items}
                title={__('Items')}
                onCreate={itemDrawer.create}
                createLabel={__('New item')}
                columns={columns}
                actions={(r) => [
                    { label: __('Edit'), icon: 'edit', onClick: () => itemDrawer.edit(r) },
                    { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Remove this item?'), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/test-procedure-items/${r.id}`, { preserveScroll: true }) },
                ]}
                emptyText={__('No items yet. Add the checks a test of this procedure goes through.')}
            />
            <ResourceFormDrawer {...itemDrawer.props} action={itemDrawer.props.mode === 'edit' ? '/admin/shipbuilding/test-procedure-items' : `/admin/shipbuilding/test-procedures/${procedure.id}/items`} fields={itemFields} initial={itemInitial} title={{ create: __('New item'), edit: __('Edit item') }} />
            <ResourceFormDrawer {...header.props} action="/admin/shipbuilding/test-procedures" fields={procedureFields(stages, itpItems)} initial={procedureInitial} title={{ create: __('New test procedure'), edit: __('Edit test procedure') }} />
        </>
    );
}

TestProcedureShow.layout = (page) => <AppLayout>{page}</AppLayout>;
