import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { DISCIPLINE_LABELS, STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { INVOLVEMENT_LABELS } from '../../../components/shipbuilding/InspectionList';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/** One ITP: its items with each party's H / W / R / S, and the routing step a hold point stops. */
export default function ItpShow() {
    const { template, items = [], involvements = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const party = (name, label) => ({ name, label, type: 'select', options: [{ value: '', label: '—' }, ...involvements.map((i) => ({ value: i, label: `${i} — ${INVOLVEMENT_LABELS[i]}` }))] });

    const fields = [
        { name: 'sort_order', label: 'Order', type: 'number', min: 0, step: 10 },
        { name: 'activity', label: 'Activity', required: true, help: 'e.g. Fit-up of block butt, UT of erection butts' },
        { name: 'reference', label: 'Reference', help: 'Rule, standard or drawing' },
        { name: 'acceptance_criteria', label: 'Acceptance criteria' },
        party('yard_qc', 'Yard QC'),
        party('owner', 'Owner'),
        party('class', 'Class'),
        { name: 'notice_hours', label: 'Notice (hours)', type: 'number', required: true, min: 0, step: 1 },
        { name: 'step_name', label: 'Routing step it holds', help: 'The work order step that stops at this item when someone holds it (H)' },
    ];

    return (
        <>
            <Head title={template.code} />
            <div className="flex flex-wrap items-start justify-between gap-3 mb-4">
                <div>
                    <p className="text-[12.5px] text-om-faint"><Link href="/admin/shipbuilding/itp-templates" className="underline">{__('Inspection and test plans')}</Link></p>
                    <h1 className="text-[22px] font-semibold text-om-ink"><span className="font-mono">{template.code}</span> · {template.name}</h1>
                    <p className="text-[13px] text-om-muted">{__(STAGE_LABELS[template.stage] ?? template.stage)} · {__(DISCIPLINE_LABELS[template.discipline] ?? template.discipline)}{!template.is_active && ` · ${__('inactive')}`}</p>
                </div>
                <Button leftIcon={<Icon name="plus" size={14} />} onClick={drawer.create}>{__('Add item')}</Button>
            </div>
            <div className="bg-om-card border border-om-line rounded-om overflow-x-auto">
                <table className="w-full text-[13px]">
                    <thead className="text-left text-[11.5px] uppercase tracking-wide text-om-faint">
                        <tr>
                            <th className="px-4 py-2">{__('Activity')}</th><th className="px-4 py-2">{__('Reference')}</th>
                            <th className="px-3 py-2 text-center">{__('Yard QC')}</th><th className="px-3 py-2 text-center">{__('Owner')}</th><th className="px-3 py-2 text-center">{__('Class')}</th>
                            <th className="px-3 py-2 text-right">{__('Notice')}</th><th className="px-4 py-2">{__('Holds step')}</th><th className="px-4 py-2" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-om-line">
                        {items.map((i) => (
                            <tr key={i.id}>
                                <td className="px-4 py-2 text-om-ink">{i.activity}{i.acceptance_criteria && <div className="text-[12px] text-om-muted">{i.acceptance_criteria}</div>}</td>
                                <td className="px-4 py-2 text-om-muted">{i.reference ?? '—'}</td>
                                {['yard_qc', 'owner', 'class'].map((p) => <td key={p} className={`px-3 py-2 text-center font-mono ${i[p] === 'H' ? 'text-om-blocked font-semibold' : ''}`} title={INVOLVEMENT_LABELS[i[p]] ? __(INVOLVEMENT_LABELS[i[p]]) : ''}>{i[p] ?? '–'}</td>)}
                                <td className="px-3 py-2 text-right tabular-nums">{i.notice_hours} h</td>
                                <td className="px-4 py-2">{i.step_name ?? '—'}</td>
                                <td className="px-4 py-2 text-right whitespace-nowrap">
                                    <button type="button" className="text-om-muted hover:text-om-ink" onClick={() => drawer.edit(i)} title={__('Edit')}><Icon name="square-pen" size={15} /></button>
                                    {!i.used && <button type="button" className="text-om-faint hover:text-om-blocked ml-2" onClick={() => router.delete(`/admin/shipbuilding/itp-items/${i.id}`, { preserveScroll: true })} title={__('Remove')}><Icon name="trash-2" size={15} /></button>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {items.length === 0 && <p className="px-4 py-3 text-[13px] text-om-faint">{__('No items yet.')}</p>}
            </div>
            <p className="text-[12px] text-om-muted mt-2">{__('H hold: work stops until the party accepts. W witness: the party is invited. R review of the records. S surveillance, unannounced.')}</p>
            <ResourceFormDrawer
                {...drawer.props}
                action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/itp-items' : `/admin/shipbuilding/itp-templates/${template.id}/items`}
                fields={fields}
                initial={(r) => ({
                    sort_order: str(r?.sort_order), activity: str(r?.activity), reference: str(r?.reference), acceptance_criteria: str(r?.acceptance_criteria),
                    yard_qc: str(r?.yard_qc ?? 'W'), owner: str(r?.owner), class: str(r?.class), notice_hours: str(r?.notice_hours ?? 24), step_name: str(r?.step_name),
                })}
                title={{ create: __('Add item'), edit: __('Edit item') }}
            />
        </>
    );
}

ItpShow.layout = (page) => <AppLayout>{page}</AppLayout>;
