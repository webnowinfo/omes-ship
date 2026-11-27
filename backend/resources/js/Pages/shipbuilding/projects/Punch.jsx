import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Button, Modal, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { PARTY_LABELS } from '../../../components/shipbuilding/InspectionList';
import { PUNCH_CATEGORY_LABELS, PUNCH_STATUS_LABELS } from '../../../components/shipbuilding/labels';
import { apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content ?? '';
const CATEGORY_TONE = { A: 'text-om-blocked font-semibold', B: 'text-om-pending font-semibold', C: 'text-om-muted font-semibold' };

/** Photos of one punch item: take or pick one on the walk-down, see the others. */
function PhotosModal({ item, onClose }) {
    const [photos, setPhotos] = useState(null);
    const file = useRef(null);
    const toast = useToast();
    const load = () => item && apiGet(`/admin/shipbuilding/punch-items/${item.id}/photos`).then((r) => r.json()).then((j) => setPhotos(j.data));
    useEffect(() => { setPhotos(null); load(); /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, [item]);

    const upload = async (e) => {
        const f = e.target.files?.[0];
        e.target.value = '';
        if (!f) return;
        const body = new FormData();
        body.append('file', f);
        const res = await fetch(`/admin/shipbuilding/punch-items/${item.id}/photos`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }, body });
        const json = await res.json().catch(() => ({}));
        toast({ severity: res.ok ? 'success' : 'error', title: res.ok ? json.message : (json.errors?.file?.[0] ?? json.message) });
        load();
    };

    return (
        <Modal open={item !== null} onClose={onClose} title={item ? `${item.punch_no} · ${__('Photos')}` : ''}>
            {item && (
                <div className="space-y-3 text-[13px]">
                    <p className="text-om-muted">{item.description}</p>
                    <Button size="sm" variant="secondary" onClick={() => file.current?.click()}>{__('Add photo')}</Button>
                    <input ref={file} type="file" className="hidden" accept="image/*,.pdf" capture="environment" onChange={upload} />
                    {photos === null ? <p className="text-om-faint">{__('Loading…')}</p> : photos.length === 0 ? <p className="text-om-faint">{__('No photos yet.')}</p> : (
                        <div className="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            {photos.map((p) => (
                                <a key={p.id} href={`/admin/shipbuilding/punch-items/${item.id}/photos/${p.id}`} target="_blank" rel="noreferrer" className="block border border-om-line rounded-om overflow-hidden">
                                    {/\.(jpe?g|png|webp)$/i.test(p.name)
                                        ? <img src={`/admin/shipbuilding/punch-items/${item.id}/photos/${p.id}`} alt={p.name} className="w-full h-28 object-cover" loading="lazy" />
                                        : <span className="block p-3 truncate">{p.name}</span>}
                                </a>
                            ))}
                        </div>
                    )}
                </div>
            )}
        </Modal>
    );
}

/** Asks what was done (clear) or why it is not accepted (reject). */
function NoteModal({ action, onClose }) {
    const [note, setNote] = useState('');
    if (!action) return null;
    const submit = (e) => {
        e.preventDefault();
        router.post(`/admin/shipbuilding/punch-items/${action.item.id}/step`, { step: action.step, note: note || null }, { preserveScroll: true, onSuccess: () => { setNote(''); onClose(); } });
    };
    return (
        <Modal open onClose={onClose} title={`${action.item.punch_no} · ${action.step === 'clear' ? __('Clear') : __('Send back')}`}>
            <form onSubmit={submit} className="space-y-3 text-[13px]">
                <p className="text-om-muted">{action.item.description}</p>
                <textarea autoFocus value={note} onChange={(e) => setNote(e.target.value)} rows={3} required={action.step === 'reject'}
                    placeholder={action.step === 'clear' ? __('What was done (optional)') : __('Why the clearance is not accepted')}
                    className="w-full rounded-om border border-om-line bg-om-bg px-3 py-2" />
                <div className="flex justify-end gap-2">
                    <Button variant="secondary" type="button" onClick={onClose}>{__('Cancel')}</Button>
                    <Button type="submit">{action.step === 'clear' ? __('Clear') : __('Send back')}</Button>
                </div>
            </form>
        </Modal>
    );
}

/** The punch list, page by page, filtered by category, system, party and status; walk-down capture with photos. */
export default function ProjectPunch() {
    const { project, systems = [], zones = [], tests = [], trades = [], contractors = [], categories = [], parties = [], statuses = [], summary } = usePage().props;
    const drawer = useResourceDrawer();
    const [photos, setPhotos] = useState(null);
    const [note, setNote] = useState(null);
    const none = { value: '', label: '— None —' };
    const post = (r, step) => router.post(`/admin/shipbuilding/punch-items/${r.id}/step`, { step }, { preserveScroll: true });

    const fields = [
        { name: 'category', label: 'Category', type: 'select', required: true, options: categories.map((c) => ({ value: c, label: PUNCH_CATEGORY_LABELS[c] ?? c })) },
        { name: 'description', label: 'Description', type: 'textarea', required: true },
        { name: 'system_id', label: 'System', type: 'select', options: [none, ...systems.map((s) => ({ value: s.id, label: `${s.code} — ${s.name}` }))] },
        { name: 'zone_id', label: 'Zone', type: 'select', options: [none, ...zones.map((z) => ({ value: z.id, label: `${z.code}${z.name ? ` — ${z.name}` : ''}` }))] },
        { name: 'location', label: 'Location', help: 'e.g. ER-FL2, frame 18 starboard' },
        { name: 'raised_by_party', label: 'Raised by', type: 'select', required: true, options: parties.map((p) => ({ value: p, label: PARTY_LABELS[p] ?? p })) },
        { name: 'test_id', label: 'Found in test', type: 'select', options: [none, ...tests.map((t) => ({ value: t.id, label: `${t.test_no} — ${t.title}` }))] },
        { name: 'responsible_trade_id', label: 'Responsible trade', type: 'select', options: [none, ...trades.map((t) => ({ value: t.id, label: t.name }))] },
        { name: 'contractor_company_id', label: 'Subcontractor', type: 'select', options: [none, ...contractors.map((c) => ({ value: c.id, label: c.name }))] },
        { name: 'due_date', label: 'Due', type: 'date' },
        { name: 'punch_no', label: 'Punch no.', help: 'Left empty: the next number (PL-0001, …)' },
    ];
    const initial = (r) => ({
        category: str(r?.category ?? 'B'), description: str(r?.description), system_id: str(r?.system_id), zone_id: str(r?.zone_id), location: str(r?.location),
        raised_by_party: str(r?.raised_by_party ?? 'yard_qc'), test_id: str(r?.test_id), responsible_trade_id: str(r?.responsible_trade_id),
        contractor_company_id: str(r?.contractor_company_id), due_date: str(r?.due_date), punch_no: str(r?.punch_no),
    });

    const columns = [
        { key: 'punch_no', label: __('No.'), className: 'font-mono text-om-ink' },
        { key: 'category', label: __('Cat.'), filter: 'select', options: categories.map((c) => ({ value: c, label: c })), render: (r) => <span className={CATEGORY_TONE[r.category]}>{r.category}</span> },
        { key: 'description', label: __('Description'), render: (r) => <span className="text-om-ink">{r.description}{r.location && <span className="text-om-faint"> · {r.location}</span>}{r.photos > 0 && <span className="text-om-faint"> · 📷 {r.photos}</span>}</span> },
        { key: 'system_code', label: __('System'), className: 'font-mono', render: (r) => r.system_code ?? '—' },
        { key: 'zone_code', label: __('Zone'), className: 'font-mono', render: (r) => r.zone_code ?? '—' },
        { key: 'raised_by_party', label: __('Raised by'), filter: 'select', options: parties.map((p) => ({ value: p, label: PARTY_LABELS[p] ?? p })), render: (r) => __(PARTY_LABELS[r.raised_by_party] ?? r.raised_by_party) },
        { key: 'trade_name', label: __('Trade'), render: (r) => r.trade_name ?? '—' },
        { key: 'due_date', label: __('Due'), filter: 'date', render: (r) => (r.due_date ? <span className={r.overdue ? 'text-om-blocked font-medium' : ''}>{r.due_date}</span> : '—') },
        {
            key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: PUNCH_STATUS_LABELS[s] ?? s })),
            render: (r) => <span title={r.clearance_note ?? undefined}>{__(PUNCH_STATUS_LABELS[r.status] ?? r.status)}{r.test_no && <span className="text-om-faint font-mono"> · {r.test_no}</span>}{r.owner_agreed_at && <span className="text-om-faint"> · {__('owner agreed')}</span>}</span>,
        },
    ];

    const tile = (label, value, tone) => (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className={`text-[22px] font-semibold tabular-nums ${value ? (tone ?? 'text-om-ink') : 'text-om-ink'}`}>{value}</div>
        </div>
    );

    return (
        <>
            <Head title={`${project.code} · ${__('Punch list')}`} />
            <ProjectHeader project={project} active="punch" />
            <div className="grid grid-cols-2 md:grid-cols-5 gap-3 mb-4">
                {tile(__('Open A'), summary.open_a, 'text-om-blocked')}
                {tile(__('Open B'), summary.open_b, 'text-om-pending')}
                {tile(__('Open C'), summary.open_c)}
                {tile(__('Awaiting verification'), summary.awaiting_verification)}
                {tile(__('Overdue'), summary.overdue, 'text-om-blocked')}
            </div>
            <ResourceTable
                endpoint={`/admin/shipbuilding/projects/${project.id}/punch/rows`}
                title={__('Punch list')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }, { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` }]}
                onCreate={drawer.create}
                createLabel={__('Raise punch item')}
                columns={columns}
                actions={(r) => [
                    ...(r.status === 'open' ? [{ label: __('Clear'), icon: 'check', onClick: () => setNote({ item: r, step: 'clear' }) }] : []),
                    ...(r.status === 'cleared' ? [
                        { label: __('Verify'), icon: 'check-check', onClick: () => post(r, 'verify') },
                        { label: __('Send back'), icon: 'undo-2', onClick: () => setNote({ item: r, step: 'reject' }) },
                    ] : []),
                    ...(r.status === 'verified' ? [{ label: __('Close'), icon: 'lock', onClick: () => post(r, 'close') }] : []),
                    ...(r.category === 'C' && r.status !== 'closed' && !r.owner_agreed_at ? [{ label: __('Owner agrees to leave it open at delivery'), icon: 'handshake', onClick: () => post(r, 'agree') }] : []),
                    { label: __('Photos'), icon: 'camera', onClick: () => setPhotos(r) },
                    { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
                    { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete punch item :punch?', { punch: r.punch_no }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/punch-items/${r.id}`, { preserveScroll: true }) },
                ]}
                bodyMaxHeight="none"
                emptyText={__('No punch items. Raise them on the walk-down.')}
            />
            <ResourceFormDrawer {...drawer.props} action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/punch-items' : `/admin/shipbuilding/projects/${project.id}/punch`} fields={fields} initial={initial} title={{ create: __('Raise punch item'), edit: __('Edit punch item') }} />
            <PhotosModal item={photos} onClose={() => setPhotos(null)} />
            <NoteModal action={note} onClose={() => setNote(null)} />
        </>
    );
}

ProjectPunch.layout = (page) => <AppLayout>{page}</AppLayout>;
