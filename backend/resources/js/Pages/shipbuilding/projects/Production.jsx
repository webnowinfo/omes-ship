import { Head, Link, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import WeeklyTonnes from '../../../components/shipbuilding/WeeklyTonnes';
import { STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const num = (v, digits = 1) => (v === null || v === undefined ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: digits }));
const UNIT_STATUS = { planned: 'Planned', in_fabrication: 'In fabrication', assembled: 'Assembled', outfitted: 'Outfitted', painted: 'Painted', erected: 'Erected' };

function Tile({ label, value, sub }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[24px] font-semibold text-om-ink tabular-nums leading-tight">{value}</div>
            {sub && <div className="text-[12px] text-om-muted">{sub}</div>}
        </div>
    );
}

function Section({ title, hint, children }) {
    return (
        <section className="bg-om-card border border-om-line rounded-om p-4">
            <h2 className="text-[15px] font-semibold text-om-ink">{title}</h2>
            {hint && <p className="text-[12.5px] text-om-muted mb-3">{hint}</p>}
            {children}
        </section>
    );
}

/** The project's hull production: tonnes, man-hours per tonne, nesting and units behind plan. */
export default function ProjectProduction() {
    const { project, kpis } = usePage().props;
    const { totals, weeks, by_stage: byStage, by_unit: byUnit, nesting, behind } = kpis;
    const pct = (part, whole) => (whole > 0 ? `${num((100 * part) / whole, 0)} %` : null);

    return (
        <>
            <Head title={`${project.code} · ${__('Production')}`} />
            <ProjectHeader project={project} active="production" />

            <div className="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
                <Tile label={__('Steel cut')} value={`${num(totals.cut_t)} t`} sub={__(':pct of :total t of parts', { pct: pct(totals.cut_t, totals.parts_t) ?? '—', total: num(totals.parts_t) })} />
                <Tile label={__('Steel erected')} value={`${num(totals.erected_t)} t`} sub={__(':done of :all erection units', { done: totals.erected_units, all: totals.erection_units })} />
                <Tile label={__('Nest utilisation')} value={nesting.utilisation_pct === null ? '—' : `${num(nesting.utilisation_pct)} %`} sub={__(':n cut nests', { n: nesting.cut_nests })} />
                <Tile label={__('Remnant reuse')} value={nesting.remnant_reuse_pct === null ? '—' : `${num(nesting.remnant_reuse_pct)} %`} sub={__(':used of :all remnants nested again', { used: nesting.remnants_used, all: nesting.remnants })} />
                <Tile label={__('Units behind plan')} value={behind.length} sub={behind.length ? __('Oldest :days days late', { days: behind[0].days_late }) : __('All on plan')} />
            </div>

            <div className="space-y-4">
                <Section title={__('Steel per week')} hint={__('Parts by the day they were cut (net weight × quantity); erection units by the day they were erected.')}>
                    <WeeklyTonnes weeks={weeks} />
                </Section>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <Section title={__('Man-hours per tonne by stage')} hint={__('Hours booked on the packages over the steel weight they carry. Stages without a steel weight show no ratio.')}>
                        <table className="w-full text-[13px]">
                            <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                                <tr><th className="py-1.5">{__('Stage')}</th><th className="py-1.5 text-right">{__('Hours')}</th><th className="py-1.5 text-right">{__('Steel (t)')}</th><th className="py-1.5 text-right">{__('h / t')}</th></tr>
                            </thead>
                            <tbody className="divide-y divide-om-line">
                                {byStage.map((s) => (
                                    <tr key={s.stage}>
                                        <td className="py-1.5 text-om-ink">{__(STAGE_LABELS[s.stage] ?? s.stage)}</td>
                                        <td className="py-1.5 text-right tabular-nums">{num(s.hours, 0)}</td>
                                        <td className="py-1.5 text-right tabular-nums">{num(s.tonnes)}</td>
                                        <td className="py-1.5 text-right tabular-nums font-medium text-om-ink">{num(s.hours_per_t)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {byStage.length === 0 && <p className="text-[12.5px] text-om-faint">{__('No work packages yet.')}</p>}
                    </Section>

                    <Section title={__('Man-hours per tonne by erection unit')} hint={__('Hours booked on every package of the unit and the units under it, over its net weight.')}>
                        <table className="w-full text-[13px]">
                            <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                                <tr><th className="py-1.5">{__('Unit')}</th><th className="py-1.5">{__('Status')}</th><th className="py-1.5 text-right">{__('Hours')}</th><th className="py-1.5 text-right">{__('Net (t)')}</th><th className="py-1.5 text-right">{__('h / t')}</th></tr>
                            </thead>
                            <tbody className="divide-y divide-om-line">
                                {byUnit.map((u) => (
                                    <tr key={u.id}>
                                        <td className="py-1.5 font-mono text-om-ink">{u.code}</td>
                                        <td className="py-1.5">{__(UNIT_STATUS[u.status] ?? u.status)}</td>
                                        <td className="py-1.5 text-right tabular-nums">{num(u.hours, 0)}</td>
                                        <td className="py-1.5 text-right tabular-nums">{num(u.tonnes)}</td>
                                        <td className="py-1.5 text-right tabular-nums font-medium text-om-ink">{num(u.hours_per_t)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {byUnit.length === 0 && <p className="text-[12.5px] text-om-faint">{__('No erection units in the hull breakdown yet.')}</p>}
                    </Section>
                </div>

                <Section title={__('Units behind plan')} hint={__('A unit is behind when one of its work packages has passed its planned end without being finished.')}>
                    {behind.length === 0 && <p className="text-[12.5px] text-om-faint">{__('Every unit is on plan.')}</p>}
                    <ul className="divide-y divide-om-line">
                        {behind.map((u) => (
                            <li key={u.id} className="py-2 flex flex-wrap items-baseline justify-between gap-3 text-[13px]">
                                <span>
                                    <span className="font-mono text-om-ink">{u.code}</span>
                                    {u.name && <span className="text-om-muted"> — {u.name}</span>}
                                    <span className="text-om-faint"> · {__(UNIT_STATUS[u.status] ?? u.status)}</span>
                                </span>
                                <span className="text-om-muted">
                                    {u.packages.map((p, i) => (
                                        <span key={p.id}>
                                            {i > 0 && ', '}
                                            <Link href={`/admin/shipbuilding/work-packages/${p.id}`} className="underline">{p.order_no}</Link>
                                        </span>
                                    ))}
                                    <span className="ml-2 font-medium text-om-pending">{__(':days days late', { days: u.days_late })}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </Section>
            </div>
        </>
    );
}

ProjectProduction.layout = (page) => <AppLayout>{page}</AppLayout>;
