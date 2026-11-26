import { useRef } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { StatusPill, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { __ } from '../../../lib/i18n';

const STATUS_LABELS = { draft: 'Draft', released: 'Released', superseded: 'Superseded' };
const STATUS_PILL = { draft: 'pending', released: 'done', superseded: 'blocked' };
const str = (v) => (v === null || v === undefined ? '' : String(v));
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content ?? '';

/**
 * The project's drawing register. Releasing a revision supersedes the one
 * before it and flags the parts still on an older revision; parts already
 * cut raise a blocking issue on their unit's open work package.
 */
export default function ProjectDrawings() {
    const { project, units = [], statuses = [], flaggedParts = 0 } = usePage().props;
    const drawer = useResourceDrawer();
    const toast = useToast();
    const fileInput = useRef(null);
    const uploadFor = useRef(null);

    const pickFile = (row) => { uploadFor.current = row; fileInput.current?.click(); };
    const upload = async (event) => {
        const file = event.target.files?.[0];
        const row = uploadFor.current;
        event.target.value = '';
        if (!file || !row) return;
        const body = new FormData();
        body.append('file', file);
        const response = await fetch(`/admin/shipbuilding/drawings/${row.id}/file`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body,
        });
        const json = await response.json().catch(() => ({}));
        if (response.ok) {
            toast({ severity: 'success', title: json.message ?? __('Drawing file uploaded.') });
            router.reload({ preserveScroll: true });
        } else {
            toast({ severity: 'error', title: json.errors?.file?.[0] ?? json.message ?? __('The file could not be uploaded.') });
        }
    };

    const fields = [
        { name: 'drawing_no', label: 'Drawing no.', required: true },
        { name: 'revision', label: 'Revision', required: true },
        { name: 'title', label: 'Title' },
        { name: 'hull_unit_id', label: 'Hull unit', type: 'select', options: [{ value: '', label: '— Whole project —' }, ...units.map((u) => ({ value: u.id, label: `${u.code}${u.name ? ` — ${u.name}` : ''}` }))] },
    ];

    const columns = [
        { key: 'drawing_no', label: __('Drawing'), className: 'font-mono text-om-ink' },
        { key: 'revision', label: __('Rev'), className: 'font-mono' },
        { key: 'title', label: __('Title'), render: (r) => r.title ?? '—' },
        { key: 'unit_code', label: __('Unit'), className: 'font-mono', render: (r) => r.unit_code ?? '—' },
        { key: 'status', label: __('Status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })), render: (r) => <StatusPill status={STATUS_PILL[r.status]} pulse={false} label={__(STATUS_LABELS[r.status] ?? r.status)} /> },
        { key: 'released_at', label: __('Released'), filter: 'date', render: (r) => (r.released_at ? `${r.released_at}${r.released_by ? ` · ${r.released_by}` : ''}` : '—') },
        { key: 'part_count', label: __('Parts'), filter: false, sortable: false, render: (r) => (r.flagged_count > 0 ? <span>{r.part_count} <span className="text-om-pending">· {__(':n flagged', { n: r.flagged_count })}</span></span> : r.part_count) },
        { key: 'has_file', label: __('File'), filter: false, sortable: false, render: (r) => (r.has_file ? <a href={`/admin/shipbuilding/drawings/${r.id}/file`} className="underline">{__('Download')}</a> : '—') },
    ];

    const actions = (r) => (r.status !== 'draft' ? [] : [
        {
            label: __('Release'),
            icon: 'send',
            confirm: {
                title: __('Release :drawing rev :rev?', { drawing: r.drawing_no, rev: r.revision }),
                body: __('The previous revision is superseded. Parts of this drawing on another revision are flagged, and parts already cut raise a blocking issue on their unit\'s work package.'),
                confirmLabel: __('Release'),
            },
            onClick: () => router.post(`/admin/shipbuilding/drawings/${r.id}/release`, {}, { preserveScroll: true }),
        },
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        { label: r.has_file ? __('Replace file') : __('Upload file'), icon: 'upload', onClick: () => pickFile(r) },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete drawing :drawing rev :rev?', { drawing: r.drawing_no, rev: r.revision }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/drawings/${r.id}`, { preserveScroll: true }),
        },
    ]);

    return (
        <>
            <Head title={`${project.code} · ${__('Drawings')}`} />
            <ProjectHeader project={project} active="drawings" />
            <input ref={fileInput} type="file" className="hidden" accept=".pdf,.png,.jpg,.jpeg,.tif,.tiff,.dwg,.dxf" onChange={upload} />
            <ResourceTable
                endpoint={`/admin/shipbuilding/projects/${project.id}/drawings/rows`}
                title={__('Drawings')}
                breadcrumbs={[
                    { label: 'Shipbuilding', href: '/admin/shipbuilding' },
                    { label: 'Projects', href: '/admin/shipbuilding/projects' },
                    { label: project.code, href: `/admin/shipbuilding/projects/${project.id}` },
                ]}
                subtitle={flaggedParts > 0 && (
                    <span className="text-[12.5px] text-om-pending">
                        {__(':n parts are on an older drawing revision.', { n: flaggedParts })}{' '}
                        <Link href={`/admin/shipbuilding/projects/${project.id}/parts?flagged=1`} className="underline">{__('Review them')}</Link>
                    </span>
                )}
                onCreate={drawer.create}
                createLabel={__('New revision')}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No drawings yet. Add each revision as it is issued, then release it.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action={drawer.props.mode === 'edit' ? '/admin/shipbuilding/drawings' : `/admin/shipbuilding/projects/${project.id}/drawings`}
                fields={fields}
                initial={(r) => ({ drawing_no: str(r?.drawing_no), revision: str(r?.revision), title: str(r?.title), hull_unit_id: str(r?.hull_unit_id) })}
                title={{ create: __('New revision'), edit: __('Edit revision') }}
            />
        </>
    );
}

ProjectDrawings.layout = (page) => <AppLayout>{page}</AppLayout>;
