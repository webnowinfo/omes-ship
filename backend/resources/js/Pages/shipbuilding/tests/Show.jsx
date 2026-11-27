import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, InlineAlert, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { PARTY_LABELS } from '../../../components/shipbuilding/InspectionList';
import { PUNCH_STATUS_LABELS, READINESS_KIND_LABELS, TEST_STAGE_LABELS, TEST_STATUS_LABELS, TEST_STATUS_TONE } from '../../../components/shipbuilding/labels';
import { apiCall } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

const RESULT_LABELS = { accepted: 'Accepted', accepted_with_comments: 'Accepted with comments', rejected: 'Rejected', waived: 'Waived' };

/** One item of the test: what to check, and its result entered on the spot. */
function ResultCard({ result, editable, onRecorded }) {
    const toast = useToast();
    const [value, setValue] = useState(result.value_type === 'boolean' ? '' : (result.value ?? ''));
    const [comment, setComment] = useState(result.comment ?? '');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    const save = async (payload) => {
        setBusy(true);
        setError(null);
        const res = await apiCall(`/admin/shipbuilding/test-results/${result.id}`, 'POST', { comment: comment || null, ...payload });
        const json = await res.json().catch(() => ({}));
        setBusy(false);
        if (!res.ok) {
            setError(json.errors ? Object.values(json.errors).flat()[0] : json.message);
            return;
        }
        toast({ severity: json.data.is_passed ? 'success' : 'warning', title: json.message });
        onRecorded(result.id, json.data, json.finishProblem);
    };

    const verdict = result.is_passed === null ? null : result.is_passed;
    const border = verdict === null ? 'border-om-line' : verdict ? 'border-om-done' : 'border-om-blocked';

    return (
        <li className={`bg-om-card border-l-4 ${border} border border-om-line rounded-om p-4`}>
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <div className="text-[15px] text-om-ink"><span className="text-om-faint tabular-nums mr-2">{result.sort_order}</span>{result.description}</div>
                    {(result.acceptance_criteria || result.limits) && (
                        <div className="text-[13px] text-om-muted mt-0.5">{[result.acceptance_criteria, result.limits].filter(Boolean).join(' · ')}</div>
                    )}
                    {(result.witness_owner || result.witness_class) && (
                        <div className="text-[12px] text-om-pending mt-0.5">{__('Witness')}: {[result.witness_owner && __('Owner'), result.witness_class && __('Class')].filter(Boolean).join(', ')}</div>
                    )}
                </div>
                {verdict !== null && (
                    <div className="text-right text-[13px]">
                        <div className={`font-semibold ${verdict ? 'text-om-done' : 'text-om-blocked'}`}>{verdict ? __('Pass') : __('Fail')}{result.value && result.value_type !== 'boolean' && ` · ${result.value}${result.unit ? ` ${result.unit}` : ''}`}</div>
                        <div className="text-om-faint text-[12px]">{result.recorded_by} · {result.recorded_at}</div>
                    </div>
                )}
            </div>
            {result.comment && !editable && <p className="text-[13px] text-om-muted mt-1">{result.comment}</p>}

            {editable && (
                <div className="mt-3 space-y-2">
                    {result.value_type === 'number' && (
                        <form className="flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); save({ value }); }}>
                            <input type="number" step="any" inputMode="decimal" value={value} onChange={(e) => setValue(e.target.value)} aria-label={__('Measured value')}
                                className="w-40 rounded-om border border-om-line bg-om-bg px-3 py-2.5 text-[18px] tabular-nums" />
                            {result.unit && <span className="self-center text-om-muted">{result.unit}</span>}
                            <Button type="submit" size="lg" disabled={busy || value === ''}>{__('Save')}</Button>
                        </form>
                    )}
                    {result.value_type === 'text' && (
                        <textarea value={value} onChange={(e) => setValue(e.target.value)} rows={2} aria-label={__('Finding')} className="w-full rounded-om border border-om-line bg-om-bg px-3 py-2 text-[14px]" />
                    )}
                    <input value={comment} onChange={(e) => setComment(e.target.value)} placeholder={__('Comment (optional)')} className="w-full rounded-om border border-om-line bg-om-bg px-3 py-2 text-[13px]" />
                    {result.value_type === 'boolean' && (
                        <div className="flex gap-2">
                            <Button size="lg" variant="success" disabled={busy} onClick={() => save({ value: true })}>{__('Pass')}</Button>
                            <Button size="lg" variant="danger" disabled={busy} onClick={() => save({ value: false })}>{__('Fail')}</Button>
                        </div>
                    )}
                    {result.value_type === 'text' && (
                        <div className="flex gap-2">
                            <Button size="lg" variant="success" disabled={busy || value === ''} onClick={() => save({ value, passed: true })}>{__('Pass')}</Button>
                            <Button size="lg" variant="danger" disabled={busy || value === ''} onClick={() => save({ value, passed: false })}>{__('Fail')}</Button>
                        </div>
                    )}
                    {error && <p className="text-[13px] text-om-blocked">{error}</p>}
                </div>
            )}
        </li>
    );
}

/**
 * Running a test (docs/shipbuilding §7.3): readiness first, then each item's
 * result on the spot, the witnesses' signatures, punch items found on the
 * way, and the verdict.
 */
function TestPage() {
    const { project, test, results: initialResults = [], readiness = [], finishProblem: initialProblem, witnesses, punch = [] } = usePage().props;
    const [results, setResults] = useState(initialResults);
    const [finishProblem, setFinishProblem] = useState(initialProblem);
    const [note, setNote] = useState('');
    const [punchText, setPunchText] = useState('');
    const [punchCategory, setPunchCategory] = useState('B');

    const step = (name, data = {}) => router.post(`/admin/shipbuilding/tests/${test.id}/step`, { step: name, ...data }, { preserveScroll: true });
    const recorded = (id, data, problem) => {
        setResults((rows) => rows.map((r) => (r.id === id ? { ...r, ...data } : r)));
        setFinishProblem(problem);
    };
    const raisePunch = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/projects/${project.id}/punch`, {
            description: punchText, category: punchCategory, raised_by_party: 'yard_qc', test_id: test.id, system_id: test.system?.id,
        }, { preserveScroll: true, onSuccess: () => setPunchText('') });
    };
    const done = results.filter((r) => r.is_passed !== null).length;
    const readinessLink = (m) => ({
        punch: `/admin/shipbuilding/projects/${project.id}/punch`,
        spool: `/admin/shipbuilding/projects/${project.id}/spools?system=${test.system?.id}`,
        cable: `/admin/shipbuilding/projects/${project.id}/cables`,
        equipment: `/admin/shipbuilding/projects/${project.id}/equipment`,
    }[m.kind]);

    return (
        <>
            <Head title={`${test.test_no} · ${test.title}`} />
            <ProjectHeader project={project} active="tests" />
            <div className="max-w-4xl space-y-4">
                <div>
                    <p className="text-[12.5px] text-om-faint"><Link href={`/admin/shipbuilding/projects/${project.id}/tests`} className="underline">{__('Tests')}</Link></p>
                    <h2 className="text-[20px] font-semibold text-om-ink"><span className="font-mono">{test.test_no}</span> · {test.title}</h2>
                    <p className="text-[13px] text-om-muted">
                        {test.system && <Link href={`/admin/shipbuilding/systems/${test.system.id}`} className="underline">{test.system.code} {test.system.name}</Link>}
                        {' · '}{__(TEST_STAGE_LABELS[test.stage] ?? test.stage)} · <span className="font-mono">{test.procedure_code} rev {test.procedure_revision}</span>
                        {test.planned_at && ` · ${__('planned :at', { at: test.planned_at })}`}
                    </p>
                    <p className="text-[14px] mt-1">
                        <span className={`font-semibold ${TEST_STATUS_TONE[test.status] ?? 'text-om-ink'}`}>{__(TEST_STATUS_LABELS[test.status] ?? test.status)}</span>
                        <span className="text-om-muted"> · {__(':done of :n results', { done, n: results.length })}</span>
                        {test.finished_at && <span className="text-om-muted"> · {__('finished :at by :by', { at: test.finished_at, by: test.finished_by ?? '—' })}</span>}
                        {test.retest_of && <> · <Link href={`/admin/shipbuilding/tests/${test.retest_of.id}`} className="underline">{__('retest of :test', { test: test.retest_of.test_no })}</Link></>}
                        {test.retested_by && <> · <Link href={`/admin/shipbuilding/tests/${test.retested_by.id}`} className="underline">{__('retested as :test', { test: test.retested_by.test_no })}</Link></>}
                    </p>
                    {test.result_note && <p className="text-[13px] mt-1 whitespace-pre-line">{test.result_note}</p>}
                </div>

                <div className="flex flex-wrap gap-2">
                    {test.status === 'planned' && <Button size="lg" disabled={readiness.length > 0} onClick={() => step('ready')}>{__('Make ready')}</Button>}
                    {test.status === 'ready' && <Button size="lg" onClick={() => step('start')}>{__('Start test')}</Button>}
                    {test.can_call_witnesses && !witnesses && !['passed', 'passed_with_punch', 'failed'].includes(test.status) && <Button size="lg" variant="secondary" onClick={() => step('witnesses')}>{__('Call witnesses')}</Button>}
                    {test.status === 'failed' && !test.retested_by && <Button size="lg" onClick={() => step('retest')}>{__('Plan the retest')}</Button>}
                </div>

                {test.status === 'planned' && (readiness.length === 0
                    ? <InlineAlert severity="success" title={__('The system is ready for this test.')} />
                    : (
                        <section className="bg-om-card border border-om-line rounded-om p-4">
                            <h3 className="text-[15px] font-semibold text-om-ink mb-1">{__('Not ready yet — :n outstanding', { n: readiness.length })}</h3>
                            <ul className="text-[13px] divide-y divide-om-line">
                                {readiness.map((m) => (
                                    <li key={`${m.kind}-${m.id}`} className="py-1.5 flex justify-between gap-3">
                                        <span><span className="text-om-muted">{__(READINESS_KIND_LABELS[m.kind] ?? m.kind)}:</span> <Link href={readinessLink(m)} className="font-mono underline text-om-ink">{m.label}</Link></span>
                                        <span className="text-om-faint">{m.status}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}

                {witnesses && (
                    <section className="bg-om-card border border-om-line rounded-om p-4 text-[13px]">
                        <h3 className="text-[15px] font-semibold text-om-ink mb-1">
                            {__('Witnesses')} · <Link href={`/admin/shipbuilding/projects/${project.id}/inspections`} className="font-mono underline">{witnesses.request_no}</Link>
                            <span className="text-om-muted font-normal"> · {witnesses.requested_for}</span>
                        </h3>
                        <ul className="flex flex-wrap gap-4">
                            {witnesses.parties.map((p) => (
                                <li key={p.party}>
                                    <span className="text-om-muted">{__(PARTY_LABELS[p.party] ?? p.party)}:</span>{' '}
                                    {p.result ? <span className={p.result === 'rejected' ? 'text-om-blocked' : 'text-om-done'}>{__(RESULT_LABELS[p.result] ?? p.result)}{p.by && ` · ${p.by}`}</span> : <span className="text-om-pending">{__('not signed')}</span>}
                                    {p.comments && <div className="text-om-faint">{p.comments}</div>}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <ol className="space-y-2">
                    {results.map((r) => <ResultCard key={r.id} result={r} editable={test.status === 'in_progress'} onRecorded={recorded} />)}
                </ol>

                <section className="bg-om-card border border-om-line rounded-om p-4 text-[13px]">
                    <h3 className="text-[15px] font-semibold text-om-ink mb-1">{__('Punch items from this test')}</h3>
                    {punch.length === 0 && <p className="text-om-faint">{__('None.')}</p>}
                    <ul className="mb-2">{punch.map((p) => <li key={p.id}><span className="font-mono">{p.punch_no}</span> <span className="text-om-faint">{p.category}</span> {p.description} · <span className="text-om-muted">{__(PUNCH_STATUS_LABELS[p.status] ?? p.status)}</span></li>)}</ul>
                    {!['passed', 'passed_with_punch', 'failed'].includes(test.status) && (
                        <form className="flex flex-wrap gap-2" onSubmit={raisePunch}>
                            <select value={punchCategory} onChange={(e) => setPunchCategory(e.target.value)} className="rounded-om border border-om-line bg-om-bg px-2 py-1.5" aria-label={__('Category')}>
                                {['A', 'B', 'C'].map((c) => <option key={c} value={c}>{c}</option>)}
                            </select>
                            <input value={punchText} onChange={(e) => setPunchText(e.target.value)} placeholder={__('What was found')} className="flex-1 min-w-[200px] rounded-om border border-om-line bg-om-bg px-2 py-1.5" />
                            <Button type="submit" variant="secondary" disabled={punchText.trim() === ''}>{__('Raise punch item')}</Button>
                        </form>
                    )}
                </section>

                {test.status === 'in_progress' && (
                    <section className="bg-om-card border border-om-line rounded-om p-4">
                        <h3 className="text-[15px] font-semibold text-om-ink mb-2">{__('Finish the test')}</h3>
                        {finishProblem && <p className="text-[13px] text-om-pending mb-2">{finishProblem}</p>}
                        <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={2} placeholder={__('Note on the result (optional)')} className="w-full rounded-om border border-om-line bg-om-bg px-3 py-2 text-[13px] mb-2" />
                        <Button size="lg" disabled={Boolean(finishProblem)} onClick={() => step('finish', { note: note || null })}>{__('Finish')}</Button>
                    </section>
                )}
            </div>
        </>
    );
}

/** Keyed by the test, so moving to a retest starts from that test's own results. */
export default function TestShow() {
    const { test } = usePage().props;
    return <TestPage key={test.id} />;
}

TestShow.layout = (page) => <AppLayout>{page}</AppLayout>;
