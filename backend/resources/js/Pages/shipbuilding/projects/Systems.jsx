import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import TreeTable from '../../../components/shipbuilding/TreeTable';
import useConfirm from '../../../components/useConfirm';
import { DISCIPLINE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

/** The project's systems (SFI) and subsystems, with how far their equipment is installed. */
export default function ProjectSystems() {
    const { project, rows = [], disciplines = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const { confirm, dialog } = useConfirm();

    const fields = [
        { name: 'code', label: 'Code (SFI)', required: true, help: 'e.g. 721' },
        { name: 'name', label: 'Name', required: true },
        { name: 'discipline', label: 'Discipline', type: 'select', required: true, options: disciplines.map((d) => ({ value: d, label: DISCIPLINE_LABELS[d] ?? d })) },
        { name: 'parent_id', label: 'Part of', type: 'select', options: [{ value: '', label: '— Top level —' }, ...rows.map((s) => ({ value: s.id, label: `${'  '.repeat(s.depth)}${s.code} — ${s.name}` }))] },
        { name: 'commissioning_order', label: 'Commissioning order', type: 'number', min: 1, step: 1 },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Systems')}`} />
            <ProjectHeader project={project} active="systems" actions={<Button leftIcon={<Icon name="plus" size={14} />} onClick={drawer.create}>{__('New system')}</Button>} />
            <TreeTable
                rows={rows}
                empty={__('No systems yet. Add them here or import them under Admin → Import.')}
                codeCell={(r) => <Link href={`/admin/shipbuilding/systems/${r.id}`} className="font-mono text-om-ink underline">{r.code}</Link>}
                columns={[
                    { key: 'name', label: __('Name') },
                    { key: 'discipline', label: __('Discipline'), render: (r) => __(DISCIPLINE_LABELS[r.discipline] ?? r.discipline) },
                    { key: 'commissioning_order', label: __('Commissioning'), align: 'right' },
                    { key: 'equipment', label: __('Equipment installed'), align: 'right', render: (r) => (r.equipment ? `${r.equipment_installed} / ${r.equipment}` : '—') },
                ]}
                onEdit={(r) => drawer.edit(r)}
                onDelete={(r) => confirm({ title: __('Delete system :code?', { code: r.code }), body: __('Subsystems are deleted with it.'), confirmLabel: __('Delete') }, () => router.delete(`/admin/shipbuilding/systems/${r.id}`, { preserveScroll: true }))}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/systems' : `/admin/shipbuilding/projects/${project.id}/systems`}
                fields={fields}
                initial={(r) => ({ code: str(r?.code), name: str(r?.name), discipline: str(r?.discipline ?? 'machinery'), parent_id: str(r?.parent_id), commissioning_order: str(r?.commissioning_order) })}
                title={{ create: __('New system'), edit: __('Edit system') }}
            />
            {dialog}
        </>
    );
}

ProjectSystems.layout = (page) => <AppLayout>{page}</AppLayout>;
