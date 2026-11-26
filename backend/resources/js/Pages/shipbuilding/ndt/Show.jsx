import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import useConfirm from '../../../components/useConfirm';
import { JOINT_STATUS_LABELS } from '../../../components/shipbuilding/welding';
import { mm } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const STATUS_LABELS = { requested: 'Requested', in_progress: 'In progress', reported: 'Reported' };
const STATUS_PILL = { requested: 'pending', in_progress: 'running', reported: 'done' };

/** The result form of one joint: accepted, or rejected with the ISO 6520-1 imperfection. */
function ResultForm({ request, joint, inspectors }) {
    const [data, setData] = useState({ inspector_worker_id: inspectors[0]?.id ?? '', result: 'accepted', defect_code: '', defect_position_mm: '', defect_length_mm: '', report_no: '' });
    const [errors, setErrors] = useState({});
    const set = (k) => (e) => setData({ ...data, [k]: e.target.value });
    const submit = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/ndt-requests/${request.id}/results`, { ...data, weld_joint_id: joint.weld_joint_id }, { preserveScroll: true, onError: setErrors });
    };
    const input = 'rounded-om border border-om-line bg-om-bg px-2 py-1 text-[13px]';

    return (
        <form onSubmit={submit} className="mt-2 flex flex-wrap items-end gap-2">
            <label className="text-[12px] text-om-muted">{__('Inspector')}
                <select value={data.inspector_worker_id} onChange={set('inspector_worker_id')} className={`${input} block`}>
                    {inspectors.map((i) => <option key={i.id} value={i.id}>{i.name}{i.status !== 'valid' && i.status !== 'expiring' ? ` (${__(i.status)})` : ''}</option>)}
                </select>
            </label>
            <label className="text-[12px] text-om-muted">{__('Result')}
                <select value={data.result} onChange={set('result')} className={`${input} block`}>
                    <option value="accepted">{__('Accepted')}</option>
                    <option value="rejected">{__('Rejected')}</option>
                </select>
            </label>
            {data.result === 'rejected' && (
                <>
                    <label className="text-[12px] text-om-muted">{__('Imperfection (ISO 6520-1)')}<input value={data.defect_code} onChange={set('defect_code')} placeholder="2011" className={`${input} block w-24 font-mono`} /></label>
                    <label className="text-[12px] text-om-muted">{__('At (mm)')}<input type="number" value={data.defect_position_mm} onChange={set('defect_position_mm')} className={`${input} block w-24`} /></label>
                    <label className="text-[12px] text-om-muted">{__('Length (mm)')}<input type="number" value={data.defect_length_mm} onChange={set('defect_length_mm')} className={`${input} block w-24`} /></label>
                </>
            )}
            <label className="text-[12px] text-om-muted">{__('Report no.')}<input value={data.report_no} onChange={set('report_no')} className={`${input} block w-28`} /></label>
            <Button size="sm" type="submit" variant={data.result === 'rejected' ? 'danger' : 'primary'}>{__('Record result')}</Button>
            {Object.values(errors).length > 0 && <p className="w-full text-[12.5px] text-om-blocked">{Object.values(errors).join(' ')}</p>}
        </form>
    );
}

/** One NDT request: its joints, their results, and result entry for the ones still waiting. */
export default function NdtRequestShow() {
    const { project, request, joints = [], inspectors = [] } = usePage().props;
    const { confirm, dialog } = useConfirm();
    const withdraw = () => confirm({ title: __('Withdraw request :request?', { request: request.request_no }), confirmLabel: __('Withdraw') }, () => router.delete(`/admin/shipbuilding/ndt-requests/${request.id}`));
    const noResults = joints.every((j) => j.results.length === 0);

    return (
        <>
            <Head title={`${request.request_no} · ${project.code}`} />
            <ProjectHeader project={project} active="ndt" />
            <div className="bg-om-card border border-om-line rounded-om p-5 mb-4 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div className="flex items-center gap-2">
                        <h2 className="text-[19px] font-semibold font-mono text-om-ink">{request.request_no}</h2>
                        <StatusPill status={STATUS_PILL[request.status]} pulse={false} label={__(STATUS_LABELS[request.status] ?? request.status)} />
                    </div>
                    <p className="text-[13px] text-om-muted">
                        {request.method} · {request.company ?? __('Yard NDT team')} · {request.requested_at}{request.requested_by && ` · ${request.requested_by}`}
                    </p>
                    {request.extension_of && <p className="text-[13px] text-om-pending">{__('Sampling extension of')} <Link href={`/admin/shipbuilding/ndt-requests/${request.extension_of.id}`} className="underline">{request.extension_of.request_no}</Link></p>}
                    {request.extensions.length > 0 && <p className="text-[13px] text-om-pending">{__('Extended by')} {request.extensions.map((e) => <Link key={e.id} href={`/admin/shipbuilding/ndt-requests/${e.id}`} className="underline mr-2">{e.request_no}</Link>)}</p>}
                    {request.notes && <p className="text-[13px] text-om-muted mt-1">{request.notes}</p>}
                </div>
                <div className="flex gap-2">
                    <Link href={`/admin/shipbuilding/projects/${project.id}/ndt`}><Button variant="secondary">{__('All NDT')}</Button></Link>
                    {noResults && <Button variant="danger" onClick={withdraw}>{__('Withdraw')}</Button>}
                </div>
            </div>
            {inspectors.length === 0 && <p className="mb-3 text-[13px] text-om-blocked">{__('Nobody holds a :method qualification. Add it under Qualifications (category NDT).', { method: request.method })}</p>}

            <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line">
                {joints.map((j) => (
                    <div key={j.weld_joint_id} className="px-4 py-3 text-[13px]">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <span>
                                <span className="font-mono text-om-ink font-medium">{j.joint_no}</span>
                                <span className="text-om-muted"> · {j.unit_code} · {j.joint_type} · {j.thickness_mm ? `${mm(j.thickness_mm)} mm` : '—'}</span>
                                <span className="text-om-muted"> · {j.extent_mm ? __(':n of :len mm', { n: mm(j.extent_mm), len: mm(j.length_mm) }) : __('full length')}</span>
                                {j.welders.length > 0 && <span className="text-om-faint"> · {j.welders.join(', ')}</span>}
                            </span>
                            <span className={j.status === 'repair' ? 'text-om-blocked font-medium' : 'text-om-muted'}>{__(JOINT_STATUS_LABELS[j.status] ?? j.status)}</span>
                        </div>
                        {j.results.map((r) => (
                            <div key={r.id} className={`mt-1 text-[12.5px] ${r.result === 'rejected' ? 'text-om-blocked' : 'text-om-ink'}`}>
                                {r.result === 'rejected' ? __('Rejected') : __('Accepted')} · {r.examined_at} · {r.inspector}
                                {r.defect_code && ` · ${r.defect_code}`}{r.defect_position_mm && ` @ ${mm(r.defect_position_mm)} mm`}{r.defect_length_mm && `, ${mm(r.defect_length_mm)} mm`}
                                {r.report_no && ` · ${__('report')} ${r.report_no}`}
                            </div>
                        ))}
                        {j.status === 'ndt_pending' && inspectors.length > 0 && <ResultForm request={request} joint={j} inspectors={inspectors} />}
                    </div>
                ))}
            </div>
            {dialog}
        </>
    );
}

NdtRequestShow.layout = (page) => <AppLayout>{page}</AppLayout>;
