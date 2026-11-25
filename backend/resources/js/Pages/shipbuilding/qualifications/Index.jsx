import { useRef } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { StatusPill, useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

export const STATUS_LABELS = {
    valid: 'Valid',
    expiring: 'Expiring',
    expired: 'Expired',
    missing_document: 'Missing document',
};

const STATUS_PILL = { valid: 'running', expiring: 'pending', missing_document: 'pending', expired: 'blocked' };

function csrf() {
    return document.querySelector('meta[name=csrf-token]')?.content ?? '';
}

/**
 * Worker qualifications, page by page, filterable by derived status. Opened
 * from the workforce list as `?worker=<id>`, it starts narrowed to that worker.
 */
export default function QualificationsIndex() {
    const { workers = [], types = [], statuses = [], workerFilter = null } = usePage().props;
    const drawer = useResourceDrawer();
    const toast = useToast();
    const fileInput = useRef(null);
    const uploadFor = useRef(null);

    const filteredWorker = workerFilter ? workers.find((w) => w.id === workerFilter) : null;
    const endpoint = workerFilter
        ? `/admin/shipbuilding/qualifications/rows?filters[worker_id][eq]=${workerFilter}`
        : '/admin/shipbuilding/qualifications/rows';

    const initial = (r) => ({
        worker_id: r?.worker_id != null ? String(r.worker_id) : (workerFilter ? String(workerFilter) : ''),
        qualification_type_id: r?.qualification_type_id != null ? String(r.qualification_type_id) : '',
        certificate_no: r?.certificate_no ?? '',
        issued_by: r?.issued_by ?? '',
        issued_at: r?.issued_at ?? '',
        expires_at: r?.expires_at ?? '',
        notes: r?.notes ?? '',
    });

    const fields = [
        { name: 'worker_id', label: 'Worker', type: 'select', required: true, options: workers.map((w) => ({ value: w.id, label: `${w.code} — ${w.name}` })) },
        { name: 'qualification_type_id', label: 'Qualification', type: 'select', required: true, options: types.map((t) => ({ value: t.id, label: t.name })) },
        { name: 'certificate_no', label: 'Certificate no.' },
        { name: 'issued_by', label: 'Issued by' },
        { name: 'issued_at', label: 'Issued on', type: 'date', required: true },
        { name: 'expires_at', label: 'Expires on (blank: type default)', type: 'date' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];

    const columns = [
        { key: 'worker_name', label: __('Worker'), className: 'font-medium text-om-ink', render: (r) => <span>{r.worker_name} <span className="font-mono text-om-faint text-[11.5px]">{r.worker_code}</span></span> },
        { key: 'trade_name', label: __('Trade'), render: (r) => r.trade_name ?? '—' },
        { key: 'type_name', label: __('Qualification'), filter: 'select', options: types.map((t) => ({ value: t.name, label: t.name })) },
        { key: 'certificate_no', label: __('Certificate no.'), className: 'font-mono', render: (r) => r.certificate_no ?? '—' },
        { key: 'issued_by', label: __('Issued by'), render: (r) => r.issued_by ?? '—' },
        { key: 'issued_at', label: __('Issued on'), filter: 'date' },
        { key: 'expires_at', label: __('Expires on'), filter: 'date', render: (r) => r.expires_at ?? __('No expiry') },
        {
            key: 'status',
            label: __('Status'),
            sortable: false,
            filter: 'select',
            options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })),
            render: (r) => <StatusPill status={STATUS_PILL[r.status]} pulse={false} label={__(STATUS_LABELS[r.status] ?? r.status)} />,
        },
        {
            key: 'has_certificate',
            label: __('Scan'),
            sortable: false,
            filter: 'select',
            options: [{ value: 'true', label: 'On file' }, { value: 'false', label: 'Missing' }],
            render: (r) => (r.has_certificate
                ? <a href={`/admin/shipbuilding/qualifications/${r.id}/certificate`} className="text-om-ink underline" title={r.certificate_name}>{__('Download')}</a>
                : <span className="text-om-faint">—</span>),
        },
    ];

    const pickFile = (row) => {
        uploadFor.current = row;
        fileInput.current.value = '';
        fileInput.current.click();
    };

    // Stays on the page (the list refreshes itself), so a toast — not a flash.
    const upload = async (event) => {
        const file = event.target.files?.[0];
        const row = uploadFor.current;
        if (!file || !row) return;

        const body = new FormData();
        body.append('file', file);
        const response = await fetch(`/admin/shipbuilding/qualifications/${row.id}/certificate`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
        });
        const json = await response.json().catch(() => ({}));

        if (response.ok) {
            toast({ severity: 'success', title: __('Certificate uploaded.') });
            // A no-op partial visit: the server table refreshes on every completed visit.
            router.reload({ only: ['workerFilter'] });
        } else {
            toast({ severity: 'error', title: json.errors?.file?.[0] ?? json.message ?? __('The certificate could not be uploaded.') });
        }
    };

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        { label: r.has_certificate ? __('Replace scan') : __('Upload scan'), icon: 'document', onClick: () => pickFile(r) },
        {
            label: __('Delete'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Delete this qualification of :name?', { name: r.worker_name }), confirmLabel: __('Delete') },
            onClick: () => router.delete(`/admin/shipbuilding/qualifications/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Qualifications')} />
            <ResourceTable
                endpoint={endpoint}
                title={__('Qualifications')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={filteredWorker && (
                    <span className="text-[12.5px] text-om-muted">
                        {__('Showing :name only.', { name: filteredWorker.name })}{' '}
                        <Link href="/admin/shipbuilding/qualifications" className="text-om-ink underline">{__('Show everyone')}</Link>
                    </span>
                )}
                onCreate={drawer.create}
                createLabel={__('Record qualification')}
                columns={columns}
                actions={actions}
                emptyText={__('No qualifications recorded yet.')}
            />
            <input ref={fileInput} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" className="hidden" onChange={upload} />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/qualifications"
                fields={fields}
                initial={initial}
                title={{ create: __('Record qualification'), edit: __('Edit qualification') }}
            />
        </>
    );
}

QualificationsIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
