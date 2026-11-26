import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { __ } from '../../../lib/i18n';

const TYPE_LABELS = { plate: 'Plate', profile: 'Profile', bracket: 'Bracket', pipe: 'Pipe', other: 'Other' };
const STATUS_LABELS = { planned: 'Planned', nested: 'Nested', cut: 'Cut', formed: 'Formed', fitted: 'Fitted' };
const str = (v) => (v === null || v === undefined ? '' : String(v));
const num = (v, digits = 1) => (v === null || v === undefined ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: digits }));

/**
 * A project's parts, page by page. Opened from the hull explorer as
 * `?unit=<id>`, it shows that unit's whole subtree.
 */
export default function ProjectParts() {
    const { project, unitFilter, flaggedFilter = false, units = [], materials = [], types = [], statuses = [] } = usePage().props;
    const drawer = useResourceDrawer();

    // `?unit=` narrows to a unit's subtree, `?flagged=1` to parts a drawing release left on an older revision.
    const query = [unitFilter && `filters[unit][eq]=${unitFilter.id}`, flaggedFilter && 'filters[flagged]=true'].filter(Boolean).join('&');
    const endpoint = `/admin/shipbuilding/projects/${project.id}/parts/rows${query ? `?${query}` : ''}`;

    const fields = [
        { name: 'part_no', label: 'Part no.', required: true },
        { name: 'hull_unit_id', label: 'Hull unit', type: 'select', required: true, options: units.map((u) => ({ value: u.id, label: `${u.code}${u.name ? ` — ${u.name}` : ''}` })) },
        { name: 'drawing_no', label: 'Drawing no.' },
        { name: 'drawing_revision', label: 'Drawing revision' },
        { name: 'part_type', label: 'Type', type: 'select', required: true, options: types.map((t) => ({ value: t, label: TYPE_LABELS[t] ?? t })) },
        { name: 'material_id', label: 'Material', type: 'select', options: [{ value: '', label: '— None —' }, ...materials.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}` }))] },
        { name: 'thickness_mm', label: 'Thickness (mm)', type: 'number', min: 0, step: 0.5 },
        { name: 'length_mm', label: 'Length (mm)', type: 'number', min: 0, step: 1 },
        { name: 'width_mm', label: 'Width (mm)', type: 'number', min: 0, step: 1 },
        { name: 'net_weight_kg', label: 'Net weight each (kg)', type: 'number', min: 0, step: 0.01 },
        { name: 'quantity', label: 'Quantity', type: 'number', required: true, min: 1, step: 1 },
        { name: 'needs_forming', label: 'Needs forming (curved plate, bent profile)', type: 'checkbox' },
        { name: 'status', label: 'Status', type: 'select', required: true, options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })) },
    ];

    const initial = (r) => ({
        part_no: str(r?.part_no), hull_unit_id: str(r?.hull_unit_id ?? unitFilter?.id), drawing_no: str(r?.drawing_no),
        drawing_revision: str(r?.drawing_revision), part_type: r?.part_type ?? 'plate', material_id: str(r?.material_id),
        thickness_mm: str(r?.thickness_mm), length_mm: str(r?.length_mm), width_mm: str(r?.width_mm), net_weight_kg: str(r?.net_weight_kg),
        quantity: str(r?.quantity ?? 1), needs_forming: r?.needs_forming ?? false, status: r?.status ?? 'planned',
    });

    const columns = [
        { key: 'part_no', label: __('Part no.'), className: 'font-mono text-om-ink' },
        { key: 'unit_code', label: __('Unit'), className: 'font-mono' },
        { key: 'drawing_no', label: __('Drawing'), render: (r) => (r.drawing_no ? `${r.drawing_no}${r.drawing_revision ? ` rev ${r.drawing_revision}` : ''}` : '—') },
        { key: 'part_type', label: __('Type'), filter: 'select', options: types.map((t) => ({ value: t, label: TYPE_LABELS[t] ?? t })), render: (r) => __(TYPE_LABELS[r.part_type] ?? r.part_type) },
        { key: 'material_code', label: __('Material'), render: (r) => r.material_code ?? '—' },
        { key: 'thickness_mm', label: __('t (mm)'), filter: 'number', render: (r) => num(r.thickness_mm) },
        { key: 'length_mm', label: __('L (mm)'), filter: 'number', render: (r) => num(r.length_mm, 0) },
        { key: 'width_mm', label: __('B (mm)'), filter: 'number', render: (r) => num(r.width_mm, 0) },
        { key: 'net_weight_kg', label: __('Weight (kg)'), filter: 'number', render: (r) => num(r.net_weight_kg) },
        { key: 'quantity', label: __('Qty'), filter: 'number' },
        { key: 'needs_forming', label: __('Forming'), filter: 'select', options: [{ value: 'true', label: 'Yes' }, { value: 'false', label: 'No' }], render: (r) => (r.needs_forming ? __('Yes') : '—') },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })), render: (r) => <span>{__(STATUS_LABELS[r.status] ?? r.status)}{r.flagged && <span className="ml-1.5 text-om-pending" title={__('A newer drawing revision was released')}>▲ {__('check revision')}{r.flag_revision ? ` ${r.flag_revision}` : ''}</span>}</span> },
    ];

    const actions = (r) => [
        ...(r.flagged ? [{
            label: __('Confirm no change'),
            icon: 'check',
            confirm: { title: __('Confirm :part is unchanged by rev :rev?', { part: r.part_no, rev: r.flag_revision ?? '' }), body: __('The part moves to the new revision as it is, and the flag clears.'), confirmLabel: __('Confirm no change') },
            onClick: () => router.post(`/admin/shipbuilding/parts/${r.id}/confirm-revision`, {}, { preserveScroll: true }),
        }] : []),
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete part ":name"?', { name: r.part_no }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/parts/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Parts')}`} />
            <ProjectHeader project={project} active="parts" />
            <ResourceTable
                endpoint={endpoint}
                title={__('Parts')}
                breadcrumbs={[
                    { label: 'Shipbuilding', href: '/admin/shipbuilding' },
                    { label: 'Projects', href: '/admin/shipbuilding/projects' },
                    { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` },
                ]}
                subtitle={(unitFilter || flaggedFilter) && (
                    <span className="text-[12.5px] text-om-muted">
                        {unitFilter && __(':code and everything under it.', { code: unitFilter.code })}{' '}
                        {flaggedFilter && __('Flagged for a newer revision')}{' '}
                        <Link href={`/admin/shipbuilding/projects/${project.id}/parts`} className="text-om-ink underline">{__('All parts')}</Link>
                    </span>
                )}
                onCreate={drawer.create}
                createLabel={__('New part')}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No parts yet. Import them from the CAD part list under Admin → Import.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/parts' : `/admin/shipbuilding/projects/${project.id}/parts`}
                fields={fields}
                initial={initial}
                title={{ create: __('New part'), edit: __('Edit part') }}
            />
        </>
    );
}

ProjectParts.layout = (page) => <AppLayout>{page}</AppLayout>;
