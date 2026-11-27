import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@openmes/ui';
import PortalLayout from '../../../components/shipbuilding/PortalLayout';
import InspectionList, { PARTY_LABELS } from '../../../components/shipbuilding/InspectionList';
import { COMPLETION_STAGE_LABELS, PUNCH_STATUS_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

/** The punch items one's party raised: raise new ones on the walk-down, verify what the yard cleared. */
function PunchSection({ project, party, punch, systems }) {
    const [form, setForm] = useState({ category: 'B', description: '', location: '', system_id: '' });
    const [rejecting, setRejecting] = useState(null);
    const [reason, setReason] = useState('');
    const base = `/shipbuilding-portal/projects/${project.id}/punch`;
    const raise = (e) => {
        e.preventDefault();
        router.post(base, { ...form, system_id: form.system_id || null, location: form.location || null, raised_by_party: party }, { preserveScroll: true, onSuccess: () => setForm({ ...form, description: '', location: '' }) });
    };
    const step = (item, name, note = null) => router.post(`${base}/${item.id}/step`, { step: name, note }, { preserveScroll: true, onSuccess: () => { setRejecting(null); setReason(''); } });
    const input = 'rounded-om border border-om-line bg-om-bg px-2 py-1.5 text-[13px]';

    return (
        <>
            <h2 className="text-[15px] font-semibold text-om-ink mt-6 mb-2">{__('Punch items raised by the :party', { party: __(PARTY_LABELS[party] ?? party) })}</h2>
            <form onSubmit={raise} className="bg-om-card border border-om-line rounded-om p-3 mb-2 flex flex-wrap gap-2">
                <select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })} className={input} aria-label={__('Category')}>
                    {['A', 'B', 'C'].map((c) => <option key={c} value={c}>{c}</option>)}
                </select>
                <input value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} placeholder={__('What was found')} className={`${input} flex-1 min-w-[200px]`} />
                <input value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} placeholder={__('Location')} className={`${input} w-40`} />
                <select value={form.system_id} onChange={(e) => setForm({ ...form, system_id: e.target.value })} className={input} aria-label={__('System')}>
                    <option value="">{__('— System —')}</option>
                    {systems.map((s) => <option key={s.id} value={s.id}>{s.code} {s.name}</option>)}
                </select>
                <Button type="submit" disabled={form.description.trim() === ''}>{__('Raise punch item')}</Button>
            </form>
            <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line text-[13px]">
                {punch.length === 0 && <p className="px-4 py-3 text-om-faint">{__('No punch items.')}</p>}
                {punch.map((p) => (
                    <div key={p.id} className="px-4 py-2">
                        <div className="flex flex-wrap justify-between gap-3">
                            <span><span className="font-mono text-om-ink">{p.punch_no}</span> <strong>{p.category}</strong> {p.description}{(p.location || p.system) && <span className="text-om-faint"> · {[p.system, p.location].filter(Boolean).join(' · ')}</span>}</span>
                            <span className="flex items-center gap-2">
                                <span className={p.status === 'cleared' ? 'text-om-running font-medium' : 'text-om-muted'}>{__(PUNCH_STATUS_LABELS[p.status] ?? p.status)}</span>
                                {p.status === 'cleared' && (
                                    <>
                                        <Button size="sm" variant="success" onClick={() => step(p, 'verify')}>{__('Verify')}</Button>
                                        <Button size="sm" variant="secondary" onClick={() => setRejecting(p.id)}>{__('Send back')}</Button>
                                    </>
                                )}
                            </span>
                        </div>
                        {p.clearance_note && <p className="text-om-muted">{p.clearance_note}</p>}
                        {rejecting === p.id && (
                            <form className="flex gap-2 mt-1" onSubmit={(e) => { e.preventDefault(); step(p, 'reject', reason); }}>
                                <input autoFocus required value={reason} onChange={(e) => setReason(e.target.value)} placeholder={__('Why the clearance is not accepted')} className={`${input} flex-1`} />
                                <Button size="sm" type="submit">{__('Send back')}</Button>
                            </form>
                        )}
                    </div>
                ))}
            </div>
        </>
    );
}

/** For the owner: system completions to countersign, and category-C punch items to agree to leave open at delivery. */
function OwnerSection({ project, completions, openC }) {
    if (completions.length === 0 && openC.length === 0) return null;
    const base = `/shipbuilding-portal/projects/${project.id}`;

    return (
        <>
            {completions.length > 0 && (
                <>
                    <h2 className="text-[15px] font-semibold text-om-ink mt-6 mb-2">{__('System completions to countersign')}</h2>
                    <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line text-[13px]">
                        {completions.map((c) => (
                            <div key={c.id} className="px-4 py-2 flex flex-wrap justify-between gap-3">
                                <span><strong>{__(COMPLETION_STAGE_LABELS[c.stage] ?? c.stage)}</strong> · {c.system} <span className="text-om-faint">· {__('signed by the yard :date (:by)', { date: c.signed_at, by: c.yard ?? '—' })}</span>{c.notes && <div className="text-om-muted">{c.notes}</div>}</span>
                                <Button size="sm" onClick={() => window.confirm(__('Countersign :stage of :system?', { stage: __(COMPLETION_STAGE_LABELS[c.stage] ?? c.stage), system: c.system }))
                                    && router.post(`${base}/completions/${c.id}/sign`, {}, { preserveScroll: true })}>{__('Countersign')}</Button>
                            </div>
                        ))}
                    </div>
                </>
            )}
            {openC.length > 0 && (
                <>
                    <h2 className="text-[15px] font-semibold text-om-ink mt-6 mb-2">{__('Category-C items to stay open at delivery')}</h2>
                    <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line text-[13px]">
                        {openC.map((p) => (
                            <div key={p.id} className="px-4 py-2 flex flex-wrap justify-between gap-3">
                                <span><span className="font-mono text-om-ink">{p.punch_no}</span> {p.description}{p.location && <span className="text-om-faint"> · {p.location}</span>}</span>
                                <Button size="sm" variant="secondary" onClick={() => router.post(`${base}/punch/${p.id}/step`, { step: 'agree' }, { preserveScroll: true })}>{__('Agree to leave open')}</Button>
                            </div>
                        ))}
                    </div>
                </>
            )}
        </>
    );
}

/** A project in the portal: its inspections (signing one's own party), the party's punch items and the released drawings. */
export default function PortalProject() {
    const { project, party, requests = [], drawings = [], punch = [], systems = [], completions = [], openC = [] } = usePage().props;

    return (
        <>
            <Head title={project.code} />
            <p className="text-[12.5px] text-om-faint"><Link href="/shipbuilding-portal" className="underline">{__('Your projects')}</Link></p>
            <h1 className="text-[22px] font-semibold text-om-ink">{project.code} <span className="font-normal text-om-muted">· {project.name}</span></h1>
            <p className="text-[13px] text-om-muted mb-4">{project.vessel ?? '—'} · {__('You sign for the :party.', { party: __(PARTY_LABELS[party] ?? party) })}</p>

            <h2 className="text-[15px] font-semibold text-om-ink mb-2">{__('Inspections')}</h2>
            <InspectionList requests={requests} canSign={(p) => p === party} signUrl={(r) => `/shipbuilding-portal/projects/${project.id}/inspections/${r.id}/sign`} />

            {party === 'owner' && <OwnerSection project={project} completions={completions} openC={openC} />}

            {['owner', 'class'].includes(party) && <PunchSection project={project} party={party} punch={punch} systems={systems} />}

            <h2 className="text-[15px] font-semibold text-om-ink mt-6 mb-2">{__('Released drawings')}</h2>
            <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line text-[13px]">
                {drawings.length === 0 && <p className="px-4 py-3 text-om-faint">{__('No released drawings.')}</p>}
                {drawings.map((d) => (
                    <div key={d.id} className="px-4 py-2 flex justify-between gap-3">
                        <span><span className="font-mono text-om-ink">{d.drawing_no}</span> rev {d.revision}{d.title && <span className="text-om-muted"> · {d.title}</span>}{d.unit && <span className="text-om-faint"> · {d.unit}</span>}</span>
                        <span className="text-om-muted">{d.released_at}{d.has_file && <> · <a href={`/shipbuilding-portal/projects/${project.id}/drawings/${d.id}`} className="underline">{__('Download')}</a></>}</span>
                    </div>
                ))}
            </div>
        </>
    );
}

PortalProject.layout = (page) => <PortalLayout>{page}</PortalLayout>;
