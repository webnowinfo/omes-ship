import { Head, Link, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { CABLE_STATUS_LABELS, DISCIPLINE_LABELS, SPOOL_STATUS_LABELS } from '../../../components/shipbuilding/labels';
import { EQUIPMENT_STATUS_LABELS } from '../projects/Equipment';
import { __ } from '../../../lib/i18n';

/** Progress of a list against an ordered status scale: how many are at or beyond `from`. */
function Progress({ label, items, statuses, from }) {
    const at = statuses.indexOf(from);
    const done = items.filter((i) => statuses.indexOf(i.status) >= at).length;
    const pct = items.length ? Math.round((100 * done) / items.length) : 0;

    return (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[22px] font-semibold tabular-nums text-om-ink">{items.length ? `${done} / ${items.length}` : '—'}</div>
            <div className="h-1.5 bg-om-chip rounded-full mt-1"><div className="h-1.5 bg-om-ink rounded-full" style={{ width: `${pct}%` }} /></div>
        </div>
    );
}

/** One system: its subsystems and the state of everything that belongs to it (§6.3 system completion overview). */
export default function SystemShow() {
    const props = usePage().props;
    const { project, system, subsystems = [], equipment = [], statuses = [], spools = null, cables = null, spoolStatuses = [], cableStatuses = [] } = props;

    return (
        <>
            <Head title={`${system.code} · ${project.code}`} />
            <ProjectHeader project={project} active="systems" />
            <div className="mb-4">
                <p className="text-[12.5px] text-om-faint">
                    <Link href={`/admin/shipbuilding/projects/${project.id}/systems`} className="underline">{__('Systems')}</Link>
                    {system.parent && <> › <Link href={`/admin/shipbuilding/systems/${system.parent.id}`} className="underline">{system.parent.code}</Link></>}
                </p>
                <h2 className="text-[19px] font-semibold text-om-ink"><span className="font-mono">{system.code}</span> · {system.name}</h2>
                <p className="text-[13px] text-om-muted">{__(DISCIPLINE_LABELS[system.discipline] ?? system.discipline)}{system.commissioning_order && ` · ${__('commissioning order :n', { n: system.commissioning_order })}`}</p>
                {subsystems.length > 0 && <p className="text-[13px] mt-1">{subsystems.map((s) => <Link key={s.id} href={`/admin/shipbuilding/systems/${s.id}`} className="mr-3 underline">{s.code} {s.name}</Link>)}</p>}
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
                <Progress label={__('Equipment installed')} items={equipment} statuses={statuses} from="installed" />
                {spools && <Progress label={__('Spools installed')} items={spools} statuses={spoolStatuses} from="installed" />}
                {cables && <Progress label={__('Cables connected')} items={cables} statuses={cableStatuses} from="connected" />}
            </div>

            <section className="bg-om-card border border-om-line rounded-om overflow-x-auto mb-4">
                <h3 className="px-4 pt-3 text-[15px] font-semibold text-om-ink">{__('Equipment')}</h3>
                {equipment.length === 0 && <p className="px-4 py-3 text-[13px] text-om-faint">{__('No equipment in this system.')}</p>}
                {equipment.length > 0 && (
                    <table className="w-full text-[13px] mt-2">
                        <tbody className="divide-y divide-om-line">
                            {equipment.map((e) => (
                                <tr key={e.id}>
                                    <td className="px-4 py-1.5 font-mono text-om-ink">{e.tag_no}</td>
                                    <td className="px-4 py-1.5">{e.name}</td>
                                    <td className="px-4 py-1.5 font-mono">{e.zone ?? '—'}</td>
                                    <td className="px-4 py-1.5">{__(EQUIPMENT_STATUS_LABELS[e.status] ?? e.status)}{e.preservation_overdue && <span className="ml-2 text-om-blocked">{__('preservation overdue')}</span>}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
            {spools && (
                <section className="bg-om-card border border-om-line rounded-om overflow-x-auto mb-4">
                    <div className="px-4 pt-3 flex items-center justify-between">
                        <h3 className="text-[15px] font-semibold text-om-ink">{__('Pipe spools')}</h3>
                        <Link href={`/admin/shipbuilding/projects/${project.id}/spools?system=${system.id}`} className="text-[12.5px] underline text-om-muted">{__('Open in the spool list')}</Link>
                    </div>
                    {spools.length === 0 && <p className="px-4 py-3 text-[13px] text-om-faint">{__('No spools in this system.')}</p>}
                    {spools.length > 0 && (
                        <table className="w-full text-[13px] mt-2">
                            <tbody className="divide-y divide-om-line">
                                {spools.map((s) => (
                                    <tr key={s.id}>
                                        <td className="px-4 py-1.5 font-mono text-om-ink">{s.spool_no}</td>
                                        <td className="px-4 py-1.5">{[s.nominal_diameter, s.line_class].filter(Boolean).join(' · ')}</td>
                                        <td className="px-4 py-1.5 font-mono">{s.zone ?? '—'}</td>
                                        <td className="px-4 py-1.5">{__(SPOOL_STATUS_LABELS[s.status] ?? s.status)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            )}
            {cables && (
                <section className="bg-om-card border border-om-line rounded-om overflow-x-auto mb-4">
                    <h3 className="px-4 pt-3 text-[15px] font-semibold text-om-ink">{__('Cables')}</h3>
                    {cables.length === 0 && <p className="px-4 py-3 text-[13px] text-om-faint">{__('No cables in this system.')}</p>}
                    {cables.length > 0 && (
                        <table className="w-full text-[13px] mt-2">
                            <tbody className="divide-y divide-om-line">
                                {cables.map((c) => (
                                    <tr key={c.id}>
                                        <td className="px-4 py-1.5 font-mono text-om-ink">{c.cable_no}</td>
                                        <td className="px-4 py-1.5">{c.cable_type}</td>
                                        <td className="px-4 py-1.5 font-mono">{c.from ?? '—'} → {c.to ?? '—'}</td>
                                        <td className="px-4 py-1.5 tabular-nums">{c.pulled_length_m ?? '—'} / {c.design_length_m} m</td>
                                        <td className="px-4 py-1.5">{__(CABLE_STATUS_LABELS[c.status] ?? c.status)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            )}
            {props.extraSections ?? null}
        </>
    );
}

SystemShow.layout = (page) => <AppLayout>{page}</AppLayout>;
