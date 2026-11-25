/**
 * The project form, shared by the list's create drawer and the project
 * page's edit drawer, so the two cannot drift.
 */
export const TYPE_LABELS = { newbuild: 'Newbuild', repair: 'Repair', conversion: 'Conversion' };

export const STATUS_LABELS = {
    planning: 'Planning',
    active: 'Active',
    on_hold: 'On hold',
    completed: 'Completed',
    cancelled: 'Cancelled',
};

/** StatusPill colour per project status. */
export const STATUS_PILL = { planning: 'pending', active: 'running', on_hold: 'blocked', completed: 'done', cancelled: 'blocked' };

const str = (v) => (v === null || v === undefined ? '' : String(v));

export function projectFields({ vessels = [], customers = [], managers = [], currencies = [], types = [], statuses = [] }) {
    const none = { value: '', label: '— None —' };

    return [
        { name: 'code', label: 'Code', required: true },
        { name: 'name', label: 'Name', required: true },
        { name: 'type', label: 'Type', type: 'select', required: true, options: types.map((t) => ({ value: t, label: TYPE_LABELS[t] ?? t })) },
        { name: 'status', label: 'Status', type: 'select', required: true, options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })) },
        { name: 'vessel_id', label: 'Vessel', type: 'select', required: true, options: vessels.map((v) => ({ value: v.id, label: v.name })) },
        { name: 'customer_id', label: 'Customer', type: 'select', options: [none, ...customers.map((c) => ({ value: c.id, label: c.name }))] },
        { name: 'series_code', label: 'Series (sister ships)' },
        { name: 'contract_signed_at', label: 'Contract signed on', type: 'date' },
        { name: 'planned_start_date', label: 'Planned start', type: 'date', required: true },
        { name: 'planned_end_date', label: 'Planned end', type: 'date', required: true },
        { name: 'budget_hours', label: 'Budget (man-hours)', type: 'number', min: 0, step: 0.1 },
        { name: 'contract_value', label: 'Contract value', type: 'number', min: 0, step: 0.01 },
        { name: 'currency', label: 'Currency', type: 'select', options: [none, ...currencies.map((c) => ({ value: c, label: c }))] },
        { name: 'project_manager_id', label: 'Project manager', type: 'select', options: [none, ...managers.map((u) => ({ value: u.id, label: u.name }))] },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];
}

export function projectInitial(r, { defaultCurrency = '', vesselId = null } = {}) {
    return {
        code: str(r?.code),
        name: str(r?.name),
        type: r?.type ?? 'newbuild',
        status: r?.status ?? 'planning',
        vessel_id: str(r?.vessel_id ?? vesselId),
        customer_id: str(r?.customer_id),
        series_code: str(r?.series_code),
        contract_signed_at: str(r?.contract_signed_at),
        planned_start_date: str(r?.planned_start_date),
        planned_end_date: str(r?.planned_end_date),
        budget_hours: str(r?.budget_hours),
        contract_value: str(r?.contract_value),
        currency: r ? str(r.currency) : defaultCurrency,
        project_manager_id: str(r?.project_manager_id),
        notes: str(r?.notes),
    };
}
