import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@openmes/ui';
import { __ } from '../../lib/i18n';

export const PARTY_LABELS = { yard_qc: 'Yard QC', owner: 'Owner', class: 'Class' };
export const INVOLVEMENT_LABELS = { H: 'Hold', W: 'Witness', R: 'Review', S: 'Surveillance' };
export const RESULT_LABELS = { accepted: 'Accepted', accepted_with_comments: 'Accepted with comments', rejected: 'Rejected', waived: 'Waived' };
const STATUS_LABELS = { requested: 'Requested', confirmed: 'Confirmed', postponed: 'Postponed', inspected: 'Inspected', cancelled: 'Cancelled' };
const RESULT_TONE = { accepted: 'text-om-ink', accepted_with_comments: 'text-om-ink', waived: 'text-om-muted', rejected: 'text-om-blocked font-medium' };

/** The sign form of one party's row. */
function SignForm({ action, party }) {
    const [result, setResult] = useState('accepted');
    const [comments, setComments] = useState('');
    const [errors, setErrors] = useState({});
    const needsComment = result === 'rejected' || result === 'accepted_with_comments';
    const submit = (e) => {
        e.preventDefault();
        router.post(action, { party, result, comments: comments || null }, { preserveScroll: true, onError: setErrors });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2 mt-1">
            <select value={result} onChange={(e) => setResult(e.target.value)} className="rounded-om border border-om-line bg-om-bg px-2 py-1 text-[12.5px]">
                {Object.entries(RESULT_LABELS).map(([v, l]) => <option key={v} value={v}>{__(l)}</option>)}
            </select>
            {needsComment && <input value={comments} onChange={(e) => setComments(e.target.value)} placeholder={__('Comments')} className="rounded-om border border-om-line bg-om-bg px-2 py-1 text-[12.5px] w-64" />}
            <Button size="sm" type="submit" variant={result === 'rejected' ? 'danger' : 'primary'} disabled={needsComment && comments.trim() === ''}>{__('Sign')}</Button>
            {Object.values(errors).length > 0 && <span className="text-[12px] text-om-blocked">{Object.values(errors).join(' ')}</span>}
        </form>
    );
}

/**
 * Inspection requests with each called party's role and signed result.
 * `canSign(party)` says which rows this viewer may sign; `signUrl(request)`
 * where to post; `actions(request)` renders the yard's buttons.
 */
export default function InspectionList({ requests, canSign, signUrl, actions = null, signNote = null }) {
    if (requests.length === 0) {
        return <p className="bg-om-card border border-om-line rounded-om px-4 py-3 text-[13px] text-om-muted">{__('No inspection requests.')}</p>;
    }

    return (
        <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line">
            {requests.map((r) => (
                <div key={r.id} className="px-4 py-3 text-[13px]">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <span className="font-mono text-om-ink font-medium">{r.request_no}</span>
                            <span className="text-om-ink"> · {r.item}</span>
                            {r.hold && <span className={`ml-2 text-[12px] font-medium ${r.hold_open ? 'text-om-blocked' : 'text-om-muted'}`}>{r.hold_open ? __('hold point — work stopped') : __('hold point released')}</span>}
                            <div className="text-[12px] text-om-muted">
                                {r.requested_for} · {__(STATUS_LABELS[r.status] ?? r.status)}{r.template && ` · ${r.template}`}{r.scope && ` · ${r.scope}`}{r.location && ` · ${r.location}`}
                            </div>
                            {(r.reference || r.acceptance_criteria) && <div className="text-[12px] text-om-faint">{[r.reference, r.acceptance_criteria].filter(Boolean).join(' · ')}</div>}
                        </div>
                        {actions && <div className="flex gap-2">{actions(r)}</div>}
                    </div>
                    <ul className="mt-2 grid grid-cols-1 md:grid-cols-3 gap-2">
                        {r.parties.map((p) => (
                            <li key={p.party} className="rounded-om border border-om-line px-3 py-2">
                                <div className="text-[12px] text-om-faint">{__(PARTY_LABELS[p.party])} · {__(INVOLVEMENT_LABELS[p.involvement] ?? p.involvement)}</div>
                                {p.result ? (
                                    <div className={`text-[12.5px] ${RESULT_TONE[p.result]}`}>
                                        {__(RESULT_LABELS[p.result])}{p.comments && ` — ${p.comments}`}
                                        <div className="text-[11.5px] text-om-faint">{p.signed_by} · {p.signed_at}{p.on_behalf && ` · ${__('recorded by the yard')}`}</div>
                                    </div>
                                ) : (
                                    !['cancelled'].includes(r.status) && canSign(p.party)
                                        ? <><SignForm action={signUrl(r)} party={p.party} />{signNote && signNote(p.party)}</>
                                        : <div className="text-[12.5px] text-om-muted">{__('Not signed yet')}</div>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </div>
    );
}
