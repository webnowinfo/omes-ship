import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { CABLE_STATUS_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

/** One line of the pulling list: enter the metres, record the pull. */
function PullRow({ cable }) {
    const [metres, setMetres] = useState(cable.pulled_length_m ?? '');
    const [busy, setBusy] = useState(false);
    const locked = cable.from_terminated || cable.to_terminated;
    const record = () => {
        setBusy(true);
        router.post(`/admin/shipbuilding/cables/${cable.id}/step`, { step: 'pull', pulled_length_m: metres }, { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <tr className={cable.status === 'planned' ? '' : 'text-om-muted'}>
            <td className="px-3 py-2 font-mono text-om-ink">{cable.cable_no}</td>
            <td className="px-3 py-2">{cable.cable_type}</td>
            <td className="px-3 py-2 font-mono">{cable.from ?? '—'} → {cable.to ?? '—'}</td>
            <td className="px-3 py-2 font-mono text-[12px]">{cable.route.join(' › ')}</td>
            <td className="px-3 py-2 text-right tabular-nums">{cable.design_length_m}</td>
            <td className="px-3 py-2">
                {locked ? <span className="tabular-nums">{cable.pulled_length_m}</span> : (
                    <input type="number" min="0" step="0.1" value={metres} onChange={(e) => setMetres(e.target.value)} placeholder={String(cable.design_length_m)}
                        className="w-24 rounded-om border border-om-line bg-om-bg px-2 py-1 text-right tabular-nums" aria-label={__('Pulled length (m)')} />
                )}
            </td>
            <td className="px-3 py-2">{__(CABLE_STATUS_LABELS[cable.status] ?? cable.status)}</td>
            <td className="px-3 py-2 text-right">
                {!locked && <Button size="sm" variant={cable.status === 'planned' ? 'primary' : 'secondary'} disabled={busy || metres === ''} onClick={record}>{cable.status === 'planned' ? __('Record pull') : __('Correct')}</Button>}
            </td>
        </tr>
    );
}

/**
 * The cable pulling list of a zone (and the compartments below it): the
 * cables still to pull first, then those pulled. Metres are entered when the
 * pull is done; they feed the zone's cable-pulling work package.
 */
export default function CablePulling() {
    const { project, zones = [], zone, rows = [] } = usePage().props;
    const open = rows.filter((r) => r.status === 'planned');
    const pickZone = (id) => router.get(`/admin/shipbuilding/projects/${project.id}/cables/pulling`, id ? { zone: id } : {}, { preserveState: false });

    return (
        <>
            <Head title={`${project.code} · ${__('Cable pulling list')}`} />
            <ProjectHeader project={project} active="cables" />
            <div className="flex flex-wrap items-end justify-between gap-3 mb-3">
                <div>
                    <p className="text-[12.5px] text-om-faint"><Link href={`/admin/shipbuilding/projects/${project.id}/cables`} className="underline">{__('Cable schedule')}</Link></p>
                    <h2 className="text-[19px] font-semibold text-om-ink">{__('Cable pulling list')}</h2>
                </div>
                <label className="text-[13px]">
                    <span className="text-om-muted mr-2">{__('Zone')}</span>
                    <select value={zone?.id ?? ''} onChange={(e) => pickZone(e.target.value)} className="rounded-om border border-om-line bg-om-bg px-2 py-1.5">
                        <option value="">{__('— Choose a zone —')}</option>
                        {zones.map((z) => <option key={z.id} value={z.id}>{z.code}{z.name ? ` — ${z.name}` : ''}</option>)}
                    </select>
                </label>
            </div>

            {!zone && <p className="text-[13px] text-om-faint">{__('Choose the zone you are pulling in.')}</p>}
            {zone && (
                <section className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                    <p className="px-3 pt-3 text-[13px] text-om-muted">
                        {__(':open to pull, :done pulled — cables routed through :zone.', { open: open.length, done: rows.length - open.length, zone: zone.code })}
                    </p>
                    {rows.length === 0 ? <p className="px-3 py-3 text-[13px] text-om-faint">{__('No cables are routed through this zone.')}</p> : (
                        <table className="w-full text-[13px] mt-2">
                            <thead className="text-om-muted text-left">
                                <tr>
                                    <th className="px-3 py-1.5">{__('Cable')}</th><th className="px-3 py-1.5">{__('Type')}</th><th className="px-3 py-1.5">{__('From → to')}</th>
                                    <th className="px-3 py-1.5">{__('Route')}</th><th className="px-3 py-1.5 text-right">{__('Design (m)')}</th><th className="px-3 py-1.5">{__('Pulled (m)')}</th>
                                    <th className="px-3 py-1.5">{__('Status')}</th><th />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-om-line">{rows.map((c) => <PullRow key={`${c.id}-${c.status}-${c.pulled_length_m}`} cable={c} />)}</tbody>
                        </table>
                    )}
                </section>
            )}
        </>
    );
}

CablePulling.layout = (page) => <AppLayout>{page}</AppLayout>;
