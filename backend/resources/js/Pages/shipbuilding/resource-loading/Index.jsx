import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import PageTitle from '../../../components/PageTitle';
import { __ } from '../../../lib/i18n';

/**
 * Sequential shading of a cell by load (demand ÷ capacity): one hue, light to
 * dark (blue ramp steps 100–450). Over capacity is a status, not a shade: it
 * gets the critical ink plus ▲, never colour alone.
 */
const RAMP = ['#cde2fb', '#9ec5f4', '#6da7ec', '#3987e5', '#2a78d6'];
const shade = (ratio) => (ratio <= 0 ? 'transparent' : RAMP[Math.min(RAMP.length - 1, Math.floor(ratio * RAMP.length))]);
const inkOn = (ratio) => (ratio >= 0.6 ? '#ffffff' : undefined);

/** Hours each trade is needed per week against the hours its people have. */
export default function ResourceLoading() {
    const { weeks = [], trades = [], from, weekCount, hoursPerWorker, project, projects = [] } = usePage().props;

    const go = (params) => router.get('/admin/shipbuilding/resource-loading', {
        from, weeks: weekCount, hours_per_worker: hoursPerWorker, ...(project ? { project } : {}), ...params,
    }, { preserveState: true, preserveScroll: true });
    const shift = (w) => {
        const d = new Date(`${from}T00:00:00Z`);
        d.setUTCDate(d.getUTCDate() + w * 7);
        go({ from: d.toISOString().slice(0, 10) });
    };

    const overloaded = trades.reduce((n, t) => n + t.demand.filter((d) => d > t.capacity).length, 0);

    return (
        <>
            <Head title={__('Trade loading')} />
            <PageTitle>{__('Trade loading')}</PageTitle>

            <div className="flex flex-wrap items-center justify-between gap-3 mb-3">
                <div className="flex items-center gap-2">
                    <Button variant="secondary" onClick={() => shift(-Math.ceil(weekCount / 2))} title={__('Earlier')}><Icon name="chevron-left" size={14} /></Button>
                    <Button variant="secondary" onClick={() => go({ from: undefined })}>{__('Today')}</Button>
                    <Button variant="secondary" onClick={() => shift(Math.ceil(weekCount / 2))} title={__('Later')}><Icon name="chevron-right" size={14} /></Button>
                </div>
                <div className="flex flex-wrap items-center gap-2 text-[13px]">
                    <select value={project ?? ''} onChange={(e) => go({ project: e.target.value || undefined })} className="border border-om-line rounded-om bg-om-card px-2 py-1.5">
                        <option value="">{__('All projects')}</option>
                        {projects.map((p) => <option key={p.id} value={p.id}>{p.code} — {p.name}</option>)}
                    </select>
                    <select value={weekCount} onChange={(e) => go({ weeks: Number(e.target.value) })} className="border border-om-line rounded-om bg-om-card px-2 py-1.5">
                        {[8, 16, 26, 52].map((w) => <option key={w} value={w}>{__(':count weeks', { count: w })}</option>)}
                    </select>
                    <label className="inline-flex items-center gap-1.5 text-om-muted">
                        {__('Hours per worker per week')}
                        <input
                            type="number" min="1" max="84" step="1" defaultValue={hoursPerWorker}
                            onBlur={(e) => Number(e.target.value) !== hoursPerWorker && go({ hours_per_worker: Number(e.target.value) })}
                            className="w-16 border border-om-line rounded-om bg-om-card px-2 py-1"
                        />
                    </label>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-x-5 gap-y-1 text-[12.5px] text-om-muted mb-3">
                <span className="inline-flex items-center gap-1.5">
                    {__('Load')}:
                    {RAMP.map((c, i) => <span key={c} className="inline-block w-5 h-3" style={{ background: c }} title={`${i * 20}–${(i + 1) * 20} %`} />)}
                    <span>0 → 100 %</span>
                </span>
                <span className="text-om-blocked">▲ {__('over capacity')}</span>
                {overloaded > 0 && <span className="text-om-blocked">{__(':count trade-weeks over capacity.', { count: overloaded })}</span>}
            </div>

            {trades.length === 0 ? (
                <div className="bg-om-card border border-om-line rounded-om p-8 text-center text-om-muted text-[13px]">
                    {__('Nothing to show yet. Give work packages hours by trade, and workers a trade under Workforce.')}
                </div>
            ) : (
                <div className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                    <table className="text-[12px] border-collapse">
                        <thead>
                            <tr className="text-om-muted">
                                <th className="sticky left-0 bg-om-card text-left font-normal px-3 py-2 min-w-[180px]">{__('Trade')}</th>
                                <th className="text-right font-normal px-2 py-2 whitespace-nowrap">{__('Capacity (h/week)')}</th>
                                {weeks.map((w) => <th key={w} className="font-normal px-1 py-2 whitespace-nowrap">{w.slice(5)}</th>)}
                            </tr>
                        </thead>
                        <tbody>
                            {trades.map((t) => (
                                <tr key={t.id} className="border-t border-om-line/60">
                                    <td className="sticky left-0 bg-om-card px-3 py-1.5 text-om-ink">
                                        {t.name}
                                        <span className="text-om-faint"> · {__(':count workers', { count: t.workers })}</span>
                                    </td>
                                    <td className="px-2 py-1.5 text-right tabular-nums text-om-muted">{Math.round(t.capacity).toLocaleString()}</td>
                                    {t.demand.map((d, i) => {
                                        const over = d > t.capacity;
                                        const ratio = t.capacity > 0 ? d / t.capacity : (d > 0 ? 1 : 0);
                                        return (
                                            <td
                                                key={weeks[i]}
                                                className={`px-1 py-1.5 text-center tabular-nums min-w-[46px] border-l-2 border-om-card ${over ? 'text-om-blocked font-semibold' : ''}`}
                                                style={over ? undefined : { background: shade(ratio), color: inkOn(ratio) }}
                                                title={`${t.name} · ${__('week of :date', { date: weeks[i] })}: ${Math.round(d)} / ${Math.round(t.capacity)} h`}
                                            >
                                                {d > 0 ? `${over ? '▲' : ''}${Math.round(d)}` : ''}
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}

ResourceLoading.layout = (page) => <AppLayout>{page}</AppLayout>;
