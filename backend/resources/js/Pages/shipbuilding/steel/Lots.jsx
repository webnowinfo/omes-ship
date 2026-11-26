import { useRef } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

const STATUS_LABELS = { received: 'Received', quarantine: 'Quarantine', released: 'Released', consumed: 'Consumed', rejected: 'Rejected' };
const str = (v) => (v === null || v === undefined ? '' : String(v));

function csrf() {
    return document.querySelector('meta[name=csrf-token]')?.content ?? '';
}

/**
 * Every received plate and profile with its heat number and mill certificate.
 * Search finds a heat number; "Ready to release" says whether the lot meets
 * its grade's certificate requirement — the rule that blocks release otherwise.
 */
export default function SteelLots() {
    const { certificates = [], statuses = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const toast = useToast();
    const fileInput = useRef(null);
    const uploadFor = useRef(null);

    const fields = [
        { name: 'heat_no', label: 'Heat number' },
        { name: 'certificate_type', label: 'Certificate type (EN 10204)', type: 'select', options: [{ value: '', label: '—' }, ...certificates.map((c) => ({ value: c, label: c }))] },
        { name: 'certificate_no', label: 'Certificate no.' },
        { name: 'class_stamp', label: 'Class stamp' },
        { name: 'plate_no', label: 'Plate no.' },
        { name: 'actual_thickness_mm', label: 'Measured thickness (mm)', type: 'number', min: 0, step: 0.01 },
        { name: 'actual_width_mm', label: 'Measured width (mm)', type: 'number', min: 0, step: 1 },
        { name: 'actual_length_mm', label: 'Measured length (mm)', type: 'number', min: 0, step: 1 },
    ];

    const initial = (r) => Object.fromEntries(fields.map((f) => [f.name, str(r?.[f.name])]));

    const upload = async (event) => {
        const file = event.target.files?.[0];
        const row = uploadFor.current;
        if (!file || !row) return;
        const body = new FormData();
        body.append('file', file);
        const response = await fetch(`/admin/shipbuilding/steel-lots/${row.id}/certificate`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
        });
        const json = await response.json().catch(() => ({}));
        if (response.ok) {
            toast({ severity: 'success', title: __('Certificate uploaded.') });
            router.reload({ only: ['certificates'] }); // the list refreshes on every completed visit
        } else {
            toast({ severity: 'error', title: json.errors?.file?.[0] ?? json.message ?? __('The certificate could not be uploaded.') });
        }
    };

    const columns = [
        { key: 'lot_number', label: __('Lot'), className: 'font-mono text-om-ink' },
        { key: 'material_code', label: __('Material'), className: 'font-mono' },
        { key: 'grade', label: __('Grade') },
        { key: 'thickness_mm', label: __('t (mm)'), filter: 'number', render: (r) => r.thickness_mm ?? '—' },
        { key: 'heat_no', label: __('Heat'), className: 'font-mono', render: (r) => r.heat_no ?? <span className="text-om-faint">—</span> },
        { key: 'certificate_type', label: __('Certificate'), filter: 'select', options: certificates.map((c) => ({ value: c, label: c })), render: (r) => (r.certificate_type ? `${r.certificate_type}${r.certificate_no ? ` · ${r.certificate_no}` : ''}` : '—') },
        { key: 'class_stamp', label: __('Class stamp'), render: (r) => r.class_stamp ?? '—' },
        { key: 'plate_no', label: __('Plate'), render: (r) => r.plate_no ?? '—' },
        {
            key: 'scan',
            label: __('Scan'),
            filter: false,
            sortable: false,
            render: (r) => (r.has_certificate ? <a className="text-om-ink underline" href={`/admin/shipbuilding/steel-lots/${r.id}/certificate`}>{__('Download')}</a> : '—'),
        },
        { key: 'status', label: __('Lot status'), filter: 'select', options: statuses.map((s) => ({ value: s, label: STATUS_LABELS[s] ?? s })), render: (r) => <span title={r.hold_reason ?? ''}>{__(STATUS_LABELS[r.status] ?? r.status)}</span> },
        {
            key: 'release_ready',
            label: __('Ready to release'),
            filter: false,
            sortable: false,
            render: (r) => (r.release_ready
                ? <span className="text-om-running">✓ {__('Yes')}</span>
                : <span className="text-om-blocked" title={__('Needs heat number and a :cert certificate', { cert: r.required_certificate })}>✕ {__('Needs :cert', { cert: r.required_certificate })}</span>),
        },
    ];

    const actions = (r) => [
        { label: __('Edit steel details'), icon: 'edit', onClick: () => drawer.edit(r) },
        { label: r.has_certificate ? __('Replace scan') : __('Upload scan'), icon: 'document', onClick: () => { uploadFor.current = r; fileInput.current.value = ''; fileInput.current.click(); } },
        { label: __('Open the lot'), icon: 'open', href: `/admin/material-lots/${r.id}/edit` },
    ];

    return (
        <>
            <Head title={__('Steel lots')} />
            <ResourceTable
                endpoint="/admin/shipbuilding/steel-lots/rows"
                title={__('Steel lots')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('Search by heat number to find every plate of a heat.')}</span>}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No steel lots. Lots appear here once their material has a steel specification.')}
            />
            <input ref={fileInput} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" className="hidden" onChange={upload} />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/steel-lots"
                fields={fields}
                initial={initial}
                title={{ create: '', edit: __('Steel details of :lot', { lot: drawer.props.record?.lot_number ?? '' }) }}
            />
        </>
    );
}

SteelLots.layout = (page) => <AppLayout>{page}</AppLayout>;
