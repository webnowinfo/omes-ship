import { useRef } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useToast } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { JOINT_TYPE_LABELS, PROCESS_LABELS } from '../../../components/shipbuilding/welding';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const csrf = () => document.querySelector('meta[name=csrf-token]')?.content ?? '';

/** The PQR register: the tested coupons the WPS rest on, with their reports. */
export default function PqrRegister() {
    const { rows = [], processes = [], jointTypes = [] } = usePage().props;
    const drawer = useResourceDrawer();
    const toast = useToast();
    const fileInput = useRef(null);
    const uploadFor = useRef(null);

    const upload = async (event) => {
        const file = event.target.files?.[0];
        const row = uploadFor.current;
        event.target.value = '';
        if (!file || !row) return;
        const body = new FormData();
        body.append('file', file);
        const response = await fetch(`/admin/shipbuilding/pqrs/${row.id}/report`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            body,
        });
        const json = await response.json().catch(() => ({}));
        if (response.ok) {
            toast({ severity: 'success', title: json.message ?? __('PQR report uploaded.') });
            router.reload({ preserveScroll: true });
        } else {
            toast({ severity: 'error', title: json.errors?.file?.[0] ?? json.message ?? __('The file could not be uploaded.') });
        }
    };

    const none = { value: '', label: '— None —' };
    const fields = [
        { name: 'code', label: 'PQR no.', required: true },
        { name: 'standard', label: 'Standard', required: true, help: 'e.g. ISO 15614-1 or class rules' },
        { name: 'process', label: 'Process (ISO 4063)', type: 'select', options: [none, ...processes.map((p) => ({ value: p, label: `${p} ${PROCESS_LABELS[p] ?? ''}` }))] },
        { name: 'joint_type', label: 'Joint type', type: 'select', options: [none, ...jointTypes.map((j) => ({ value: j, label: __(JOINT_TYPE_LABELS[j] ?? j) }))] },
        { name: 'material_group', label: 'Material group (ISO/TR 15608)' },
        { name: 'thickness_mm', label: 'Coupon thickness (mm)', type: 'number', min: 0, step: 0.5 },
        { name: 'tested_at', label: 'Tested on', type: 'date' },
        { name: 'witnessed_by', label: 'Witnessed by', help: 'Class society and surveyor' },
        { name: 'notes', label: 'Notes', type: 'textarea' },
    ];

    const columns = [
        { key: 'code', label: __('PQR'), className: 'font-mono text-om-ink' },
        { key: 'standard', label: __('Standard') },
        { key: 'process', label: __('Process'), render: (r) => (r.process ? `${r.process} ${PROCESS_LABELS[r.process] ?? ''}` : '—') },
        { key: 'joint_type', label: __('Joint'), render: (r) => (r.joint_type ? __(JOINT_TYPE_LABELS[r.joint_type] ?? r.joint_type) : '—') },
        { key: 'material_group', label: __('Group'), render: (r) => r.material_group ?? '—' },
        { key: 'tested_at', label: __('Tested'), filter: 'date', render: (r) => r.tested_at ?? '—' },
        { key: 'witnessed_by', label: __('Witnessed by'), render: (r) => r.witnessed_by ?? '—' },
        { key: 'wps_count', label: __('WPS'), filter: false },
        { key: 'has_report', label: __('Report'), filter: false, sortable: false, render: (r) => (r.has_report ? <a href={`/admin/shipbuilding/pqrs/${r.id}/report`} className="underline">{__('Download')}</a> : '—') },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        { label: r.has_report ? __('Replace report') : __('Upload report'), icon: 'upload', onClick: () => { uploadFor.current = r; fileInput.current?.click(); } },
        { label: __('Delete'), icon: 'delete', variant: 'danger', confirm: { title: __('Delete PQR :code?', { code: r.code }), confirmLabel: __('Delete') }, onClick: () => router.delete(`/admin/shipbuilding/pqrs/${r.id}`, { preserveScroll: true }) },
    ];

    return (
        <>
            <Head title={__('PQR register')} />
            <input ref={fileInput} type="file" className="hidden" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={upload} />
            <ResourceTable
                rows={rows}
                title={__('PQR register')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                onCreate={drawer.create}
                createLabel={__('New PQR')}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No procedure qualification records yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/pqrs"
                fields={fields}
                initial={(r) => ({
                    code: str(r?.code), standard: str(r?.standard ?? 'ISO 15614-1'), process: str(r?.process), joint_type: str(r?.joint_type), material_group: str(r?.material_group),
                    thickness_mm: str(r?.thickness_mm), tested_at: str(r?.tested_at), witnessed_by: str(r?.witnessed_by), notes: str(r?.notes),
                })}
                title={{ create: __('New PQR'), edit: __('Edit PQR') }}
            />
        </>
    );
}

PqrRegister.layout = (page) => <AppLayout>{page}</AppLayout>;
