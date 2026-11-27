import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { COMPLETION_STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

/** One system × stage: signed, waiting for the owner, ready for the yard, or what blocks it. */
function StageCell({ system, stage, cell }) {
    const sign = () => router.post(`/admin/shipbuilding/systems/${system.id}/completions`, { stage }, { preserveScroll: true });
    const owner = () => window.confirm(__('Record the owner\'s paper signature for :stage of :system?', { stage: __(COMPLETION_STAGE_LABELS[stage]), system: system.code }))
        && router.post(`/admin/shipbuilding/system-completions/${cell.id}/owner`, {}, { preserveScroll: true });
    const withdraw = () => window.confirm(__('Withdraw the signatures of :stage of :system?', { stage: __(COMPLETION_STAGE_LABELS[stage]), system: system.code }))
        && router.delete(`/admin/shipbuilding/system-completions/${cell.id}`, { preserveScroll: true });

    switch (cell.state) {
        case 'complete':
            return (
                <div className="text-om-done">
                    <div className="font-medium">✓ {__('Complete')}</div>
                    <div className="text-[11.5px] text-om-muted">{__('Yard')}: {cell.yard} {cell.yard_at}</div>
                    <div className="text-[11.5px] text-om-muted">{__('Owner')}: {cell.owner} {cell.owner_at}{cell.on_behalf && ` (${__('paper')})`}</div>
                    <button type="button" onClick={withdraw} className="text-[11.5px] underline text-om-faint">{__('Withdraw')}</button>
                </div>
            );
        case 'covered':
            return <div className="text-om-done text-[12px]">✓ {__('Covered by the parent system')}</div>;
        case 'yard_signed':
            return (
                <div>
                    <div className="text-om-running font-medium">{__('Awaiting the owner')}</div>
                    <div className="text-[11.5px] text-om-muted">{__('Yard')}: {cell.yard} {cell.yard_at}</div>
                    <div className="flex gap-2 mt-1">
                        <Button size="sm" variant="secondary" onClick={owner}>{__('Owner signed on paper')}</Button>
                        <button type="button" onClick={withdraw} className="text-[11.5px] underline text-om-faint">{__('Withdraw')}</button>
                    </div>
                </div>
            );
        case 'can_sign':
            return <Button size="sm" onClick={sign}>{__('Sign for the yard')}</Button>;
        default:
            return <ul className="text-[11.5px] text-om-pending space-y-0.5">{cell.problems.map((p) => <li key={p}>{p}</li>)}</ul>;
    }
}

/**
 * The commissioning board (docs/shipbuilding §7.3): every system against
 * mechanical completion, commissioned and handed over — with its tests and
 * open punch items, and the yard's and owner's signatures.
 */
export default function ProjectCommissioning() {
    const { project, rows = [], stages = [], summary } = usePage().props;

    return (
        <>
            <Head title={`${project.code} · ${__('Commissioning')}`} />
            <ProjectHeader project={project} active="commissioning" />
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                <div className="bg-om-card border border-om-line rounded-om px-4 py-3"><div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__('Systems')}</div><div className="text-[22px] font-semibold tabular-nums text-om-ink">{summary.systems}</div></div>
                {stages.map((s) => (
                    <div key={s} className="bg-om-card border border-om-line rounded-om px-4 py-3">
                        <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{__(COMPLETION_STAGE_LABELS[s] ?? s)}</div>
                        <div className="text-[22px] font-semibold tabular-nums text-om-ink">{summary[s]}<span className="text-[14px] text-om-faint"> / {summary.systems}</span></div>
                    </div>
                ))}
            </div>
            <p className="text-[12.5px] text-om-muted mb-2">{__('The yard signs here; the owner countersigns in the portal, or the yard records a paper signature. A stage signed on a system covers its subsystems.')}</p>
            <section className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                {rows.length === 0 ? <p className="px-4 py-3 text-[13px] text-om-faint">{__('No systems yet.')}</p> : (
                    <table className="w-full text-[13px]">
                        <thead className="text-om-muted text-left">
                            <tr>
                                <th className="px-3 py-2">{__('System')}</th>
                                <th className="px-3 py-2">{__('Tests passed')}</th>
                                <th className="px-3 py-2">{__('Open punch A / B / C')}</th>
                                {stages.map((s) => <th key={s} className="px-3 py-2 min-w-[180px]">{__(COMPLETION_STAGE_LABELS[s] ?? s)}</th>)}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-om-line align-top">
                            {rows.map((r) => (
                                <tr key={r.id}>
                                    <td className="px-3 py-2" style={{ paddingLeft: 12 + r.depth * 16 }}>
                                        <Link href={`/admin/shipbuilding/systems/${r.id}`} className="font-mono underline text-om-ink">{r.code}</Link> <span className="text-om-muted">{r.name}</span>
                                    </td>
                                    <td className="px-3 py-2 tabular-nums">{r.tests_total ? <Link href={`/admin/shipbuilding/projects/${project.id}/tests`} className={r.tests_passed === r.tests_total ? 'text-om-done' : ''}>{r.tests_passed} / {r.tests_total}</Link> : <span className="text-om-faint">—</span>}</td>
                                    <td className="px-3 py-2 tabular-nums">
                                        <Link href={`/admin/shipbuilding/projects/${project.id}/punch`}>
                                            <span className={r.punch_a ? 'text-om-blocked font-semibold' : 'text-om-faint'}>{r.punch_a}</span> / <span className={r.punch_b ? 'text-om-pending font-semibold' : 'text-om-faint'}>{r.punch_b}</span> / <span className="text-om-faint">{r.punch_c}</span>
                                        </Link>
                                    </td>
                                    {stages.map((s) => <td key={s} className="px-3 py-2"><StageCell system={r} stage={s} cell={r.stages[s]} /></td>)}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </>
    );
}

ProjectCommissioning.layout = (page) => <AppLayout>{page}</AppLayout>;
