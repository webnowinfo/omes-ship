import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { CAMPAIGN_KIND_LABELS, CAMPAIGN_STATUS_LABELS, TEST_STATUS_LABELS, TEST_STATUS_TONE } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/** Add a trial item to a campaign: a trial procedure of its kind, on a system. */
function AddTrialItem({ campaign, systems, procedures }) {
    const [form, setForm] = useState({ system_id: '', test_procedure_id: '', planned_at: '' });
    const input = 'rounded-om border border-om-line bg-om-bg px-2 py-1.5 text-[13px]';
    const submit = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/trial-campaigns/${campaign.id}/tests`, { ...form, planned_at: form.planned_at || null }, { preserveScroll: true, onSuccess: () => setForm({ system_id: '', test_procedure_id: '', planned_at: '' }) });
    };
    if (procedures.length === 0) {
        return <p className="text-[12.5px] text-om-faint">{__('No active trial procedure of this kind yet — add one under Test procedures.')}</p>;
    }

    return (
        <form onSubmit={submit} className="flex flex-wrap gap-2 mt-2">
            <select required value={form.test_procedure_id} onChange={(e) => setForm({ ...form, test_procedure_id: e.target.value })} className={input} aria-label={__('Procedure')}>
                <option value="">{__('— Trial item —')}</option>
                {procedures.map((p) => <option key={p.id} value={p.id}>{p.code} rev {p.revision} — {p.title}</option>)}
            </select>
            <select required value={form.system_id} onChange={(e) => setForm({ ...form, system_id: e.target.value })} className={input} aria-label={__('System')}>
                <option value="">{__('— System —')}</option>
                {systems.map((s) => <option key={s.id} value={s.id}>{s.code} {s.name}</option>)}
            </select>
            <input type="datetime-local" value={form.planned_at} onChange={(e) => setForm({ ...form, planned_at: e.target.value })} className={input} aria-label={__('Planned for')} />
            <Button type="submit" variant="secondary">{__('Add trial item')}</Button>
        </form>
    );
}

/** Dock trial and sea trials: the campaigns, their dates, and the trial items run as tests. */
export default function ProjectTrials() {
    const { project, campaigns = [], systems = [], procedures = [], stagesByKind = {} } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'kind', label: 'Campaign', type: 'select', required: true, options: Object.entries(CAMPAIGN_KIND_LABELS).map(([value, label]) => ({ value, label })) },
        { name: 'name', label: 'Name', required: true, help: 'e.g. Sea trials 1 — Baltic' },
        { name: 'planned_start', label: 'Planned start', type: 'date' },
        { name: 'planned_end', label: 'Planned end', type: 'date' },
        { name: 'actual_start', label: 'Actual start', type: 'datetime' },
        { name: 'actual_end', label: 'Actual end', type: 'datetime' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];
    const initial = (r) => ({
        kind: str(r?.kind ?? 'sea'), name: str(r?.name), planned_start: str(r?.planned_start), planned_end: str(r?.planned_end),
        actual_start: str(r?.actual_start), actual_end: str(r?.actual_end), notes: str(r?.notes),
    });

    return (
        <>
            <Head title={`${project.code} · ${__('Trials')}`} />
            <ProjectHeader project={project} active="trials" />
            <div className="flex items-center justify-between mb-3">
                <h2 className="text-[17px] font-semibold text-om-ink">{__('Trial campaigns')}</h2>
                <Button onClick={drawer.create}>{__('New campaign')}</Button>
            </div>
            {campaigns.length === 0 && <p className="text-[13px] text-om-faint">{__('No trial campaigns yet. Plan the dock trial and the sea trials here.')}</p>}
            <div className="space-y-4">
                {campaigns.map((c) => (
                    <section key={c.id} className="bg-om-card border border-om-line rounded-om p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 className="text-[15px] font-semibold text-om-ink">{c.name} <span className="text-om-muted font-normal">· {__(CAMPAIGN_KIND_LABELS[c.kind] ?? c.kind)}</span></h3>
                                <p className="text-[12.5px] text-om-muted">
                                    {__('Planned')}: {c.planned_start ?? '—'} → {c.planned_end ?? '—'}
                                    {c.actual_start && ` · ${__('Actual')}: ${c.actual_start} → ${c.actual_end ?? '…'}`}
                                    {' · '}<span className={c.status === 'under_way' ? 'text-om-running font-medium' : c.status === 'completed' ? 'text-om-done' : ''}>{__(CAMPAIGN_STATUS_LABELS[c.status] ?? c.status)}</span>
                                </p>
                                {c.notes && <p className="text-[13px] mt-1 whitespace-pre-line">{c.notes}</p>}
                            </div>
                            <div className="flex gap-2">
                                <Button size="sm" variant="secondary" onClick={() => drawer.edit(c)}>{__('Edit')}</Button>
                                <Button size="sm" variant="danger" onClick={() => window.confirm(__('Delete campaign :name?', { name: c.name })) && router.delete(`/admin/shipbuilding/trial-campaigns/${c.id}`, { preserveScroll: true })}>{__('Delete')}</Button>
                            </div>
                        </div>
                        <table className="w-full text-[13px] mt-3">
                            <tbody className="divide-y divide-om-line">
                                {c.tests.length === 0 && <tr><td className="py-1.5 text-om-faint">{__('No trial items yet.')}</td></tr>}
                                {c.tests.map((t) => (
                                    <tr key={t.id}>
                                        <td className="py-1.5 pr-3"><Link href={`/admin/shipbuilding/tests/${t.id}`} className="font-mono underline text-om-ink">{t.test_no}</Link></td>
                                        <td className="py-1.5 pr-3">{t.title}{t.retest_of_id && <span className="text-om-faint"> · {__('retest')}</span>}</td>
                                        <td className="py-1.5 pr-3 font-mono">{t.system}</td>
                                        <td className="py-1.5 pr-3 text-om-muted">{t.finished_at ?? t.planned_at ?? '—'}</td>
                                        <td className={`py-1.5 ${TEST_STATUS_TONE[t.status] ?? ''}`}>{__(TEST_STATUS_LABELS[t.status] ?? t.status)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <AddTrialItem campaign={c} systems={systems} procedures={procedures.filter((p) => (stagesByKind[c.kind] ?? []).includes(p.stage))} />
                    </section>
                ))}
            </div>
            <ResourceFormDrawer {...drawer.props} action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/trial-campaigns' : `/admin/shipbuilding/projects/${project.id}/trials`} fields={fields} initial={initial} title={{ create: __('New campaign'), edit: __('Edit campaign') }} />
        </>
    );
}

ProjectTrials.layout = (page) => <AppLayout>{page}</AppLayout>;
