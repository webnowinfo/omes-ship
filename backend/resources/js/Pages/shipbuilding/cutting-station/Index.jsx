import { useEffect, useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Button, Icon, InlineAlert, StatusPill, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import { NEST_STATUS_LABELS, NEST_STATUS_PILL, mm } from '../../../components/shipbuilding/labels';
import { apiCall, apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

/** A big scan field: a reader types the label and Enter; a person can type it too. */
function ScanField({ label, hint, onScan, busy, autoFocus = true }) {
    const [value, setValue] = useState('');
    const ref = useRef(null);
    useEffect(() => { if (autoFocus) ref.current?.focus(); }, [autoFocus]);

    const submit = (e) => {
        e.preventDefault();
        const code = value.trim();
        if (code) onScan(code);
        setValue('');
    };

    return (
        <form onSubmit={submit} className="bg-om-card border border-om-line rounded-om p-5">
            <label className="block text-[15px] font-semibold text-om-ink mb-1" htmlFor="scan">{label}</label>
            <p className="text-[12.5px] text-om-muted mb-3">{hint}</p>
            <div className="flex gap-3">
                <input
                    id="scan"
                    ref={ref}
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    autoComplete="off"
                    className="flex-1 rounded-om border border-om-line bg-om-bg px-4 py-3 text-[20px] font-mono"
                    disabled={busy}
                />
                <Button type="submit" size="lg" disabled={busy || value.trim() === ''}>{__('OK')}</Button>
            </div>
        </form>
    );
}

function NestCard({ nest }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om p-5">
            <div className="flex items-center gap-2 mb-1">
                <span className="text-[24px] font-semibold font-mono text-om-ink">{nest.nest_no}</span>
                <StatusPill status={NEST_STATUS_PILL[nest.status]} pulse={false} label={__(NEST_STATUS_LABELS[nest.status] ?? nest.status)} />
                <span className="text-om-muted text-[13.5px]">{nest.project_code}</span>
            </div>
            <p className="text-[18px] text-om-ink">
                {nest.grade ? <strong>{nest.grade} · {mm(nest.thickness_mm)} mm</strong> : <strong>{nest.material_code}</strong>}
                <span className="text-om-muted"> · {mm(nest.plate_length_mm)} × {mm(nest.plate_width_mm)} mm</span>
            </p>
            <p className="text-[13px] text-om-muted mt-1">
                {nest.material_code}
                {nest.workstation_code && ` · ${nest.workstation_code}`}
                {nest.program_ref && ` · ${__('Program')} ${nest.program_ref}`}
            </p>
            <ul className="mt-3 grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-1 text-[13px]">
                {nest.parts.map((p) => (
                    <li key={p.part_no} className="font-mono">
                        {p.part_no} <span className="text-om-muted">×{p.quantity}</span>
                        {p.needs_forming && <span className="text-om-pending" title={__('To be formed after cutting')}> ◠</span>}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/**
 * The cutting machine's screen (docs/shipbuilding §4.4): scan the nest, scan
 * the plate, check, cut, then register the remnants and print their labels.
 */
export default function CuttingStation() {
    const { initialNest, warehouses = [] } = usePage().props;
    const toast = useToast();
    const [nest, setNest] = useState(initialNest);
    const [choices, setChoices] = useState([]);
    const [plateCode, setPlateCode] = useState(null);
    const [check, setCheck] = useState(null);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    const [remnant, setRemnant] = useState({ length_mm: '', width_mm: '', warehouse_id: '' });
    const [remnantErrors, setRemnantErrors] = useState({});

    const reset = () => {
        setNest(null); setChoices([]); setPlateCode(null); setCheck(null); setError(null); setRemnantErrors({});
    };

    const pickNest = (n) => { setNest(n); setChoices([]); setPlateCode(null); setCheck(null); setError(null); };

    const scanNest = async (code) => {
        setBusy(true); setError(null);
        const response = await apiGet(`/admin/shipbuilding/cutting-station/lookup?code=${encodeURIComponent(code)}`);
        const json = await response.json();
        setBusy(false);
        if (!response.ok) { setError(json.message ?? __('Nest not found.')); return; }
        if (json.data.length === 1) pickNest(json.data[0]);
        else setChoices(json.data);
    };

    const scanPlate = async (code) => {
        setBusy(true); setError(null);
        const response = await apiCall(`/admin/shipbuilding/cutting-station/nests/${nest.id}/check`, 'POST', { code });
        const json = await response.json();
        setBusy(false);
        if (!response.ok) { setError(json.errors?.code?.[0] ?? json.message); return; }
        setPlateCode(code);
        setCheck(json);
    };

    const cut = async () => {
        setBusy(true); setError(null);
        const response = await apiCall(`/admin/shipbuilding/cutting-station/nests/${nest.id}/cut`, 'POST', { code: plateCode });
        const json = await response.json();
        setBusy(false);
        if (!response.ok) { setError((json.errors?.code ?? [json.message]).join(' ')); return; }
        toast({ severity: 'success', title: json.message });
        setNest(json.nest); setCheck(null);
    };

    const registerRemnant = async (e) => {
        e.preventDefault();
        setBusy(true); setRemnantErrors({});
        const response = await apiCall(`/admin/shipbuilding/nests/${nest.id}/remnants`, 'POST', {
            length_mm: remnant.length_mm, width_mm: remnant.width_mm, warehouse_id: remnant.warehouse_id || null,
        });
        const json = await response.json();
        setBusy(false);
        if (!response.ok) { setRemnantErrors(json.errors ?? { length_mm: [json.message] }); return; }
        toast({ severity: 'success', title: json.message });
        setNest((n) => ({ ...n, remnants: [...n.remnants, json.remnant] }));
        setRemnant((r) => ({ ...r, length_mm: '', width_mm: '' }));
    };

    const input = 'w-full rounded-om border border-om-line bg-om-bg px-3 py-2.5 text-[17px]';

    return (
        <>
            <Head title={__('Cutting station')} />
            <div className="flex items-center justify-between mb-4">
                <h1 className="text-[22px] font-semibold tracking-[-0.02em] text-om-ink">{__('Cutting station')}</h1>
                {nest && <Button variant="secondary" size="lg" leftIcon={<Icon name="rotate-ccw" size={16} />} onClick={reset}>{__('Next nest')}</Button>}
            </div>

            <div className="space-y-4 max-w-4xl">
                {!nest && (
                    <ScanField label={__('1. Scan the nest')} hint={__('The nest number on the cutting sheet.')} onScan={scanNest} busy={busy} />
                )}
                {choices.length > 1 && (
                    <div className="bg-om-card border border-om-line rounded-om p-4">
                        <p className="text-[13px] text-om-muted mb-2">{__('More than one project has this nest number. Pick one:')}</p>
                        <div className="flex flex-wrap gap-2">
                            {choices.map((c) => (
                                <Button key={c.id} variant="secondary" size="lg" onClick={() => pickNest(c)}>
                                    {c.project_code} · {c.nest_no} · {__(NEST_STATUS_LABELS[c.status] ?? c.status)}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}

                {nest && <NestCard nest={nest} />}

                {nest && nest.status === 'released' && (
                    <ScanField
                        key={`plate-${nest.id}`}
                        label={__('2. Scan the plate')}
                        hint={__('The lot label of a full plate, or the label of a remnant.')}
                        onScan={scanPlate}
                        busy={busy}
                    />
                )}
                {nest && nest.status === 'planned' && (
                    <InlineAlert severity="warning" title={__('Nest :nest is not released to the shop floor yet.', { nest: nest.nest_no })} />
                )}
                {nest && nest.status === 'cancelled' && (
                    <InlineAlert severity="error" title={__('Nest :nest is cancelled.', { nest: nest.nest_no })} />
                )}

                {error && <InlineAlert severity="error" title={error} />}

                {check && (
                    <div className="bg-om-card border border-om-line rounded-om p-5">
                        {check.plate && (
                            <p className="text-[16px] text-om-ink mb-3">
                                <span className="font-mono font-semibold">{check.plate.remnant_no ?? check.plate.lot_number}</span>
                                {check.plate.remnant_no && <span className="text-om-muted"> ({__('remnant of :lot', { lot: check.plate.lot_number })}, {mm(check.plate.remnant_size?.[0])} × {mm(check.plate.remnant_size?.[1])} mm)</span>}
                                {' · '}{check.plate.grade ?? check.plate.material_code}{check.plate.thickness_mm && ` · ${mm(check.plate.thickness_mm)} mm`}
                                {check.plate.heat_no && <> · {__('Heat')} <span className="font-mono">{check.plate.heat_no}</span></>}
                                {check.plate.certificate_type && ` · ${__('EN 10204 :cert', { cert: check.plate.certificate_type })}`}
                            </p>
                        )}
                        {check.ok ? (
                            <div className="flex flex-wrap items-center gap-4">
                                <InlineAlert severity="success" title={__('The plate matches the nest.')} className="flex-1">
                                    {check.plate?.consume ? __(':qty :unit is booked off the lot.', { qty: Number(check.plate.consume).toLocaleString(), unit: check.plate.unit ?? '' }) : null}
                                </InlineAlert>
                                <Button size="lg" leftIcon={<Icon name="scissors" size={18} />} onClick={cut} disabled={busy}>{__('Mark cut')}</Button>
                            </div>
                        ) : (
                            <InlineAlert severity="error" title={__('Do not cut: the plate does not match the nest.')}>
                                <ul className="list-disc pl-5">{check.problems.map((p) => <li key={p}>{p}</li>)}</ul>
                            </InlineAlert>
                        )}
                    </div>
                )}

                {nest && nest.status === 'cut' && (
                    <div className="bg-om-card border border-om-line rounded-om p-5">
                        <InlineAlert severity="success" title={__('Cut from :lot, heat :heat.', { lot: nest.lot_number ?? '—', heat: nest.heat_no ?? '—' })} />
                        <h2 className="text-[15px] font-semibold text-om-ink mt-4 mb-2">{__('3. Register the remnants')}</h2>
                        <form onSubmit={registerRemnant} className="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                            <label className="text-[12.5px] text-om-muted">{__('Length (mm)')}
                                <input type="number" min={1} className={input} value={remnant.length_mm} onChange={(e) => setRemnant({ ...remnant, length_mm: e.target.value })} />
                            </label>
                            <label className="text-[12.5px] text-om-muted">{__('Width (mm)')}
                                <input type="number" min={1} className={input} value={remnant.width_mm} onChange={(e) => setRemnant({ ...remnant, width_mm: e.target.value })} />
                            </label>
                            <label className="text-[12.5px] text-om-muted">{__('Storage location')}
                                <select className={input} value={remnant.warehouse_id} onChange={(e) => setRemnant({ ...remnant, warehouse_id: e.target.value })}>
                                    <option value="">{__('— None —')}</option>
                                    {warehouses.map((w) => <option key={w.id} value={w.id}>{w.code} — {w.name}</option>)}
                                </select>
                            </label>
                            <Button type="submit" size="lg" leftIcon={<Icon name="plus" size={16} />} disabled={busy}>{__('Register remnant')}</Button>
                        </form>
                        {Object.values(remnantErrors).flat().map((m) => <p key={m} className="text-[12.5px] text-om-blocked mt-2">{m}</p>)}

                        {nest.remnants.length > 0 && (
                            <div className="mt-4">
                                <ul className="divide-y divide-om-line text-[14px]">
                                    {nest.remnants.map((r) => (
                                        <li key={r.id} className="py-1.5 flex justify-between">
                                            <span className="font-mono text-om-ink">{r.remnant_no}</span>
                                            <span className="text-om-muted">{mm(r.length_mm)} × {mm(r.width_mm)} mm · {Number(r.area_m2).toLocaleString()} m²</span>
                                        </li>
                                    ))}
                                </ul>
                                <a href={`/admin/shipbuilding/remnants/labels?ids=${nest.remnants.map((r) => r.id).join(',')}`} target="_blank" rel="noreferrer" className="inline-block mt-3">
                                    <Button variant="secondary" size="lg" leftIcon={<Icon name="printer" size={16} />}>{__('Print remnant labels')}</Button>
                                </a>
                            </div>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

CuttingStation.layout = (page) => <AppLayout>{page}</AppLayout>;
