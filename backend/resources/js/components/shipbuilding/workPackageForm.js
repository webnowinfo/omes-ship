import { DISCIPLINE_LABELS, PROGRESS_METHOD_LABELS, QUANTITY_SOURCE_LABELS, STAGE_LABELS } from './labels';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/**
 * The work package form, shared by the project's package list (create) and
 * the package page (edit). The routing (product type) is chosen once, on
 * create: the work order's steps are built from it.
 */
export function workPackageFields(mode, { lines = [], productTypes = [], contractors = [], stages = [], disciplines = [], progressMethods = [], quantityUnits = [], quantitySources = [], hullUnits = [], zones = [], systems = [] }) {
    const none = { value: '', label: '— None —' };

    return [
        { name: 'order_no', label: 'Code', required: true },
        { name: 'description', label: 'Description', type: 'textarea' },
        { name: 'hull_unit_id', label: 'Hull unit', type: 'select', options: [none, ...hullUnits.map((u) => ({ value: u.id, label: `${u.code}${u.name ? ` — ${u.name}` : ''}` }))] },
        { name: 'stage', label: 'Stage', type: 'select', required: true, options: stages.map((s) => ({ value: s, label: STAGE_LABELS[s] ?? s })) },
        { name: 'discipline', label: 'Discipline', type: 'select', required: true, options: disciplines.map((d) => ({ value: d, label: DISCIPLINE_LABELS[d] ?? d })) },
        { name: 'line_id', label: 'Shop / line', type: 'select', required: true, options: lines.map((l) => ({ value: l.id, label: l.name })) },
        ...(mode === 'create'
            ? [{ name: 'product_type_id', label: 'Routing (product type)', type: 'select', required: true, options: productTypes.map((p) => ({ value: p.id, label: `${p.code} — ${p.name}` })) }]
            : []),
        { name: 'contractor_company_id', label: 'Subcontractor', type: 'select', options: [none, ...contractors.map((c) => ({ value: c.id, label: c.name }))] },
        { name: 'planned_start_at', label: 'Planned start', type: 'date', required: true },
        { name: 'planned_end_at', label: 'Planned end', type: 'date', required: true },
        { name: 'budget_hours', label: 'Budget (man-hours)', type: 'number', required: true, min: 0, step: 0.5 },
        { name: 'steel_weight_t', label: 'Steel weight (t)', type: 'number', min: 0, step: 0.001 },
        { name: 'progress_method', label: 'Progress', type: 'select', required: true, options: progressMethods.map((m) => ({ value: m, label: PROGRESS_METHOD_LABELS[m] ?? m })) },
        { name: 'progress_pct', label: 'Progress (%) — when entered by hand', type: 'number', min: 0, max: 100, step: 1 },
        {
            name: 'quantity_source', label: 'Quantity fed from', type: 'select',
            options: [{ value: '', label: 'Entered by hand' }, ...quantitySources.map((s) => ({ value: s, label: QUANTITY_SOURCE_LABELS[s] ?? s }))],
            help: 'Installation packages by quantity: done (and, when left empty, planned) quantity follow the spools, cables or equipment in the zone and system below',
        },
        { name: 'zone_id', label: 'Zone', type: 'select', options: [none, ...zones.map((z) => ({ value: z.id, label: `${z.code}${z.name ? ` — ${z.name}` : ''}` }))] },
        { name: 'system_id', label: 'System', type: 'select', options: [none, ...systems.map((s) => ({ value: s.id, label: `${s.code} — ${s.name}` }))] },
        { name: 'quantity_unit', label: 'Quantity unit — when by quantity', type: 'select', options: [none, ...quantityUnits.map((u) => ({ value: u, label: u }))] },
        { name: 'planned_quantity', label: 'Planned quantity', type: 'number', min: 0, step: 0.001 },
        { name: 'done_quantity', label: 'Done quantity', type: 'number', min: 0, step: 0.001 },
    ];
}

export function workPackageInitial(r) {
    return {
        order_no: str(r?.order_no),
        description: str(r?.description),
        hull_unit_id: str(r?.hull_unit_id),
        stage: r?.stage ?? 'block_assembly',
        discipline: r?.discipline ?? 'hull',
        line_id: str(r?.line_id),
        product_type_id: str(r?.product_type_id),
        contractor_company_id: str(r?.contractor_company_id),
        planned_start_at: str(r?.planned_start_at),
        planned_end_at: str(r?.planned_end_at),
        budget_hours: str(r?.budget_hours ?? 0),
        steel_weight_t: str(r?.steel_weight_t),
        progress_method: r?.progress_method ?? 'manual',
        progress_pct: str(r?.progress_pct ?? 0),
        quantity_unit: str(r?.quantity_unit),
        planned_quantity: str(r?.planned_quantity),
        done_quantity: str(r?.done_quantity),
        quantity_source: str(r?.quantity_source),
        zone_id: str(r?.zone_id),
        system_id: str(r?.system_id),
    };
}
