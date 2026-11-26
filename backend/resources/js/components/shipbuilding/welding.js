// Shared labels of the welding pages (Phase 3a).

/** ISO 4063 process numbers and their common names (names stay English: they are the trade's abbreviations). */
export const PROCESS_LABELS = { 111: 'SMAW', 114: 'FCAW-S', 121: 'SAW', 135: 'MAG', 136: 'FCAW', 138: 'MCAW', 141: 'TIG' };

export const JOINT_TYPE_LABELS = { BW: 'Butt weld', FW: 'Fillet weld' };

export const WPS_STATUS_LABELS = { draft: 'Draft', approved: 'Approved', withdrawn: 'Withdrawn' };
export const WPS_STATUS_PILL = { draft: 'pending', approved: 'done', withdrawn: 'blocked' };

export const CONTINUITY_LABELS = { ok: 'Confirmed', due: 'Due soon', overdue: 'Overdue', none: 'Never confirmed' };

export const JOINT_STATUS_LABELS = {
    planned: 'Planned', fitted: 'Fitted', welded: 'Welded', vt_accepted: 'VT accepted', ndt_pending: 'NDT pending', accepted: 'Accepted', repair: 'Repair',
};

/** 3–20 mm, without trailing zeros. */
export function thicknessRange(min, max) {
    const n = (v) => Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 });
    if (min === null || min === undefined) return '—';
    return `${n(min)}–${n(max)} mm`;
}
