// The nest form, shared by the project's nest list (create) and the nest page (edit).

const str = (v) => (v === null || v === undefined ? '' : String(v));

export function nestFields({ materials = [], workstations = [] }) {
    return [
        { name: 'nest_no', label: 'Nest no.', required: true },
        { name: 'material_id', label: 'Plate material', type: 'select', required: true, options: materials.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}${m.grade ? ` (${m.grade})` : ''}` })) },
        { name: 'plate_length_mm', label: 'Plate length (mm)', type: 'number', required: true, min: 1, step: 1 },
        { name: 'plate_width_mm', label: 'Plate width (mm)', type: 'number', required: true, min: 1, step: 1 },
        { name: 'utilisation_pct', label: 'Utilisation (%)', type: 'number', min: 0, max: 100, step: 0.1 },
        { name: 'workstation_id', label: 'Cutting machine', type: 'select', options: [{ value: '', label: '— None —' }, ...workstations.map((w) => ({ value: w.id, label: `${w.code} — ${w.name}` }))] },
        { name: 'program_ref', label: 'CNC program' },
    ];
}

export const nestInitial = (r) => ({
    nest_no: str(r?.nest_no), material_id: str(r?.material_id), plate_length_mm: str(r?.plate_length_mm), plate_width_mm: str(r?.plate_width_mm),
    utilisation_pct: str(r?.utilisation_pct), workstation_id: str(r?.workstation_id), program_ref: str(r?.program_ref),
});
