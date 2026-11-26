import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon, StatusPill } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import useConfirm from '../../../components/useConfirm';
import { NEST_STATUS_LABELS, NEST_STATUS_PILL, PART_STATUS_LABELS, REMNANT_STATUS_LABELS, mm } from '../../../components/shipbuilding/labels';
import { nestFields, nestInitial } from './fields';
import { apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

function Fact({ label, children }) {
    return (
        <div>
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[13.5px] text-om-ink">{children ?? '—'}</div>
        </div>
    );
}

const day = (iso) => (iso ? iso.slice(0, 16).replace('T', ' ') : null);

/** Search the project's parts of this plate material that still have pieces to nest, and place one. */
function PartPicker({ nest, parts }) {
    const [search, setSearch] = useState('');
    const [results, setResults] = useState([]);
    const [quantities, setQuantities] = useState({});

    useEffect(() => {
        let cancelled = false;
        const timer = setTimeout(async () => {
            const response = await apiGet(`/admin/shipbuilding/nests/${nest.id}/candidates?search=${encodeURIComponent(search)}`);
            if (!cancelled && response.ok) setResults((await response.json()).data);
        }, 250);

        return () => { cancelled = true; clearTimeout(timer); };
    }, [search, nest.id, parts]);

    const add = (p) => router.post(`/admin/shipbuilding/nests/${nest.id}/parts`, { part_id: p.id, quantity: quantities[p.id] ?? p.remaining }, {
        preserveScroll: true,
    });

    return (
        <div className="bg-om-card border border-om-line rounded-om p-4 mt-4">
            <h3 className="text-[14px] font-semibold text-om-ink">{__('Add parts')}</h3>
            <p className="text-[12.5px] text-om-muted mb-2">{__('Parts of this project cut from :material that still have pieces to nest.', { material: nest.material_code })}</p>
            <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder={__('Part no.')}
                className="w-full max-w-sm rounded-om border border-om-line bg-om-bg px-3 py-1.5 text-[13px]"
            />
            {results.length === 0 && <p className="text-[12.5px] text-om-faint mt-2">{__('No parts left to nest for this plate.')}</p>}
            <ul className="divide-y divide-om-line mt-2">
                {results.map((p) => (
                    <li key={p.id} className="flex items-center justify-between gap-3 py-1.5 text-[13px]">
                        <span>
                            <span className="font-mono text-om-ink">{p.part_no}</span>
                            <span className="text-om-muted"> · {p.unit_code} · {mm(p.length_mm)} × {mm(p.width_mm)} mm · {__(':n left', { n: p.remaining })}</span>
                        </span>
                        <span className="flex items-center gap-2">
                            <input
                                type="number"
                                min={1}
                                max={p.remaining}
                                value={quantities[p.id] ?? p.remaining}
                                onChange={(e) => setQuantities((q) => ({ ...q, [p.id]: e.target.value }))}
                                className="w-16 rounded-om border border-om-line bg-om-bg px-2 py-1 text-[13px]"
                                aria-label={__('Quantity')}
                            />
                            <Button variant="secondary" size="sm" leftIcon={<Icon name="plus" size={14} />} onClick={() => add(p)}>{__('Add')}</Button>
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** One nest: its plate, its parts, its way to the machine and the remnants it left. */
export default function NestShow() {
    const props = usePage().props;
    const { project, nest, parts = [], remnants = [], warehouses = [] } = props;
    const editDrawer = useResourceDrawer();
    const remnantDrawer = useResourceDrawer();
    const { confirm, dialog } = useConfirm();
    const planned = nest.status === 'planned';
    const pieces = parts.reduce((sum, p) => sum + Number(p.quantity), 0);
    const post = (action) => router.post(`/admin/shipbuilding/nests/${nest.id}/${action}`, {}, { preserveScroll: true });

    const cancel = () => confirm(
        { title: __('Cancel nest :nest?', { nest: nest.nest_no }), body: __('Its parts become free to be nested again.'), confirmLabel: __('Cancel nest') },
        () => post('cancel'),
    );
    const destroy = () => confirm(
        { title: __('Delete nest :nest?', { nest: nest.nest_no }), confirmLabel: __('Delete') },
        () => router.delete(`/admin/shipbuilding/nests/${nest.id}`),
    );
    const removePart = (p) => router.delete(`/admin/shipbuilding/nests/${nest.id}/parts/${p.id}`, { preserveScroll: true });

    return (
        <>
            <Head title={`${nest.nest_no} · ${project.code}`} />
            <ProjectHeader project={project} active="nests" />

            <div className="bg-om-card border border-om-line rounded-om p-5 mb-4">
                <div className="flex flex-wrap items-start justify-between gap-4 mb-4">
                    <div>
                        <div className="flex items-center gap-2">
                            <h2 className="text-[19px] font-semibold text-om-ink font-mono">{nest.nest_no}</h2>
                            <StatusPill status={NEST_STATUS_PILL[nest.status]} pulse={false} label={__(NEST_STATUS_LABELS[nest.status] ?? nest.status)} />
                        </div>
                        <p className="text-om-muted text-[13.5px]">{nest.material_code} — {nest.material_name}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {planned && <Button variant="secondary" leftIcon={<Icon name="square-pen" size={14} />} onClick={() => editDrawer.edit(nest)}>{__('Edit')}</Button>}
                        {planned && <Button leftIcon={<Icon name="send" size={14} />} onClick={() => post('release')} disabled={parts.length === 0}>{__('Release to shop floor')}</Button>}
                        {nest.status === 'released' && (
                            <>
                                <Link href={`/admin/shipbuilding/cutting-station?nest=${nest.id}`}>
                                    <Button leftIcon={<Icon name="scissors" size={14} />}>{__('Cut at the station')}</Button>
                                </Link>
                                <Button variant="secondary" leftIcon={<Icon name="undo-2" size={14} />} onClick={() => post('reopen')}>{__('Back to planning')}</Button>
                            </>
                        )}
                        {(planned || nest.status === 'released') && <Button variant="secondary" leftIcon={<Icon name="ban" size={14} />} onClick={cancel}>{__('Cancel nest')}</Button>}
                        {nest.status !== 'cut' && <Button variant="danger" leftIcon={<Icon name="trash-2" size={14} />} onClick={destroy}>{__('Delete')}</Button>}
                    </div>
                </div>
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <Fact label={__('Grade')}>{nest.grade ? `${nest.grade}${nest.thickness_mm ? ` · ${mm(nest.thickness_mm)} mm` : ''}` : null}</Fact>
                    <Fact label={__('Plate (mm)')}>{`${mm(nest.plate_length_mm)} × ${mm(nest.plate_width_mm)} · ${Number(nest.plate_area_m2).toLocaleString()} m²`}</Fact>
                    <Fact label={__('Utilisation')}>{nest.utilisation_pct === null ? null : `${Number(nest.utilisation_pct).toLocaleString()} %`}</Fact>
                    <Fact label={__('Pieces')}>{pieces}</Fact>
                    <Fact label={__('Cutting machine')}>{nest.workstation}</Fact>
                    <Fact label={__('CNC program')}>{nest.program_ref}</Fact>
                    <Fact label={__('Released')}>{day(nest.released_at)}</Fact>
                    <Fact label={__('Cut')}>{nest.cut_at ? `${day(nest.cut_at)}${nest.cut_by ? ` · ${nest.cut_by}` : ''}` : null}</Fact>
                    {nest.status === 'cut' && (
                        <>
                            <Fact label={__('Plate lot')}><span className="font-mono">{nest.lot_number}</span></Fact>
                            <Fact label={__('Heat')}><span className="font-mono">{nest.heat_no}</span>{nest.certificate_type && <span className="text-om-muted"> · {__('EN 10204 :cert', { cert: nest.certificate_type })}</span>}</Fact>
                            <Fact label={__('Cut from remnant')}>{nest.source_remnant_no}</Fact>
                        </>
                    )}
                </div>
            </div>

            <h2 className="text-[15px] font-semibold text-om-ink mb-2">{__('Parts on this nest')}</h2>
            <div className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                {parts.length === 0 && <p className="px-4 py-3 text-[12.5px] text-om-faint">{__('No parts yet.')}</p>}
                {parts.length > 0 && (
                    <table className="w-full text-[13px]">
                        <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                            <tr>
                                <th className="px-4 py-2">{__('Part no.')}</th>
                                <th className="px-4 py-2">{__('Unit')}</th>
                                <th className="px-4 py-2">{__('Size (mm)')}</th>
                                <th className="px-4 py-2 text-right">{__('On this nest')}</th>
                                <th className="px-4 py-2">{__('Status')}</th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-om-line">
                            {parts.map((p) => (
                                <tr key={p.id}>
                                    <td className="px-4 py-2 font-mono text-om-ink">{p.part_no}</td>
                                    <td className="px-4 py-2 font-mono">{p.unit_code}</td>
                                    <td className="px-4 py-2">{mm(p.length_mm)} × {mm(p.width_mm)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{p.quantity} / {p.part_quantity}</td>
                                    <td className="px-4 py-2">
                                        {__(PART_STATUS_LABELS[p.status] ?? p.status)}
                                        {p.needs_forming && <span className="text-om-muted"> · {__('to be formed')}</span>}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        {planned && (
                                            <button type="button" className="text-om-faint hover:text-om-blocked" onClick={() => removePart(p)} title={__('Take off the nest')}>
                                                <Icon name="x" size={16} />
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
            {planned && <PartPicker nest={nest} parts={parts} />}

            {nest.status === 'cut' && (
                <>
                    <div className="flex items-center justify-between mt-6 mb-2">
                        <div>
                            <h2 className="text-[15px] font-semibold text-om-ink">{__('Remnants')}</h2>
                            <p className="text-[12.5px] text-om-muted">{__('Usable offcuts keep heat :heat and can be nested again.', { heat: nest.heat_no ?? '—' })}</p>
                        </div>
                        <div className="flex gap-2">
                            {remnants.length > 0 && (
                                <a href={`/admin/shipbuilding/remnants/labels?ids=${remnants.map((r) => r.id).join(',')}`} target="_blank" rel="noreferrer">
                                    <Button variant="secondary" leftIcon={<Icon name="printer" size={14} />}>{__('Print labels')}</Button>
                                </a>
                            )}
                            <Button variant="secondary" leftIcon={<Icon name="plus" size={14} />} onClick={remnantDrawer.create}>{__('Register remnant')}</Button>
                        </div>
                    </div>
                    <div className="bg-om-card border border-om-line rounded-om">
                        {remnants.length === 0 && <p className="px-4 py-3 text-[12.5px] text-om-faint">{__('No remnants registered.')}</p>}
                        <ul className="divide-y divide-om-line">
                            {remnants.map((r) => (
                                <li key={r.id} className="flex items-center justify-between px-4 py-2 text-[13px]">
                                    <span className="font-mono text-om-ink">{r.remnant_no}</span>
                                    <span className="text-om-muted">
                                        {mm(r.length_mm)} × {mm(r.width_mm)} mm · {Number(r.area_m2).toLocaleString()} m²
                                        {r.warehouse_code && ` · ${r.warehouse_code}`} · {__(REMNANT_STATUS_LABELS[r.status] ?? r.status)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                </>
            )}

            <ResourceFormDrawer
                {...editDrawer.props}
                action="/admin/shipbuilding/nests"
                fields={nestFields(props)}
                initial={nestInitial}
                title={{ create: __('Edit nest'), edit: __('Edit nest') }}
            />
            <ResourceFormDrawer
                {...remnantDrawer.props}
                action={`/admin/shipbuilding/nests/${nest.id}/remnants`}
                fields={[
                    { name: 'length_mm', label: 'Length (mm)', type: 'number', required: true, min: 1, step: 1 },
                    { name: 'width_mm', label: 'Width (mm)', type: 'number', required: true, min: 1, step: 1 },
                    { name: 'warehouse_id', label: 'Storage location', type: 'select', options: [{ value: '', label: '— None —' }, ...warehouses.map((w) => ({ value: w.id, label: `${w.code} — ${w.name}` }))] },
                ]}
                initial={() => ({ length_mm: '', width_mm: '', warehouse_id: '' })}
                title={{ create: __('Register remnant'), edit: __('Register remnant') }}
            />
            {dialog}
        </>
    );
}

NestShow.layout = (page) => <AppLayout>{page}</AppLayout>;
