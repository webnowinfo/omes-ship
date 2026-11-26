import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { mm } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const STATUS_LABELS = { requested: 'Requested', in_progress: 'In progress', reported: 'Reported' };
const STATUS_PILL = { requested: 'pending', in_progress: 'running', reported: 'done' };

/** Joints due for one method: tick the ones to send, adjust the length to examine, create the request. */
function DuePanel({ project, method, rows, companies }) {
    const [selected, setSelected] = useState(() => Object.fromEntries(rows.map((r) => [r.id, true])));
    const [extents, setExtents] = useState(() => Object.fromEntries(rows.map((r) => [r.id, r.extent_mm ?? ''])));
    const [company, setCompany] = useState('');
    const chosen = rows.filter((r) => selected[r.id]);

    const create = () => router.post(`/admin/shipbuilding/projects/${project.id}/ndt`, {
        method,
        ndt_company_id: company || null,
        joints: chosen.map((r) => ({ weld_joint_id: r.id, extent_mm: extents[r.id] === '' ? null : Number(extents[r.id]) })),
    });

    return (
        <section className="bg-om-card border border-om-line rounded-om p-4">
            <div className="flex flex-wrap items-center justify-between gap-3 mb-2">
                <h3 className="text-[14px] font-semibold text-om-ink">{__(':method due', { method })} <span className="text-om-faint font-normal">· {rows.length}</span></h3>
                <div className="flex items-center gap-2">
                    <select value={company} onChange={(e) => setCompany(e.target.value)} className="rounded-om border border-om-line bg-om-bg px-2 py-1.5 text-[13px]">
                        <option value="">{__('Yard NDT team')}</option>
                        {companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </select>
                    <Button size="sm" leftIcon={<Icon name="send" size={14} />} disabled={chosen.length === 0} onClick={create}>{__('Request :method for :n joints', { method, n: chosen.length })}</Button>
                </div>
            </div>
            <table className="w-full text-[13px]">
                <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                    <tr><th className="py-1 w-8" /><th className="py-1">{__('Joint')}</th><th className="py-1">{__('Unit')}</th><th className="py-1 text-right">{__('Length (mm)')}</th><th className="py-1 text-right">{__('Extent')}</th><th className="py-1 text-right">{__('Examine (mm)')}</th></tr>
                </thead>
                <tbody className="divide-y divide-om-line">
                    {rows.map((r) => (
                        <tr key={r.id}>
                            <td className="py-1"><input type="checkbox" checked={!!selected[r.id]} onChange={(e) => setSelected({ ...selected, [r.id]: e.target.checked })} aria-label={r.joint_no} /></td>
                            <td className="py-1 font-mono text-om-ink">{r.joint_no}</td>
                            <td className="py-1 font-mono">{r.unit_code}</td>
                            <td className="py-1 text-right tabular-nums">{mm(r.length_mm)}</td>
                            <td className="py-1 text-right tabular-nums">{Number(r.extent_pct).toLocaleString()} %</td>
                            <td className="py-1 text-right">
                                <input type="number" min={1} value={extents[r.id]} placeholder={__('full')} onChange={(e) => setExtents({ ...extents, [r.id]: e.target.value })}
                                    className="w-24 rounded-om border border-om-line bg-om-bg px-2 py-0.5 text-right text-[13px]" />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}

/**
 * NDT of a project: the backlog (joints past VT still due per method), the
 * requests and their progress, and the sampling extension rule.
 */
export default function ProjectNdt() {
    const { project, due = {}, requests = [], companies = [] } = usePage().props;
    const [extension, setExtension] = useState(String(project.ndt_extension_joints ?? 2));
    const backlog = Object.values(due).reduce((n, rows) => n + rows.length, 0);

    return (
        <>
            <Head title={`${project.code} · ${__('NDT')}`} />
            <ProjectHeader project={project} active="ndt" />

            <div className="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4">
                <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
                    <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__('NDT backlog')}</div>
                    <div className={`text-[24px] font-semibold tabular-nums ${backlog ? 'text-om-pending' : 'text-om-ink'}`}>{backlog}</div>
                    <div className="text-[12px] text-om-muted">{__('joints welded, not yet examined')}</div>
                </div>
                {Object.entries(due).map(([method, rows]) => (
                    <div key={method} className="bg-om-card border border-om-line rounded-om px-4 py-3">
                        <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{method}</div>
                        <div className="text-[24px] font-semibold tabular-nums text-om-ink">{rows.length}</div>
                    </div>
                ))}
            </div>

            <div className="space-y-4">
                {Object.entries(due).map(([method, rows]) => <DuePanel key={method} project={project} method={method} rows={rows} companies={companies} />)}
                {backlog === 0 && <p className="bg-om-card border border-om-line rounded-om px-4 py-3 text-[13px] text-om-muted">{__('No joint is waiting for NDT. Joints appear here once they pass VT on the weld map.')}</p>}

                <section className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                    <h2 className="px-4 pt-3 text-[15px] font-semibold text-om-ink">{__('Requests')}</h2>
                    {requests.length === 0 && <p className="px-4 py-3 text-[13px] text-om-faint">{__('No NDT requests yet.')}</p>}
                    {requests.length > 0 && (
                        <table className="w-full text-[13px] mt-2">
                            <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                                <tr><th className="px-4 py-2">{__('Request')}</th><th className="px-4 py-2">{__('Method')}</th><th className="px-4 py-2">{__('Requested')}</th><th className="px-4 py-2">{__('By')}</th><th className="px-4 py-2 text-right">{__('Results')}</th><th className="px-4 py-2">{__('Status')}</th></tr>
                            </thead>
                            <tbody className="divide-y divide-om-line">
                                {requests.map((r) => (
                                    <tr key={r.id}>
                                        <td className="px-4 py-2"><Link href={`/admin/shipbuilding/ndt-requests/${r.id}`} className="font-mono text-om-ink underline">{r.request_no}</Link>{r.extension_of && <div className="text-[12px] text-om-pending">{__('extension of :request', { request: r.extension_of })}</div>}</td>
                                        <td className="px-4 py-2">{r.method}</td>
                                        <td className="px-4 py-2">{r.requested_at}</td>
                                        <td className="px-4 py-2">{r.company ?? __('Yard NDT team')}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">{r.results} / {r.joints}{r.rejected > 0 && <span className="text-om-blocked"> · {__(':n rejected', { n: r.rejected })}</span>}</td>
                                        <td className="px-4 py-2"><StatusPill status={STATUS_PILL[r.status]} pulse={false} label={__(STATUS_LABELS[r.status] ?? r.status)} /></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>

                <section className="bg-om-card border border-om-line rounded-om p-4">
                    <h2 className="text-[15px] font-semibold text-om-ink">{__('Sampling extension')}</h2>
                    <p className="text-[12.5px] text-om-muted mb-2">{__('When a sampled joint is rejected, this many further joints by the same welder and WPS go on a new request. Class rules differ; 0 switches it off.')}</p>
                    <div className="flex items-center gap-2">
                        <input type="number" min={0} max={20} value={extension} onChange={(e) => setExtension(e.target.value)} className="w-20 rounded-om border border-om-line bg-om-bg px-2 py-1.5 text-[13px]" />
                        <Button size="sm" variant="secondary" onClick={() => router.put(`/admin/shipbuilding/projects/${project.id}/ndt-settings`, { ndt_extension_joints: Number(extension) }, { preserveScroll: true })}>{__('Save')}</Button>
                    </div>
                </section>
            </div>
        </>
    );
}

ProjectNdt.layout = (page) => <AppLayout>{page}</AppLayout>;
