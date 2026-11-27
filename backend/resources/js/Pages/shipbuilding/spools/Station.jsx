import { useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import { Button, InlineAlert, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import { SPOOL_STATUS_LABELS } from '../../../components/shipbuilding/labels';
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
                    className="flex-1 min-w-0 rounded-om border border-om-line bg-om-bg px-4 py-3 text-[20px] font-mono" />
                <Button type="submit" size="lg" disabled={busy || value.trim() === ''}>{__('OK')}</Button>
            </div>
        </form>
    );
}

function SpoolCard({ spool }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om p-5 text-[14px]">
            <div className="text-[22px] font-semibold font-mono text-om-ink">{spool.spool_no}</div>
            <div className="text-om-muted">{[spool.project_code, spool.system, spool.nominal_diameter, spool.line_class].filter(Boolean).join(' · ')}</div>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-1 mt-3">
                <dt className="text-om-faint">{__('Planned zone')}</dt><dd className="font-mono text-om-ink">{spool.zone ? `${spool.zone.code}${spool.zone.name ? ` — ${spool.zone.name}` : ''}` : '—'}</dd>
                <dt className="text-om-faint">{__('Status')}</dt><dd className="text-om-ink">{__(SPOOL_STATUS_LABELS[spool.status] ?? spool.status)}</dd>
                {spool.iso && <><dt className="text-om-faint">{__('Isometric')}</dt><dd>{spool.iso}</dd></>}
                {spool.unit_code && <><dt className="text-om-faint">{__('Hull unit')}</dt><dd className="font-mono">{spool.unit_code}</dd></>}
                {spool.location && <><dt className="text-om-faint">{__('Location')}</dt><dd>{spool.location}</dd></>}
            </dl>
        </div>
    );
}

/**
 * Installing a pipe spool on board (docs/shipbuilding §6.3): scan the spool
 * tag, scan the zone label. A spool that is not delivered, or a zone other
 * than the planned one (or a compartment below it), is refused.
 */
export default function SpoolStation() {
    const toast = useToast();
    const [choices, setChoices] = useState([]);
    const [spool, setSpool] = useState(null);
    const [problem, setProblem] = useState(null);
    const [busy, setBusy] = useState(false);

    const scanSpool = async (code) => {
        setBusy(true);
        setProblem(null);
        const res = await apiGet(`/admin/shipbuilding/spool-station/spool?code=${encodeURIComponent(code)}`);
        const json = await res.json().catch(() => ({}));
        setBusy(false);
        if (!res.ok) {
            setSpool(null);
            setChoices([]);
            setProblem(json.message ?? __('Spool not found.'));
            return;
        }
        if (json.data.length === 1) {
            setSpool(json.data[0]);
            setChoices([]);
        } else {
            setSpool(null);
            setChoices(json.data);
        }
    };

    const scanZone = async (zone) => {
        setBusy(true);
        setProblem(null);
        const res = await apiCall(`/admin/shipbuilding/spool-station/${spool.id}/install`, 'POST', { zone });
        const json = await res.json().catch(() => ({}));
        setBusy(false);
        if (!res.ok) {
            setProblem(json.message ?? __('Could not install the spool.'));
            return;
        }
        toast({ severity: 'success', title: json.message });
        setSpool(null);
    };

    const installable = spool && spool.status === 'delivered';

    return (
        <>
            <Head title={__('Spool station')} />
            <div className="max-w-2xl mx-auto space-y-4">
                <div>
                    <h1 className="text-[22px] font-semibold text-om-ink">{__('Spool station')}</h1>
                    <p className="text-[13px] text-om-muted">{__('Scan the spool tag, then the label of the zone it is installed in.')}</p>
                </div>

                {problem && <InlineAlert severity="error" title={problem} />}

                {!spool && (
                    <ScanField key="spool" label={__('1 · Spool')} hint={__('Scan or type the spool number on its tag.')} onScan={scanSpool} busy={busy} />
                )}
                {choices.length > 1 && (
                    <div className="bg-om-card border border-om-line rounded-om p-4">
                        <p className="text-[13px] text-om-muted mb-2">{__('This number is used in more than one project — pick the spool:')}</p>
                        <div className="flex flex-wrap gap-2">{choices.map((c) => <Button key={c.id} variant="secondary" onClick={() => { setSpool(c); setChoices([]); }}>{c.project_code} · {c.spool_no}</Button>)}</div>
                    </div>
                )}

                {spool && (
                    <>
                        <SpoolCard spool={spool} />
                        {installable ? (
                            <ScanField key="zone" label={__('2 · Zone')} hint={spool.zone ? __('Scan the zone label. Planned: :zone.', { zone: spool.zone.code }) : __('Scan the zone label; the spool has no planned zone.')} onScan={scanZone} busy={busy} />
                        ) : (
                            <InlineAlert severity="warning" title={['installed', 'system_tested'].includes(spool.status) ? __('This spool is already installed.') : __('This spool is not delivered yet — only delivered spools are installed.')} />
                        )}
                        <div className="text-right"><Button variant="secondary" onClick={() => { setSpool(null); setProblem(null); }}>{__('Another spool')}</Button></div>
                    </>
                )}
            </div>
        </>
    );
}

SpoolStation.layout = (page) => <AppLayout>{page}</AppLayout>;
