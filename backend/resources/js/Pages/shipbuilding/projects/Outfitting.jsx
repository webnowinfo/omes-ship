import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import WeeklyTonnes from '../../../components/shipbuilding/WeeklyTonnes';
import { QUANTITY_SOURCE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const SPOOLS = [{ key: 'spools', label: 'Spools installed', light: '#2a78d6', dark: '#3987e5' }];
const METRES = [{ key: 'metres', label: 'Cable metres pulled', light: '#eb6834', dark: '#d95926' }];
const num = (v) => Number(v ?? 0).toLocaleString(undefined, { maximumFractionDigits: 1 });

function Kpi({ label, value, sub, tone }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className={`text-[22px] font-semibold tabular-nums ${tone ?? 'text-om-ink'}`}>{value}</div>
            {sub && <div className="text-[12px] text-om-muted">{sub}</div>}
        </div>
    );
}

/** `done / total` with a thin bar; nothing to show when the scope is empty. */
function Fraction({ done, total, unit = '' }) {
    if (!total) return <span className="text-om-faint">—</span>;
    const pct = Math.min(100, Math.round((100 * done) / total));
    return (
        <div className="min-w-[110px]">
            <div className="tabular-nums text-om-ink">{num(done)} / {num(total)}{unit && ` ${unit}`}</div>
            <div className="h-1 bg-om-chip rounded-full mt-0.5"><div className="h-1 bg-om-ink rounded-full" style={{ width: `${pct}%` }} /></div>
        </div>
    );
}

function ScopeTable({ rows, link, empty }) {
    if (rows.length === 0) return <p className="px-4 py-3 text-[13px] text-om-faint">{empty}</p>;
    return (
        <table className="w-full text-[13px]">
            <thead className="text-om-muted text-left">
                <tr>
                    <th className="px-4 py-1.5" />
                    <th className="px-4 py-1.5">{__('Spools installed')}</th>
                    <th className="px-4 py-1.5">{__('Cable pulled')}</th>
                    <th className="px-4 py-1.5">{__('Cable ends terminated')}</th>
                    <th className="px-4 py-1.5">{__('Equipment installed')}</th>
                </tr>
            </thead>
            <tbody className="divide-y divide-om-line">
                {rows.map((r) => (
                    <tr key={r.id}>
                        <td className="px-4 py-1.5" style={{ paddingLeft: 16 + r.depth * 16 }}>
                            {link ? <Link href={link(r)} className="font-mono underline text-om-ink">{r.code}</Link> : <span className="font-mono text-om-ink">{r.code}</span>}
                            {r.name && <span className="text-om-muted"> {r.name}</span>}
                        </td>
                        <td className="px-4 py-1.5"><Fraction done={r.spools_installed} total={r.spools_total} /></td>
                        <td className="px-4 py-1.5"><Fraction done={r.cable_pulled_m} total={r.cable_design_m} unit="m" /></td>
                        <td className="px-4 py-1.5"><Fraction done={r.cable_ends} total={r.cable_ends_total} /></td>
                        <td className="px-4 py-1.5"><Fraction done={r.equipment_installed} total={r.equipment_total} /></td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/**
 * Outfitting progress (docs/shipbuilding §6.4): spools installed and cable
 * metres pulled per week, per zone and per system, the pre-outfitting ratio,
 * overdue preservation, and the work packages these records feed.
 */
export default function ProjectOutfitting() {
    const { project, kpis, weeks = [], byZone = [], bySystem = [], packages = [] } = usePage().props;
    const [by, setBy] = useState('zone');

    return (
        <>
            <Head title={`${project.code} · ${__('Outfitting')}`} />
            <ProjectHeader project={project} active="outfitting" />

            <div className="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
                <Kpi label={__('Spools installed')} value={`${kpis.spools_installed} / ${kpis.spools_total}`} />
                <Kpi label={__('Cable pulled')} value={`${num(kpis.cable_pulled_m)} m`} sub={__('of :m m designed', { m: num(kpis.cable_design_m) })} />
                <Kpi label={__('Equipment installed')} value={`${kpis.equipment_installed} / ${kpis.equipment_total}`} />
                <Kpi
                    label={__('Pre-outfitting ratio')}
                    value={kpis.pre_outfitting_pct === null ? '—' : `${num(kpis.pre_outfitting_pct)} %`}
                    sub={kpis.installed_in_units ? __(':pre of :n installed in blocks before erection', { pre: kpis.pre_outfitted, n: kpis.installed_in_units }) : __('Nothing installed in a hull unit yet')}
                />
                <Kpi label={__('Preservation overdue')} value={kpis.preservation_overdue} tone={kpis.preservation_overdue ? 'text-om-blocked' : undefined}
                    sub={<Link href={`/admin/shipbuilding/projects/${project.id}/equipment`} className="underline">{__('Equipment list')}</Link>} />
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
                <section className="bg-om-card border border-om-line rounded-om p-4">
                    <h3 className="text-[15px] font-semibold text-om-ink mb-2">{__('Spools installed per week')}</h3>
                    <WeeklyTonnes weeks={weeks} series={SPOOLS} unit={__('pcs')} emptyText="No spools installed in these weeks." ariaLabel="Spools installed per week" />
                </section>
                <section className="bg-om-card border border-om-line rounded-om p-4">
                    <h3 className="text-[15px] font-semibold text-om-ink mb-2">{__('Cable metres pulled per week')}</h3>
                    <WeeklyTonnes weeks={weeks} series={METRES} unit="m" emptyText="No cable pulled in these weeks." ariaLabel="Cable metres pulled per week" />
                </section>
            </div>

            <section className="bg-om-card border border-om-line rounded-om overflow-x-auto mb-4">
                <div className="px-4 pt-3 pb-2 flex items-center justify-between gap-3">
                    <h3 className="text-[15px] font-semibold text-om-ink">{by === 'zone' ? __('Progress per zone') : __('Progress per system')}</h3>
                    <div className="inline-flex rounded-om border border-om-line overflow-hidden text-[12.5px]">
                        {['zone', 'system'].map((k) => (
                            <button key={k} type="button" onClick={() => setBy(k)} className={`px-3 py-1 ${by === k ? 'bg-om-chip text-om-ink font-medium' : 'text-om-muted'}`}>
                                {k === 'zone' ? __('Zones') : __('Systems')}
                            </button>
                        ))}
                    </div>
                </div>
                {by === 'zone'
                    ? <ScopeTable rows={byZone} empty={__('No zones yet.')} />
                    : <ScopeTable rows={bySystem} link={(r) => `/admin/shipbuilding/systems/${r.id}`} empty={__('No systems yet.')} />}
            </section>

            <section className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                <h3 className="px-4 pt-3 text-[15px] font-semibold text-om-ink">{__('Work packages fed from these records')}</h3>
                {packages.length === 0 ? (
                    <p className="px-4 py-3 text-[13px] text-om-faint">{__('None yet. Set a work package to progress by quantity and pick what feeds it.')}</p>
                ) : (
                    <table className="w-full text-[13px] mt-2">
                        <tbody className="divide-y divide-om-line">
                            {packages.map((p) => (
                                <tr key={p.id}>
                                    <td className="px-4 py-1.5"><Link href={`/admin/shipbuilding/work-packages/${p.id}`} className="font-mono underline text-om-ink">{p.order_no}</Link> <span className="text-om-muted">{p.description}</span></td>
                                    <td className="px-4 py-1.5">{__(QUANTITY_SOURCE_LABELS[p.source] ?? p.source)}</td>
                                    <td className="px-4 py-1.5 font-mono">{[p.zone, p.system].filter(Boolean).join(' · ') || __('whole project')}</td>
                                    <td className="px-4 py-1.5"><Fraction done={p.done} total={p.planned} unit={p.unit} /></td>
                                    <td className="px-4 py-1.5 text-right tabular-nums">{num(p.progress_pct)} %</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </>
    );
}

ProjectOutfitting.layout = (page) => <AppLayout>{page}</AppLayout>;
