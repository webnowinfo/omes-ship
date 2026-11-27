/** Display names for shipbuilding enum values, shared by every page. */
export const STAGE_LABELS = {
    fabrication: 'Fabrication',
    sub_assembly: 'Sub-assembly',
    block_assembly: 'Block assembly',
    pre_outfitting: 'Pre-outfitting',
    erection: 'Erection',
    outfitting: 'Outfitting',
    painting: 'Painting',
    testing: 'Testing',
    other: 'Other',
};

export const DISCIPLINE_LABELS = {
    hull: 'Hull',
    machinery: 'Machinery',
    piping: 'Piping',
    electrical: 'Electrical',
    hvac: 'HVAC',
    accommodation: 'Accommodation',
    painting: 'Painting',
    other: 'Other',
};

export const PROGRESS_METHOD_LABELS = {
    manual: 'Entered by hand',
    steps: 'From completed steps',
    milestone: 'At milestones',
    quantity: 'By quantity',
};

export const DEPENDENCY_LABELS = {
    FS: 'Finish → start',
    SS: 'Start → start',
    FF: 'Finish → finish',
    SF: 'Start → finish',
};

export const FACILITY_KIND_LABELS = {
    dry_dock: 'Dry dock',
    floating_dock: 'Floating dock',
    slipway: 'Slipway',
    building_berth: 'Building berth',
    quay: 'Quay',
    assembly_area: 'Assembly area',
    crane: 'Crane',
    shiplift: 'Shiplift',
};

export const BOOKING_STATUS_LABELS = { tentative: 'Tentative', confirmed: 'Confirmed', released: 'Released' };

export const ORDER_STATUS_LABELS = {
    PENDING: 'Pending',
    ACCEPTED: 'Accepted',
    IN_PROGRESS: 'In progress',
    BLOCKED: 'Blocked',
    PAUSED: 'Paused',
    CHANGE_HOLD: 'Change hold',
    DONE: 'Done',
    REJECTED: 'Rejected',
    CANCELLED: 'Cancelled',
};

export const ORDER_STATUS_PILL = {
    PENDING: 'pending',
    ACCEPTED: 'pending',
    IN_PROGRESS: 'running',
    BLOCKED: 'blocked',
    PAUSED: 'blocked',
    CHANGE_HOLD: 'blocked',
    DONE: 'done',
    REJECTED: 'blocked',
    CANCELLED: 'blocked',
};

// Phase 2B-c — nests and remnants.
export const NEST_STATUS_LABELS = { planned: 'Planned', released: 'Released', cut: 'Cut', cancelled: 'Cancelled' };
export const NEST_STATUS_PILL = { planned: 'pending', released: 'running', cut: 'done', cancelled: 'blocked' };
export const REMNANT_STATUS_LABELS = { available: 'Available', used: 'Used', scrapped: 'Scrapped' };
export const PART_STATUS_LABELS = { planned: 'Planned', nested: 'Nested', cut: 'Cut', formed: 'Formed', fitted: 'Fitted' };

/** A length in mm without trailing zeros: 10000, 1250.5. */
export const mm = (v) => (v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 }));

// Phase 4b — spools, cables, quantity-fed work packages.
export const SPOOL_STATUS_LABELS = {
    planned: 'Planned', fabricated: 'Fabricated', welded: 'Welded', ndt_accepted: 'NDT accepted', pressure_tested: 'Pressure tested',
    coated: 'Coated', delivered: 'Delivered', installed: 'Installed', system_tested: 'System tested',
};
export const CABLE_STATUS_LABELS = {
    planned: 'Planned', pulled: 'Pulled', terminated_from: 'One end terminated', terminated_to: 'Both ends terminated', insulation_tested: 'Insulation tested', connected: 'Connected',
};
export const QUANTITY_SOURCE_LABELS = {
    spools_installed: 'Spools installed', cable_metres_pulled: 'Cable metres pulled', cable_ends_terminated: 'Cable ends terminated', equipment_installed: 'Equipment installed',
};
export const CHECKLIST_ITEM_LABELS = { foundation: 'Foundation ready', alignment: 'Alignment values', connection: 'Connections made' };

// Phase 5a — commissioning tests and the punch list.
export const TEST_STAGE_LABELS = { mc_check: 'Mechanical completion check', harbour_test: 'Harbour acceptance test', dock_trial: 'Dock trial', sea_trial: 'Sea trial', inclining: 'Inclining test' };
export const TEST_STATUS_LABELS = { planned: 'Planned', ready: 'Ready', in_progress: 'In progress', passed: 'Passed', passed_with_punch: 'Passed with punch', failed: 'Failed' };
export const TEST_STATUS_TONE = { ready: 'text-om-running', in_progress: 'text-om-running', passed: 'text-om-done', passed_with_punch: 'text-om-done', failed: 'text-om-blocked' };
export const VALUE_TYPE_LABELS = { boolean: 'Yes / no', number: 'Measured value', text: 'Text' };
export const PUNCH_STATUS_LABELS = { open: 'Open', cleared: 'Cleared', verified: 'Verified', closed: 'Closed' };
export const PUNCH_CATEGORY_LABELS = { A: 'A — before test or mechanical completion', B: 'B — before delivery', C: 'C — may stay open at delivery' };
export const READINESS_KIND_LABELS = { punch: 'Category A punch item', spool: 'Spool not pressure tested', cable: 'Cable not insulation tested', equipment: 'Equipment not connected' };

// Phase 5b — system completion, trials.
export const COMPLETION_STAGE_LABELS = { mechanical_completion: 'Mechanical completion', commissioned: 'Commissioned', handed_over: 'Handed over' };
export const CAMPAIGN_KIND_LABELS = { dock: 'Dock trial', sea: 'Sea trials' };
export const CAMPAIGN_STATUS_LABELS = { planned: 'Planned', under_way: 'Under way', completed: 'Completed' };
