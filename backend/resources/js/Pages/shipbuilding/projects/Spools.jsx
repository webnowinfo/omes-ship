import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { SPOOL_STATUS_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const TONE = { ndt_accepted: 'text-om-running', pressure_tested: 'text-om-running', installed: 'text-om-done', system_tested: 'text-om-done' };

function Kpi({ label, value, total }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className="text-[24px] font-semibold tabular-nums text-om-ink">{value}{total !== undefined && <span className="text-[14px] text-om-faint"> / {total}</span>}</div>
        </div>
    );
}

/** The project's pipe spools, page by page: isometric, zone, welds and status; one step forward at a time. */
export default function ProjectSpools() {
    const { project, systemFilter, systems = [], zones = [], units = [], materials = [], statuses = [], summary } = usePage().props;
    const drawer = useResourceDrawer();
    const none = { value: '', label: '— None —' };
    const endpoint = `/admin/shipbuilding/projects/${project.id}/spools/rows${systemFilter ? `?filters[system][eq]=${systemFilter.id}` : ''}`;

    const fields = [
        { name: 'spool_no', label: 'Spool no.', required: true, help: 'e.g. 721-FO-001-S01' },
        { name: 'nominal_diameter', label: 'Nominal diameter', required: true, help: 'e.g. DN80' },
        { name: 'system_id', label: 'System', type: 'select', options: [none, ...systems.map((s) => ({ value: s.id, label: `${s.code} — ${s.name}` }))] },
        { name: 'zone_id', label: 'Planned zone', type: 'select', options: [none, ...zones.map((z) => ({ value: z.id, label: `${z.code}${z.name ? ` — ${z.name}` : ''}` }))], help: 'Installing it elsewhere is refused at the spool station' },
        { name: 'hull_unit_id', label: 'Pre-outfitted in hull unit', type: 'select', options: [none, ...units.map((u) => ({ value: u.id, label: u.code }))] },
        { name: 'iso_drawing_no', label: 'Isometric' },
        { name: 'iso_revision', label: 'Isometric revision' },
        { name: 'line_class', label: 'Piping class' },
        { name: 'material_id', label: 'Pipe spec (catalogue item)', type: 'select', options: [none, ...materials.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}` }))] },
        { name: 'length_m', label: 'Length (m)', type: 'number', min: 0, step: 0.01 },
        { name: 'weight_kg', label: 'Weight (kg)', type: 'number', min: 0, step: 0.1 },
        { name: 'test_pressure_bar', label: 'Test pressure (bar)', type: 'number', min: 0, step: 0.5, help: 'Needed before the pressure test is recorded' },
        { name: 'coating_spec', label: 'Coating', help: 'e.g. galvanised, painted' },
        { name: 'location', label: 'Storage location' },
    ];
    const initial = (r) => ({
        spool_no: str(r?.spool_no), nominal_diameter: str(r?.nominal_diameter), system_id: str(r?.system_id ?? systemFilter?.id), zone_id: str(r?.zone_id),
        hull_unit_id: str(r?.hull_unit_id), iso_drawing_no: str(r?.iso_drawing_no), iso_revision: str(r?.iso_revision), line_class: str(r?.line_class),
        material_id: str(r?.material_id), length_m: str(r?.length_m), weight_kg: str(r?.weight_kg), test_pressure_bar: str(r?.test_pressure_bar),
        coating_spec: str(r?.coating_spec), location: str(r?.location),
    });

    const columns = [
        { key: 'spool_no', label: __('Spool'), className: 'font-mono text-om-ink' },
        { key: 'nominal_diameter', label: __('DN') },
        { key: 'line_class', label: __('Class'), render: (r) => r.line_class ?? '—' },
        { key: 'iso_drawing_no', label: __('Isometric'), render: (r) => (r.iso_drawing_no ? `${r.iso_drawing_no}${r.iso_revision ? ` rev ${r.iso_revision}` : ''}` : '—') },
        { key: 'system_code', label: __('System'), className: 'font-mono', render: (r) => r.system_code ?? '—' },
        { key: 'zone_code', label: __('Zone'), className: 'font-mono', render: (r) => r.zone_code ?? '—' },
        { key: 'unit_code', label: __('Unit'), className: 'font-mono', render: (r) => r.unit_code ?? '—' },
        {
            key: 'joints', label: __('Welds accepted'), filter: false, sortable: false,
            render: (r) => (r.joints_total ? <span className={r.joints_accepted === r.joints_total ? 'text-om-done' : ''}>{r.joints_accepted} / {r.joints_total}</span> : <span className="text-om-faint">—</span>),
        },
        { key: 'location', label: __('Location'), render: (r) => r.location ?? '—' },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: SPOOL_STATUS_LABELS[s] ?? s })), render: (r) => <span className={TONE[r.status] ?? ''}>{__(SPOOL_STATUS_LABELS[r.status] ?? r.status)}</span> },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Spools')}`} />
            <ProjectHeader project={project} active="spools" />
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
                <Kpi label={__('Spools')} value={summary.total} />
                <Kpi label={__('NDT accepted')} value={summary.ndt_accepted} total={summary.total} />
                <Kpi label={__('Delivered')} value={summary.delivered} total={summary.total} />
                <Kpi label={__('Installed')} value={summary.installed} total={summary.total} />
            </div>
            {systemFilter && (
                <p className="text-[13px] text-om-muted mb-2">
                    {__('System :code and its subsystems.', { code: `${systemFilter.code} ${systemFilter.name}` })}{' '}
                    <Link href={`/admin/shipbuilding/projects/${project.id}/spools`} className="underline">{__('Show all')}</Link>
                </p>
            )}
            <ResourceTable
                endpoint={endpoint}
                title={__('Pipe spools')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }, { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` }]}
                onCreate={drawer.create}
                createLabel={__('New spool')}
                toolbarActions={<Link href="/admin/shipbuilding/spool-station" className="text-[13px] underline text-om-muted">{__('Spool station')}</Link>}
                columns={columns}
                actions={(r) => [
                    ...(r.next ? [{
                        label: r.next === 'installed' ? __('Install in planned zone') : __('Next: :status', { status: __(SPOOL_STATUS_LABELS[r.next] ?? r.next).toLowerCase() }),
                        icon: 'arrow-right', onClick: () => router.post(`/admin/shipbuilding/spools/${r.id}/advance`, {}, { preserveScroll: true }),
                    }] : []),
                    ...(r.unit_code ? [{ label: __('Weld map'), icon: 'flame', href: `/admin/shipbuilding/hull-units/${r.hull_unit_id}/welds` }] : []),
                    { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
                    { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete spool :spool?', { spool: r.spool_no }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/spools/${r.id}`, { preserveScroll: true }) },
                ]}
                bodyMaxHeight="none"
                emptyText={__('No spools yet. Import the spool list under Admin → Import, or add them here.')}
            />
            <ResourceFormDrawer {...drawer.props} action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/spools' : `/admin/shipbuilding/projects/${project.id}/spools`} fields={fields} initial={initial} title={{ create: __('New spool'), edit: __('Edit spool') }} />
        </>
    );
}

ProjectSpools.layout = (page) => <AppLayout>{page}</AppLayout>;
