import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon, Modal } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import InspectionList, { PARTY_LABELS } from '../../../components/shipbuilding/InspectionList';
import { __ } from '../../../lib/i18n';

/**
 * A project's inspection requests (docs/shipbuilding §5.2): call one for an
 * ITP item, confirm or postpone it, sign yard QC — and record the owner's or
 * class's result on their behalf when they sign on paper. Owner and class
 * members sign themselves in the portal.
 */
export default function ProjectInspections() {
    const { project, requests = [], items = [], units = [], packages = [], members = [], candidates = [], firstTime = {} } = usePage().props;
    const drawer = useResourceDrawer();
    const [postponing, setPostponing] = useState(null);
    const [when, setWhen] = useState('');
    const [member, setMember] = useState({ user_id: '', party: 'class' });

    const local = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    const none = { value: '', label: '— None —' };
    const fields = [
        { name: 'itp_item_id', label: 'ITP item', type: 'select', required: true, options: items.map((i) => ({ value: i.id, label: i.label })) },
        { name: 'hull_unit_id', label: 'Hull unit', type: 'select', options: [none, ...units.map((u) => ({ value: u.id, label: `${u.code}${u.name ? ` — ${u.name}` : ''}` }))] },
        { name: 'work_package_id', label: 'Work package', type: 'select', options: [none, ...packages.map((p) => ({ value: p.id, label: p.label }))] },
        { name: 'location', label: 'Location' },
        { name: 'requested_for', label: 'Inspection at', type: 'datetime', required: true, help: 'Not earlier than the item\'s notice period from now' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];
    const post = (r, action) => router.post(`/admin/shipbuilding/inspections/${r.id}/${action}`, {}, { preserveScroll: true });
    const open = (r) => ['requested', 'confirmed', 'postponed'].includes(r.status);

    return (
        <>
            <Head title={`${project.code} · ${__('Inspections')}`} />
            <ProjectHeader project={project} active="inspections" actions={<Button leftIcon={<Icon name="plus" size={14} />} onClick={drawer.create}>{__('Call inspection')}</Button>} />

            <div className="grid grid-cols-3 gap-3 mb-4">
                {Object.entries(firstTime).map(([party, s]) => (
                    <div key={party} className="bg-om-card border border-om-line rounded-om px-4 py-3">
                        <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__('First-time acceptance · :party', { party: __(PARTY_LABELS[party]) })}</div>
                        <div className="text-[24px] font-semibold tabular-nums text-om-ink">{s.pct === null ? '—' : `${Number(s.pct).toLocaleString()} %`}</div>
                        <div className="text-[12px] text-om-muted">{__(':ok of :n inspections accepted the first time', { ok: s.first_time, n: s.asked })}</div>
                    </div>
                ))}
            </div>

            <InspectionList
                requests={requests}
                canSign={() => true}
                signUrl={(r) => `/admin/shipbuilding/inspections/${r.id}/sign`}
                signNote={(party) => party !== 'yard_qc' && <div className="text-[11.5px] text-om-faint mt-1">{__('Recorded by the yard on behalf of the :party; members sign in the portal.', { party: __(PARTY_LABELS[party]) })}</div>}
                actions={(r) => open(r) && (
                    <>
                        {r.status !== 'confirmed' && <Button size="sm" variant="secondary" onClick={() => post(r, 'confirm')}>{__('Confirm')}</Button>}
                        <Button size="sm" variant="secondary" onClick={() => { setPostponing(r); setWhen(''); }}>{__('Postpone')}</Button>
                        {r.parties.every((p) => !p.result) && <Button size="sm" variant="secondary" onClick={() => post(r, 'cancel')}>{__('Cancel')}</Button>}
                    </>
                )}
            />

            <section className="bg-om-card border border-om-line rounded-om p-4 mt-4">
                <h2 className="text-[15px] font-semibold text-om-ink">{__('Owner and class members')}</h2>
                <p className="text-[12.5px] text-om-muted mb-2">{__('They log in to the portal, see only this project\'s inspections and released drawings, and sign their own party\'s result.')}</p>
                <ul className="divide-y divide-om-line text-[13px] mb-3">
                    {members.map((m) => (
                        <li key={m.id} className="py-1.5 flex justify-between">
                            <span>{m.name} <span className="text-om-faint">{m.email}</span> · {__(PARTY_LABELS[m.party])}</span>
                            <button type="button" className="text-om-faint hover:text-om-blocked" onClick={() => router.delete(`/admin/shipbuilding/project-members/${m.id}`, { preserveScroll: true })} title={__('Remove')}><Icon name="x" size={14} /></button>
                        </li>
                    ))}
                    {members.length === 0 && <li className="py-1.5 text-om-faint">{__('No members yet.')}</li>}
                </ul>
                <div className="flex flex-wrap gap-2">
                    <select value={member.user_id} onChange={(e) => setMember({ user_id: e.target.value, party: candidates.find((c) => String(c.id) === e.target.value)?.party ?? member.party })} className="rounded-om border border-om-line bg-om-bg px-2 py-1.5 text-[13px]">
                        <option value="">{__('— Choose a surveyor or owner representative —')}</option>
                        {candidates.map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}
                    </select>
                    <Button size="sm" variant="secondary" disabled={!member.user_id} onClick={() => router.post(`/admin/shipbuilding/projects/${project.id}/members`, member, { preserveScroll: true })}>{__('Add member')}</Button>
                </div>
                {candidates.length === 0 && <p className="text-[12px] text-om-faint mt-1">{__('Create users with the Surveyor or Owner representative role under Users first.')}</p>}
            </section>

            <ResourceFormDrawer
                {...drawer.props}
                action={`/admin/shipbuilding/projects/${project.id}/inspections`}
                fields={fields}
                initial={() => ({ itp_item_id: '', hull_unit_id: '', work_package_id: '', location: '', requested_for: local(new Date(Date.now() + 26 * 3600 * 1000)), notes: '' })}
                title={{ create: __('Call inspection'), edit: __('Call inspection') }}
            />
            <Modal open={postponing !== null} onClose={() => setPostponing(null)} title={postponing ? __('Postpone :request', { request: postponing.request_no }) : ''}>
                <form onSubmit={(e) => { e.preventDefault(); router.post(`/admin/shipbuilding/inspections/${postponing.id}/postpone`, { requested_for: when }, { preserveScroll: true, onSuccess: () => setPostponing(null) }); }} className="space-y-3">
                    <input type="datetime-local" value={when} onChange={(e) => setWhen(e.target.value)} className="block w-full rounded-om border border-om-line bg-om-bg px-3 py-2 text-[14px]" />
                    <div className="flex justify-end gap-2">
                        <Button variant="secondary" type="button" onClick={() => setPostponing(null)}>{__('Cancel')}</Button>
                        <Button type="submit" disabled={!when}>{__('Postpone')}</Button>
                    </div>
                </form>
            </Modal>
        </>
    );
}

ProjectInspections.layout = (page) => <AppLayout>{page}</AppLayout>;
