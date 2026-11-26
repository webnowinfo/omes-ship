import { useEffect, useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Button, Icon, InlineAlert, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import { JOINT_STATUS_LABELS } from '../../../components/shipbuilding/welding';
import { mm } from '../../../components/shipbuilding/labels';
import { apiCall, apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

/** A big scan field: a reader types the label and Enter; a person can type it too. */
function ScanField({ label, hint, onScan, busy }) {
    const [value, setValue] = useState('');
    const ref = useRef(null);
    useEffect(() => { ref.current?.focus(); }, []);
    const submit = (e) => {
        e.preventDefault();
        if (value.trim()) onScan(value.trim());
        setValue('');
    };

    return (
        <form onSubmit={submit} className="bg-om-card border border-om-line rounded-om p-5">
            <label className="block text-[15px] font-semibold text-om-ink mb-1">{label}</label>
            <p className="text-[12.5px] text-om-muted mb-3">{hint}</p>
            <div className="flex gap-3">
                <input ref={ref} value={value} onChange={(e) => setValue(e.target.value)} autoComplete="off" disabled={busy}
                    className="flex-1 rounded-om border border-om-line bg-om-bg px-4 py-3 text-[20px] font-mono" />
                <Button type="submit" size="lg" disabled={busy || value.trim() === ''}>{__('OK')}</Button>
            </div>
        </form>
    );
}

/**
 * Recording a weld (docs/shipbuilding §5.3): scan the joint, scan the
 * welder's badge, pick one of the WPS the welder may use on it, scan the
 * consumable lot. The qualification check answers on every step; nothing is
 * saved until "Record weld".
 */
export default function WeldStation() {
    const { initialJoint, workOrderId } = usePage().props;
    const toast = useToast();
    const [joint, setJoint] = useState(initialJoint);
    const [choices, setChoices] = useState([]);
    const [worker, setWorker] = useState(null);
    const [options, setOptions] = useState(null);
    const [wps, setWps] = useState(null);
    const [lot, setLot] = useState('');
    const [preheat, setPreheat] = useState('');
    const [length, setLength] = useState('');
    const [errors, setErrors] = useState({});
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const resetWelder = () => { setWorker(null); setOptions(null); setWps(null); setLot(''); setPreheat(''); setLength(''); setErrors({}); };
    const reset = () => { setJoint(null); setChoices([]); setError(null); resetWelder(); };

    const scanJoint = async (code) => {
        setBusy(true); setError(null);
        const response = await apiGet(`/admin/shipbuilding/weld-station/joint?code=${encodeURIComponent(code)}`);
        const json = await response.json();
        setBusy(false);
        if (!response.ok) { setError(json.message); return; }
        if (json.data.length === 1) { setJoint(json.data[0]); setChoices([]); } else setChoices(json.data);
    };

    const scanBadge = async (code) => {
        setBusy(true); setError(null);
        const response = await apiGet(`/admin/shipbuilding/weld-station/worker?code=${encodeURIComponent(code)}`);
        const json = await response.json();
        if (!response.ok) { setBusy(false); setError(json.message); return; }
        setWorker(json.data);
        const opts = await apiCall(`/admin/shipbuilding/weld-station/joints/${joint.id}/options`, 'POST', { worker_id: json.data.id });
        const optsJson = await opts.json();
        setBusy(false);
        setOptions(optsJson);
        if (optsJson.data?.length === 1) setWps(optsJson.data[0]);
    };

    const record = async (e) => {
        e.preventDefault();
        setBusy(true); setErrors({});
        const response = await apiCall(`/admin/shipbuilding/weld-joints/${joint.id}/records`, 'POST', {
            worker_id: worker.id, wps_id: wps?.id, consumable_lot: lot || null, preheat_measured_c: preheat === '' ? null : Number(preheat),
            length_mm: length === '' ? null : Number(length), work_order_id: workOrderId,
        });
        const json = await response.json();
        setBusy(false);
        if (!response.ok) { setErrors(json.errors ?? { joint: [json.message] }); return; }
        toast({ severity: 'success', title: json.message });
        setJoint((j) => ({ ...j, status: json.joint_status }));
        resetWelder();
    };

    const input = 'w-full rounded-om border border-om-line bg-om-bg px-3 py-2.5 text-[17px]';
    const allErrors = Object.values(errors).flat();

    return (
        <>
            <Head title={__('Weld station')} />
            <div className="flex items-center justify-between mb-4">
                <h1 className="text-[22px] font-semibold tracking-[-0.02em] text-om-ink">{__('Weld station')}</h1>
                {joint && <Button variant="secondary" size="lg" leftIcon={<Icon name="rotate-ccw" size={16} />} onClick={reset}>{__('Next joint')}</Button>}
            </div>

            <div className="space-y-4 max-w-3xl">
                {!joint && <ScanField label={__('1. Scan the joint')} hint={__('The joint number on the weld map or the joint tag.')} onScan={scanJoint} busy={busy} />}
                {choices.length > 1 && (
                    <div className="bg-om-card border border-om-line rounded-om p-4 flex flex-wrap gap-2">
                        {choices.map((c) => <Button key={c.id} variant="secondary" size="lg" onClick={() => { setJoint(c); setChoices([]); }}>{c.project_code} · {c.joint_no}</Button>)}
                    </div>
                )}

                {joint && (
                    <div className="bg-om-card border border-om-line rounded-om p-5">
                        <div className="flex items-baseline gap-3">
                            <span className="text-[24px] font-semibold font-mono text-om-ink">{joint.joint_no}</span>
                            <span className="text-om-muted">{joint.project_code} · {joint.unit_code}</span>
                            <span className={joint.status === 'repair' ? 'text-om-blocked font-medium' : 'text-om-muted'}>
                                {__(JOINT_STATUS_LABELS[joint.status] ?? joint.status)}{joint.repair_count > 0 && ` R${joint.repair_count}`}
                            </span>
                        </div>
                        <p className="text-[18px] text-om-ink mt-1">
                            <strong>{joint.joint_type}</strong> · {__('group')} {joint.material_group ?? '—'} · {joint.thickness_mm ? `${mm(joint.thickness_mm)} mm` : '—'} · {joint.position ?? '—'}
                            {joint.length_mm && <span className="text-om-muted"> · {mm(joint.length_mm)} mm</span>}
                        </p>
                        <p className="text-[13px] text-om-muted">{joint.wps ? __('WPS :wps', { wps: joint.wps }) : __('No WPS assigned')}{joint.ndt && ` · ${joint.ndt}`}</p>
                    </div>
                )}

                {joint && !worker && <ScanField label={__('2. Scan the welder\'s badge')} hint={__('Badge number or worker code.')} onScan={scanBadge} busy={busy} />}

                {joint && worker && options && (
                    <form onSubmit={record} className="bg-om-card border border-om-line rounded-om p-5 space-y-4">
                        <div className="flex items-center justify-between">
                            <span className="text-[17px] text-om-ink">{worker.name} <span className="font-mono text-[13px] text-om-faint">{worker.code}</span></span>
                            <button type="button" className="text-[12.5px] underline text-om-muted" onClick={resetWelder}>{__('Other welder')}</button>
                        </div>
                        {options.data.length === 0 ? (
                            <InlineAlert severity="error" title={__('Do not weld: :worker may not weld this joint.', { worker: worker.name })}>
                                <ul className="list-disc pl-5">{options.problems.map((p) => <li key={p}>{p}</li>)}</ul>
                            </InlineAlert>
                        ) : (
                            <>
                                <div>
                                    <div className="text-[12.5px] text-om-muted mb-1">{__('3. WPS')}</div>
                                    <div className="flex flex-wrap gap-2">
                                        {options.data.map((o) => (
                                            <Button key={o.id} type="button" size="lg" variant={wps?.id === o.id ? 'primary' : 'secondary'} onClick={() => setWps(o)}>
                                                {o.label}{o.consumable && <span className="ml-2 text-[12px] opacity-75">{o.consumable}</span>}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                                {wps && (
                                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                        <label className="text-[12.5px] text-om-muted">{wps.needs_lot ? __('4. Consumable lot (scan)') : __('Consumable lot (optional)')}
                                            <input value={lot} onChange={(e) => setLot(e.target.value)} className={`${input} font-mono`} autoFocus />
                                        </label>
                                        <label className="text-[12.5px] text-om-muted">{wps.preheat_min_c !== null ? __('Preheat (°C, min :min)', { min: wps.preheat_min_c }) : __('Preheat (°C)')}
                                            <input type="number" value={preheat} onChange={(e) => setPreheat(e.target.value)} className={input} />
                                        </label>
                                        <label className="text-[12.5px] text-om-muted">{__('Length welded (mm, if part of the joint)')}
                                            <input type="number" min={1} value={length} onChange={(e) => setLength(e.target.value)} className={input} />
                                        </label>
                                    </div>
                                )}
                                {allErrors.length > 0 && (
                                    <InlineAlert severity="error" title={__('The weld was not recorded.')}>
                                        <ul className="list-disc pl-5">{allErrors.map((m) => <li key={m}>{m}</li>)}</ul>
                                    </InlineAlert>
                                )}
                                <Button type="submit" size="lg" leftIcon={<Icon name="flame" size={18} />} disabled={busy || !wps}>{__('Record weld')}</Button>
                            </>
                        )}
                    </form>
                )}

                {error && <InlineAlert severity="error" title={error} />}
            </div>
        </>
    );
}

WeldStation.layout = (page) => <AppLayout>{page}</AppLayout>;
