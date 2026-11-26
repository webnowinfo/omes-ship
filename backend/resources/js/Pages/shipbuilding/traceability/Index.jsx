import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon, InlineAlert } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import { PART_STATUS_LABELS, REMNANT_STATUS_LABELS, mm } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const TYPES = [
    { value: 'heat', label: 'Heat number', hint: 'Forward: which blocks contain steel of this heat.' },
    { value: 'lot', label: 'Plate (lot number)', hint: 'Forward: where this plate went.' },
    { value: 'unit', label: 'Hull unit', hint: 'Backward: every heat and certificate in the unit and everything under it.' },
    { value: 'part', label: 'Part', hint: 'Backward: the heats a part was cut from.' },
];
const num = (v, d = 1) => (v === null || v === undefined ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: d }));

function Card({ title, count, children }) {
    return (
        <section className="bg-om-card border border-om-line rounded-om p-4">
            <h2 className="text-[15px] font-semibold text-om-ink mb-2">{title}{count !== undefined && <span className="text-om-faint font-normal"> · {count}</span>}</h2>
            {children}
        </section>
    );
}

function Table({ head, rows, empty }) {
    if (rows.length === 0) return <p className="text-[12.5px] text-om-faint">{empty}</p>;
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-[13px]">
                <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                    <tr>{head.map((h) => <th key={h} className="py-1.5 pr-4">{h}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-om-line">{rows}</tbody>
            </table>
        </div>
    );
}

const certificate = (l) => [l.certificate_type && __('EN 10204 :cert', { cert: l.certificate_type }), l.certificate_no].filter(Boolean).join(' · ') || '—';

function LotRows({ lots }) {
    return lots.map((l) => (
        <tr key={l.id}>
            <td className="py-1.5 pr-4 font-mono text-om-ink">{l.lot_number}</td>
            <td className="py-1.5 pr-4 font-mono">{l.heat_no ?? '—'}</td>
            <td className="py-1.5 pr-4">{l.grade ? `${l.grade}${l.thickness_mm ? ` · ${mm(l.thickness_mm)} mm` : ''}` : l.material_code}</td>
            <td className="py-1.5 pr-4">{certificate(l)}{l.has_certificate && <a href={`/admin/shipbuilding/steel-lots/${l.id}/certificate`} className="ml-2 underline">{__('Scan')}</a>}</td>
            <td className="py-1.5 pr-4">{l.class_stamp ?? '—'}</td>
            <td className="py-1.5 pr-4">{__(l.status.charAt(0).toUpperCase() + l.status.slice(1))}</td>
        </tr>
    ));
}

function Forward({ result }) {
    const [allParts, setAllParts] = useState(false);
    const parts = allParts ? result.parts : result.parts.slice(0, 50);

    return (
        <div className="space-y-4">
            <Card title={__('Plates')} count={result.lots.length}>
                <Table head={[__('Lot'), __('Heat'), __('Grade'), __('Certificate'), __('Class stamp'), __('Status')]} rows={<LotRows lots={result.lots} />} empty={__('No plates.')} />
            </Card>
            <Card title={__('Hull units with this steel')} count={result.units.length}>
                <Table
                    head={[__('Project'), __('Unit'), __('Where'), __('Parts'), __('Weight (t)'), '']}
                    empty={__('Nothing cut from it yet.')}
                    rows={result.units.map((u) => (
                        <tr key={u.id}>
                            <td className="py-1.5 pr-4">{u.project_code}</td>
                            <td className="py-1.5 pr-4 font-mono text-om-ink">{u.code}{u.name && <span className="font-sans text-om-muted"> — {u.name}</span>}</td>
                            <td className="py-1.5 pr-4 font-mono text-om-muted">{u.trail}</td>
                            <td className="py-1.5 pr-4 tabular-nums">{u.parts}</td>
                            <td className="py-1.5 pr-4 tabular-nums">{num(u.weight_t, 3)}</td>
                            <td className="py-1.5 pr-4"><Link href={`/admin/shipbuilding/projects/${u.project_id}/hull`} className="underline">{__('Hull')}</Link></td>
                        </tr>
                    ))}
                />
            </Card>
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <Card title={__('Nests cut from it')} count={result.nests.length}>
                    <Table
                        head={[__('Nest'), __('Project'), __('Cut'), __('From remnant')]}
                        empty={__('No nests cut from it yet.')}
                        rows={result.nests.map((n) => (
                            <tr key={n.id}>
                                <td className="py-1.5 pr-4"><Link href={`/admin/shipbuilding/nests/${n.id}`} className="font-mono underline">{n.nest_no}</Link></td>
                                <td className="py-1.5 pr-4">{n.project_code}</td>
                                <td className="py-1.5 pr-4">{n.cut_at ?? '—'}</td>
                                <td className="py-1.5 pr-4 font-mono">{n.remnant_no ?? '—'}</td>
                            </tr>
                        ))}
                    />
                </Card>
                <Card title={__('Remnants')} count={result.remnants.length}>
                    <Table
                        head={[__('Remnant'), __('Size (mm)'), __('Status')]}
                        empty={__('No remnants of it.')}
                        rows={result.remnants.map((r) => (
                            <tr key={r.id}>
                                <td className="py-1.5 pr-4 font-mono text-om-ink">{r.remnant_no}</td>
                                <td className="py-1.5 pr-4">{mm(r.length_mm)} × {mm(r.width_mm)}</td>
                                <td className="py-1.5 pr-4">{__(REMNANT_STATUS_LABELS[r.status] ?? r.status)}</td>
                            </tr>
                        ))}
                    />
                </Card>
            </div>
            <Card title={__('Parts')} count={result.parts.length}>
                <Table
                    head={[__('Part no.'), __('Project'), __('Unit'), __('Nest'), __('Status')]}
                    empty={__('No parts.')}
                    rows={parts.map((p) => (
                        <tr key={p.id}>
                            <td className="py-1.5 pr-4 font-mono text-om-ink">{p.part_no}</td>
                            <td className="py-1.5 pr-4">{p.project_code}</td>
                            <td className="py-1.5 pr-4 font-mono">{p.unit_code}</td>
                            <td className="py-1.5 pr-4 font-mono">{p.nests ?? '—'}</td>
                            <td className="py-1.5 pr-4">{__(PART_STATUS_LABELS[p.status] ?? p.status)}</td>
                        </tr>
                    ))}
                />
                {!allParts && result.parts.length > 50 && (
                    <button type="button" className="mt-2 text-[12.5px] underline text-om-muted" onClick={() => setAllParts(true)}>{__('Show all :n parts', { n: result.parts.length })}</button>
                )}
            </Card>
        </div>
    );
}

function Backward({ result }) {
    const unit = result.unit ?? result.part?.unit;
    return (
        <div className="space-y-4">
            <div className="bg-om-card border border-om-line rounded-om p-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    {result.part && <div className="text-[13px] text-om-muted">{__('Part')} <span className="font-mono text-om-ink">{result.part.part_no}</span> · {__(PART_STATUS_LABELS[result.part.status] ?? result.part.status)}</div>}
                    {unit && <div className="text-[15px] text-om-ink"><span className="font-mono font-semibold">{unit.code}</span>{unit.name && ` — ${unit.name}`} <span className="font-mono text-[12.5px] text-om-faint">{unit.trail}</span></div>}
                    {result.unit && <div className="text-[12.5px] text-om-muted">{__(':n parts in the unit and everything under it.', { n: result.parts_total })}</div>}
                </div>
                {result.unit && result.heats.length > 0 && (
                    <a href={`/admin/shipbuilding/hull-units/${result.unit.id}/certificates`}>
                        <Button variant="secondary" leftIcon={<Icon name="file-archive" size={14} />}>{__('Certificate package (ZIP)')}</Button>
                    </a>
                )}
            </div>
            {result.parts_untraced > 0 && (
                <InlineAlert severity={result.untraced_cut.length ? 'warning' : 'info'} title={__(':n parts are not traced to a plate yet.', { n: result.parts_untraced })}>
                    {result.untraced_cut.length > 0 && __('Already cut without a recorded plate: :parts', { parts: result.untraced_cut.join(', ') })}
                </InlineAlert>
            )}
            <Card title={__('Heats and certificates')} count={result.heats.length}>
                <Table
                    head={[__('Heat'), __('Certificate'), __('Class stamp'), __('Plates'), __('Parts'), __('Weight (t)')]}
                    empty={__('No traced steel yet.')}
                    rows={result.heats.map((h) => (
                        <tr key={h.heat_no ?? 'none'} className="align-top">
                            <td className="py-1.5 pr-4 font-mono text-om-ink">{h.heat_no ?? __('No heat number')}</td>
                            <td className="py-1.5 pr-4">{certificate(h)}</td>
                            <td className="py-1.5 pr-4">{h.class_stamp ?? '—'}</td>
                            <td className="py-1.5 pr-4">
                                {h.lots.map((l) => (
                                    <div key={l.id} className="font-mono">
                                        {l.lot_number}
                                        {l.has_certificate && <a href={`/admin/shipbuilding/steel-lots/${l.id}/certificate`} className="ml-2 font-sans underline">{__('Scan')}</a>}
                                    </div>
                                ))}
                            </td>
                            <td className="py-1.5 pr-4 tabular-nums">{h.parts}</td>
                            <td className="py-1.5 pr-4 tabular-nums">{num(h.weight_t, 3)}</td>
                        </tr>
                    ))}
                />
            </Card>
        </div>
    );
}

/** Search the steel chain by heat, plate, hull unit or part (docs/shipbuilding §4.3). */
export default function Traceability() {
    const { search, direction, result, notFound, projects = [] } = usePage().props;
    const [form, setForm] = useState({ type: search.type, q: search.q ?? '', project: search.project ?? '' });
    const needsProject = form.type === 'unit' || form.type === 'part';
    const type = TYPES.find((t) => t.value === form.type);

    const submit = (e) => {
        e.preventDefault();
        router.get('/admin/shipbuilding/traceability', { type: form.type, q: form.q, ...(needsProject ? { project: form.project } : {}) }, { preserveState: true });
    };
    const input = 'rounded-om border border-om-line bg-om-bg px-3 py-2 text-[14px]';

    return (
        <>
            <Head title={__('Steel traceability')} />
            <h1 className="text-[22px] font-semibold tracking-[-0.02em] text-om-ink mb-1">{__('Steel traceability')}</h1>
            <p className="text-[13px] text-om-muted mb-4">{__('From a heat to the blocks that contain it, or from a block to every heat and certificate in it.')}</p>

            <form onSubmit={submit} className="bg-om-card border border-om-line rounded-om p-4 mb-4">
                <div className="flex flex-wrap items-end gap-3">
                    <label className="text-[12.5px] text-om-muted">{__('Search by')}
                        <select className={`${input} block mt-1`} value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>
                            {TYPES.map((t) => <option key={t.value} value={t.value}>{__(t.label)}</option>)}
                        </select>
                    </label>
                    {needsProject && (
                        <label className="text-[12.5px] text-om-muted">{__('Project')}
                            <select className={`${input} block mt-1`} value={form.project} onChange={(e) => setForm({ ...form, project: e.target.value })} required>
                                <option value="">{__('— Choose —')}</option>
                                {projects.map((p) => <option key={p.id} value={p.id}>{p.code} — {p.name}</option>)}
                            </select>
                        </label>
                    )}
                    <label className="text-[12.5px] text-om-muted flex-1 min-w-[200px]">{__(type?.label ?? '')}
                        <input className={`${input} block mt-1 w-full font-mono`} value={form.q} onChange={(e) => setForm({ ...form, q: e.target.value })} placeholder={form.type === 'heat' ? '7A2291' : ''} />
                    </label>
                    <Button type="submit" leftIcon={<Icon name="search" size={14} />}>{__('Trace')}</Button>
                </div>
                <p className="text-[12px] text-om-faint mt-2">{__(type?.hint ?? '')}</p>
            </form>

            {notFound && <InlineAlert severity="warning" title={__('Nothing found for ":q".', { q: search.q })} />}
            {result && direction === 'forward' && <Forward result={result} />}
            {result && direction === 'backward' && <Backward result={result} />}
        </>
    );
}

Traceability.layout = (page) => <AppLayout>{page}</AppLayout>;
