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
