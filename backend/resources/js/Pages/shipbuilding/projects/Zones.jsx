import { Head, router, usePage } from '@inertiajs/react';
import { Button, Icon } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import TreeTable from '../../../components/shipbuilding/TreeTable';
import useConfirm from '../../../components/useConfirm';
import { __ } from '../../../lib/i18n';

const KIND_LABELS = { zone: 'Zone', compartment: 'Compartment', room: 'Room', tank: 'Tank', void: 'Void' };
const str = (v) => (v === null || v === undefined ? '' : String(v));

/** The project's spatial breakdown for outfitting, and the hull units each zone spans. */
export default function ProjectZones() {
    const { project, rows = [], kinds = [], units = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const { confirm, dialog } = useConfirm();

    const fields = [
        { name: 'code', label: 'Code', required: true, help: 'e.g. ER, ER-FL2, ACC-D3-012' },
        { name: 'name', label: 'Name' },
        { name: 'kind', label: 'Kind', type: 'select', required: true, options: kinds.map((k) => ({ value: k, label: KIND_LABELS[k] ?? k })) },
        { name: 'parent_id', label: 'Inside', type: 'select', options: [{ value: '', label: '— Top level —' }, ...rows.map((z) => ({ value: z.id, label: `${'  '.repeat(z.depth)}${z.code}${z.name ? ` — ${z.name}` : ''}` }))] },
        { name: 'deck', label: 'Deck' },
        { name: 'frame_from', label: 'Frame from' },
        { name: 'frame_to', label: 'Frame to' },
        { name: 'hull_unit_ids', label: 'Hull units it spans', type: 'checkbox-group', options: units.map((u) => ({ value: u.id, label: u.code })) },
    ];

    return (
        <>
            <Head title={`${project.code} · ${__('Zones')}`} />
            <ProjectHeader project={project} active="zones" actions={<Button leftIcon={<Icon name="plus" size={14} />} onClick={drawer.create}>{__('New zone')}</Button>} />
            <TreeTable
                rows={rows}
                empty={__('No zones yet. Add them here or import them under Admin → Import.')}
                columns={[
                    { key: 'name', label: __('Name') },
                    { key: 'kind', label: __('Kind'), render: (r) => __(KIND_LABELS[r.kind] ?? r.kind) },
                    { key: 'deck', label: __('Deck') },
                    { key: 'frames', label: __('Frames'), render: (r) => (r.frame_from || r.frame_to ? `${r.frame_from ?? '?'}–${r.frame_to ?? '?'}` : '—') },
                    { key: 'hull_units', label: __('Hull units'), render: (r) => (r.hull_units.length ? <span className="font-mono">{r.hull_units.join(', ')}</span> : '—') },
                    { key: 'equipment', label: __('Equipment'), align: 'right' },
                ]}
                onEdit={(r) => drawer.edit(r)}
                onDelete={(r) => confirm({ title: __('Delete zone :code?', { code: r.code }), body: __('Zones inside it are deleted with it.'), confirmLabel: __('Delete') }, () => router.delete(`/admin/shipbuilding/zones/${r.id}`, { preserveScroll: true }))}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/zones' : `/admin/shipbuilding/projects/${project.id}/zones`}
                fields={fields}
                initial={(r) => ({
                    code: str(r?.code), name: str(r?.name), kind: str(r?.kind ?? 'zone'), parent_id: str(r?.parent_id), deck: str(r?.deck),
                    frame_from: str(r?.frame_from), frame_to: str(r?.frame_to), hull_unit_ids: r?.hull_unit_ids ?? [],
                })}
                title={{ create: __('New zone'), edit: __('Edit zone') }}
            />
            {dialog}
        </>
    );
}

ProjectZones.layout = (page) => <AppLayout>{page}</AppLayout>;
