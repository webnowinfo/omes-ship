import { useCallback, useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import useConfirm from '../../../components/useConfirm';
import { apiGet } from '../../../lib/http';
import { __ } from '../../../lib/i18n';

export const UNIT_STATUS_LABELS = {
    planned: 'Planned',
    in_fabrication: 'In fabrication',
    assembled: 'Assembled',
    outfitted: 'Outfitted',
    painted: 'Painted',
    erected: 'Erected',
};
const SIDE_LABELS = { P: 'Port', S: 'Starboard', C: 'Centre' };
const str = (v) => (v === null || v === undefined ? '' : String(v));
const tonnes = (v) => (v === null || v === undefined ? '—' : `${Number(v).toLocaleString(undefined, { maximumFractionDigits: 1 })} t`);

function Fact({ label, children }) {
    return (
        <div>
            <div className="text-[11px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[13px] text-om-ink">{children || '—'}</div>
        </div>
    );
}

/**
 * Hull breakdown explorer: the tree loads one level at a time as nodes open;
 * the panel shows the selected unit — weights entered against what its parts
 * and sub-units add up to, its work packages, and the way into its parts.
 */
export default function HullExplorer() {
    const { project, roots = [], unitCount, levels = [], statuses = [], sides = [] } = usePage().props;
    const [children, setChildren] = useState({ root: roots });
    const [open, setOpen] = useState(() => new Set());
    const [selected, setSelected] = useState(null);
    const [detail, setDetail] = useState(null);
    const createDrawer = useResourceDrawer();
    const editDrawer = useResourceDrawer();
    const { confirm, dialog } = useConfirm();

    const fetchChildren = useCallback(async (parentId) => {
        const res = await apiGet(`/admin/shipbuilding/projects/${project.id}/hull/children?parent=${parentId}`);
        if (res.ok) {
            const { data } = await res.json();
            setChildren((c) => ({ ...c, [parentId]: data }));
        }
    }, [project.id]);

    const fetchDetail = useCallback(async (id) => {
        const res = await apiGet(`/admin/shipbuilding/hull-units/${id}`);
        setDetail(res.ok ? (await res.json()).data : null);
    }, []);

    // After any save or delete, the roots arrive fresh as a prop; refresh what is open too.
    useEffect(() => { setChildren((c) => ({ ...c, root: roots })); }, [roots]);
    useEffect(() => router.on('success', () => {
        open.forEach((id) => fetchChildren(id));
        if (selected) fetchDetail(selected);
    }), [open, selected, fetchChildren, fetchDetail]);

    const toggle = (node) => {
        const next = new Set(open);
        if (next.has(node.id)) next.delete(node.id);
        else { next.add(node.id); if (!children[node.id]) fetchChildren(node.id); }
        setOpen(next);
    };
    const select = (node) => { setSelected(node.id); fetchDetail(node.id); };

    // Units already on screen, as move targets and as parents for a new unit.
    const known = useMemo(() => Object.values(children).flat(), [children]);

    const fields = (mode) => [
        { name: 'code', label: 'Code', required: true },
        { name: 'name', label: 'Name' },
        { name: 'level_id', label: 'Level', type: 'select', required: true, options: levels.map((l) => ({ value: l.id, label: `${l.code} — ${l.name}` })) },
        {
            name: 'parent_id',
            label: mode === 'edit' ? 'Parent (moves the unit and everything under it)' : 'Parent',
            type: 'select',
            options: [{ value: '', label: '— None (top of the hull) —' }, ...known.map((u) => ({ value: u.id, label: `${u.code}${u.name ? ` — ${u.name}` : ''}` }))],
        },
        { name: 'status', label: 'Status', type: 'select', required: true, options: statuses.map((s) => ({ value: s, label: UNIT_STATUS_LABELS[s] ?? s })) },
        { name: 'frame_from', label: 'From frame' },
        { name: 'frame_to', label: 'To frame' },
        { name: 'deck', label: 'Deck' },
        { name: 'side', label: 'Side', type: 'select', options: [{ value: '', label: '—' }, ...sides.map((s) => ({ value: s, label: SIDE_LABELS[s] ?? s }))] },
        { name: 'net_weight_t', label: 'Net weight (t)', type: 'number', min: 0, step: 0.001 },
        { name: 'gross_weight_t', label: 'Gross weight with outfitting and lifting gear (t)', type: 'number', min: 0, step: 0.001 },
        { name: 'cog_x_m', label: 'Centre of gravity X (m)', type: 'number', step: 0.001 },
        { name: 'cog_y_m', label: 'Centre of gravity Y (m)', type: 'number', step: 0.001 },
        { name: 'cog_z_m', label: 'Centre of gravity Z (m)', type: 'number', step: 0.001 },
    ];

    const initial = (r) => ({
        code: str(r?.code), name: str(r?.name), level_id: str(r?.level_id), parent_id: str(r?.parent_id),
        status: r?.status ?? 'planned', frame_from: str(r?.frame_from), frame_to: str(r?.frame_to), deck: str(r?.deck), side: str(r?.side),
        net_weight_t: str(r?.net_weight_t), gross_weight_t: str(r?.gross_weight_t), cog_x_m: str(r?.cog_x_m), cog_y_m: str(r?.cog_y_m), cog_z_m: str(r?.cog_z_m),
    });

    const remove = () => confirm(
        { title: __('Delete :code?', { code: detail.code }), body: __('Its sub-units and parts are deleted with it. All of them can be restored from the trash.'), confirmLabel: __('Delete') },
        () => { router.delete(`/admin/shipbuilding/hull-units/${detail.id}`, { preserveScroll: true }); setSelected(null); setDetail(null); },
    );

    const renderNodes = (nodes, depth) => nodes.map((n) => (
        <div key={n.id}>
            <div
                className={`flex items-center gap-1.5 py-1 pr-2 rounded cursor-pointer text-[13px] ${selected === n.id ? 'bg-om-chip' : 'hover:bg-om-chip/60'}`}
                style={{ paddingLeft: 6 + depth * 18 }}
                onClick={() => select(n)}
            >
                <button
                    type="button"
                    className={`w-4 text-om-faint ${n.child_count ? '' : 'invisible'}`}
                    onClick={(e) => { e.stopPropagation(); toggle(n); }}
                    aria-label={open.has(n.id) ? __('Collapse') : __('Expand')}
                >
                    <Icon name={open.has(n.id) ? 'chevron-down' : 'chevron-right'} size={14} />
                </button>
                <span className="font-mono text-om-ink">{n.code}</span>
                <span className="text-[11.5px] text-om-faint truncate">{n.level_name}{n.is_erection_unit ? ` · ${__('erection unit')}` : ''}</span>
                <span className="ml-auto text-[11.5px] text-om-muted shrink-0">{__(UNIT_STATUS_LABELS[n.status] ?? n.status)}</span>
            </div>
            {open.has(n.id) && children[n.id] && renderNodes(children[n.id], depth + 1)}
        </div>
    ));

    const w = detail?.weights;
    const mismatch = w && w.entered_t !== null && w.parts_t > 0 && Math.abs(w.entered_t - w.parts_t) / w.entered_t > 0.1;

    return (
        <>
            <Head title={`${project.code} · ${__('Hull')}`} />
            <ProjectHeader
                project={project}
                active="hull"
                actions={<Button variant="primary" leftIcon={<Icon name="plus" size={14} />} onClick={createDrawer.create}>{__('New hull unit')}</Button>}
            />

            <div className="grid grid-cols-1 lg:grid-cols-[minmax(320px,420px)_1fr] gap-4">
                <div className="bg-om-card border border-om-line rounded-om p-2 max-h-[70vh] overflow-auto">
                    <div className="px-2 py-1 text-[12px] text-om-faint">{__(':count units', { count: unitCount })}</div>
                    {roots.length === 0
                        ? <p className="px-2 py-4 text-[13px] text-om-muted">{__('No hull breakdown yet. Start with the hull itself, or import units under Admin → Import.')}</p>
                        : renderNodes(children.root ?? [], 0)}
                </div>

                <div className="bg-om-card border border-om-line rounded-om p-5 min-h-[200px]">
                    {!detail ? (
                        <p className="text-[13px] text-om-muted">{__('Select a unit to see its details.')}</p>
                    ) : (
                        <>
                            {detail.breadcrumb.length > 0 && (
                                <div className="text-[12px] text-om-faint mb-1">{detail.breadcrumb.map((b) => b.code).join(' › ')} ›</div>
                            )}
                            <div className="flex items-start justify-between gap-3 mb-4">
                                <div>
                                    <h2 className="text-[19px] font-semibold font-mono text-om-ink">{detail.code}</h2>
                                    <p className="text-[13px] text-om-muted">{[detail.name, detail.level_name, __(UNIT_STATUS_LABELS[detail.status] ?? detail.status)].filter(Boolean).join(' · ')}</p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="secondary" onClick={() => createDrawer.create()} title={__('Add a unit under this one')}>{__('Add sub-unit')}</Button>
                                    <Button variant="secondary" leftIcon={<Icon name="square-pen" size={14} />} onClick={() => editDrawer.edit(detail)}>{__('Edit')}</Button>
                                    <Button variant="danger" leftIcon={<Icon name="trash-2" size={14} />} onClick={remove}>{__('Delete')}</Button>
                                </div>
                            </div>
                            <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                                <Fact label={__('Frames')}>{detail.frame_from || detail.frame_to ? `${detail.frame_from ?? '?'} – ${detail.frame_to ?? '?'}` : null}</Fact>
                                <Fact label={__('Deck')}>{detail.deck}</Fact>
                                <Fact label={__('Side')}>{detail.side ? __(SIDE_LABELS[detail.side]) : null}</Fact>
                                <Fact label={__('Gross weight')}>{tonnes(detail.gross_weight_t)}</Fact>
                                <Fact label={__('Net weight entered')}>{tonnes(w.entered_t)}</Fact>
                                <Fact label={__('Parts add up to')}>{`${tonnes(w.parts_t)} · ${__(':count parts', { count: w.part_count })}`}</Fact>
                                <Fact label={__('Sub-units add up to')}>{tonnes(w.children_t)}</Fact>
                                <Fact label={__('Centre of gravity')}>{detail.cog_x_m !== null ? `${detail.cog_x_m} / ${detail.cog_y_m ?? '?'} / ${detail.cog_z_m ?? '?'} m` : null}</Fact>
                            </div>
                            {mismatch && (
                                <p className="text-[12.5px] text-om-pending mb-3">{__('The entered net weight and the parts differ by more than 10 %. Check the weight or the part list.')}</p>
                            )}
                            <p className="text-[13px] mb-1">
                                <Link href={`/admin/shipbuilding/projects/${project.id}/parts?unit=${detail.id}`} className="text-om-ink underline">{__('Parts of :code and everything under it', { code: detail.code })}</Link>
                            </p>
                            {detail.flagged_parts > 0 && (
                                <p className="text-[13px] mb-1">
                                    <Link href={`/admin/shipbuilding/projects/${project.id}/parts?unit=${detail.id}&flagged=1`} className="text-om-pending underline">
                                        ▲ {__(':n parts flagged by a newer drawing revision', { n: detail.flagged_parts })}
                                    </Link>
                                </p>
                            )}
                            <p className="text-[13px] mb-4">
                                <Link href={`/admin/shipbuilding/traceability?type=unit&project=${project.id}&q=${encodeURIComponent(detail.code)}`} className="text-om-ink underline">{__('Steel certificates')}</Link>
                                {' · '}
                                <Link href={`/admin/shipbuilding/projects/${project.id}/welds?unit=${detail.id}`} className="text-om-ink underline">{__('Weld map')}</Link>
                                {' · '}
                                <Link href={`/admin/shipbuilding/hull-units/${detail.id}/dimensional`} className="text-om-ink underline">{__('Dimensional control')}</Link>
                            </p>
                            <h3 className="text-[13.5px] font-semibold text-om-ink mb-1">{__('Non-conformances')}</h3>
                            {(detail.issues ?? []).length === 0
                                ? <p className="text-[12.5px] text-om-faint mb-4">{__('None recorded for this unit.')}</p>
                                : (
                                    <ul className="mb-4 divide-y divide-om-line text-[12.5px]">
                                        {detail.issues.map((i) => (
                                            <li key={i.id} className="py-1.5">
                                                <Link href={`/admin/issues/${i.id}/actions`} className={['RESOLVED', 'CLOSED'].includes(i.status) ? 'text-om-muted underline' : 'text-om-ink underline'}>{i.title}</Link>
                                                <div className="text-om-faint">{[i.type, i.joint_no, i.reported_at, i.status].filter(Boolean).join(' · ')}</div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            <h3 className="text-[13.5px] font-semibold text-om-ink mb-1">{__('Work packages')}</h3>
                            {detail.work_packages.length === 0
                                ? <p className="text-[12.5px] text-om-faint">{__('No work package is linked to this unit.')}</p>
                                : (
                                    <ul className="text-[13px] divide-y divide-om-line">
                                        {detail.work_packages.map((p) => (
                                            <li key={p.id} className="py-1.5">
                                                <Link href={`/admin/shipbuilding/work-packages/${p.id}`} className="font-mono text-om-ink underline">{p.order_no}</Link>
                                                {p.description && <span className="text-om-muted"> — {p.description}</span>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                        </>
                    )}
                </div>
            </div>

            <ResourceFormDrawer
                {...createDrawer.props}
                action={`/admin/shipbuilding/projects/${project.id}/hull-units`}
                fields={fields}
                initial={() => initial({ parent_id: detail?.id ?? null, level_id: levels.find((l) => l.depth > (levels.find((x) => x.id === detail?.level_id)?.depth ?? -1))?.id })}
                title={{ create: detail ? __('New unit under :code', { code: detail.code }) : __('New hull unit'), edit: '' }}
            />
            <ResourceFormDrawer
                {...editDrawer.props}
                action="/admin/shipbuilding/hull-units"
                fields={fields}
                initial={initial}
                title={{ create: '', edit: __('Edit :code', { code: detail?.code ?? '' }) }}
            />
            {dialog}
        </>
    );
}

HullExplorer.layout = (page) => <AppLayout>{page}</AppLayout>;
