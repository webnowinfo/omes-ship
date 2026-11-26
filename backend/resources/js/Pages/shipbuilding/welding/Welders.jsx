import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { CONTINUITY_LABELS, JOINT_TYPE_LABELS, PROCESS_LABELS, thicknessRange } from '../../../components/shipbuilding/welding';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));
const QUAL_LABELS = { valid: 'Valid', expiring: 'Expiring', expired: 'Expired', missing_document: 'Missing document' };
const CONTINUITY_TONE = { ok: 'text-om-ink', due: 'text-om-pending', overdue: 'text-om-blocked font-medium', none: 'text-om-blocked' };

function Tile({ label, value, tone = '' }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om px-4 py-3">
            <div className="text-[11.5px] uppercase tracking-wide text-om-faint">{label}</div>
            <div className={`text-[24px] font-semibold tabular-nums leading-tight ${tone || 'text-om-ink'}`}>{value}</div>
        </div>
    );
}

/**
 * Every welding qualification: what it covers, until when, whether its
 * six-monthly continuity is confirmed (ISO 9606-1 §9.2), and which approved
 * WPS the welder may weld to today.
 */
export default function Welders() {
    const { rows = [], summary, processes = [], jointTypes = [], positions = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = [
        { name: 'standard', label: 'Standard', required: true, help: 'e.g. ISO 9606-1' },
        { name: 'process', label: 'Process (ISO 4063)', type: 'select', required: true, options: processes.map((p) => ({ value: p, label: `${p} ${PROCESS_LABELS[p] ?? ''}` })) },
        { name: 'joint_type', label: 'Joint type', type: 'select', required: true, options: jointTypes.map((j) => ({ value: j, label: __(JOINT_TYPE_LABELS[j] ?? j) })) },
        { name: 'material_group', label: 'Material group (ISO/TR 15608)', required: true },
        { name: 'thickness_min_mm', label: 'Thickness from (mm)', type: 'number', required: true, min: 0, step: 0.5 },
        { name: 'thickness_max_mm', label: 'Thickness to (mm)', type: 'number', required: true, min: 0, step: 0.5 },
        { name: 'outside_diameter_min_mm', label: 'Pipe outside diameter from (mm)', type: 'number', min: 0, step: 1, help: 'Only for pipe qualifications' },
        { name: 'positions', label: 'Positions (ISO 6947)', type: 'checkbox-group', required: true, options: positions.map((p) => ({ value: p, label: p })) },
    ];

    const initial = (r) => ({
        standard: str(r?.scope?.standard ?? 'ISO 9606-1'), process: str(r?.scope?.process ?? (r?.type_name?.match(/\((\d{3})\)/)?.[1] ?? '135')),
        joint_type: str(r?.scope?.joint_type ?? 'BW'), material_group: str(r?.scope?.material_group ?? '1.2'),
        thickness_min_mm: str(r?.scope?.thickness_min_mm), thickness_max_mm: str(r?.scope?.thickness_max_mm),
        outside_diameter_min_mm: str(r?.scope?.outside_diameter_min_mm), positions: r?.scope?.positions ?? [],
    });

    const columns = [
        { key: 'worker_name', label: __('Welder'), render: (r) => <span><span className="text-om-ink">{r.worker_name}</span> <span className="font-mono text-[12px] text-om-faint">{r.worker_code}</span>{r.contractor && <div className="text-[12px] text-om-muted">{r.contractor}</div>}</span> },
        { key: 'certificate_no', label: __('Certificate'), render: (r) => <span><span className="font-mono">{r.certificate_no ?? '—'}</span><div className="text-[12px] text-om-muted">{r.type_name}</div></span> },
        {
            key: 'qualification_status',
            label: __('Expires'),
            filter: 'select',
            options: Object.entries(QUAL_LABELS).map(([value, label]) => ({ value, label })),
            render: (r) => <span>{r.expires_at ?? '—'}<div className={`text-[12px] ${r.qualification_status === 'valid' ? 'text-om-muted' : 'text-om-pending'}`}>{__(QUAL_LABELS[r.qualification_status] ?? r.qualification_status)}</div></span>,
        },
        {
            key: 'scope',
            label: __('Scope'),
            filter: false,
            sortable: false,
            value: (r) => (r.scope ? `${r.scope.process} ${r.scope.joint_type} ${r.scope.material_group} ${(r.scope.positions ?? []).join(' ')}` : ''),
            render: (r) => (r.scope
                ? <span className="text-[12.5px]">{r.scope.process} {r.scope.joint_type} · {__('group')} {r.scope.material_group} · {thicknessRange(r.scope.thickness_min_mm, r.scope.thickness_max_mm)}<div className="text-om-muted">{(r.scope.positions ?? []).join(', ')}</div></span>
                : <span className="text-om-blocked text-[12.5px]">{__('Not recorded')}</span>),
        },
        {
            key: 'continuity_status',
            label: __('Continuity'),
            filter: 'select',
            options: Object.entries(CONTINUITY_LABELS).map(([value, label]) => ({ value, label })),
            render: (r) => (
                <span className={`text-[12.5px] ${CONTINUITY_TONE[r.continuity_status]}`}>
                    {__(CONTINUITY_LABELS[r.continuity_status] ?? r.continuity_status)}
                    {r.continuity_due_on && <div className="text-om-muted">{__('until :date', { date: r.continuity_due_on })}</div>}
                </span>
            ),
        },
        {
            key: 'can_weld',
            label: __('May weld'),
            filter: 'select',
            options: [{ value: 'true', label: 'Yes' }, { value: 'false', label: 'No' }],
            value: (r) => String(r.can_weld),
            render: (r) => (r.can_weld
                ? <span className="text-[12.5px]">{__('Yes')}{r.wps.length > 0 ? <div className="text-om-muted font-mono">{r.wps.join(', ')}</div> : <div className="text-om-faint">{__('No approved WPS in scope')}</div>}</span>
                : <ul className="text-[12.5px] text-om-blocked">{r.problems.map((p) => <li key={p}>{p}</li>)}</ul>),
        },
    ];

    columns.push({
        key: 'repair_rate_pct',
        label: __('Repair rate'),
        filter: 'number',
        render: (r) => (r.joints_welded === 0 ? '—' : (
            <span className={`text-[12.5px] ${r.repair_rate_pct > 5 ? 'text-om-pending font-medium' : ''}`}>
                {`${Number(r.repair_rate_pct).toLocaleString()} %`}
                <div className="text-om-muted">{__(':rejected of :joints joints', { rejected: r.joints_rejected, joints: r.joints_welded })}{r.repair_rate_length_pct !== null && ` · ${Number(r.repair_rate_length_pct).toLocaleString()} % ${__('by length')}`}</div>
            </span>
        )),
    });

    const actions = (r) => [
        ...(r.scope && r.qualification_status !== 'expired' ? [{
            label: __('Confirm continuity'),
            icon: 'check',
            confirm: { title: __('Confirm continuity of :worker today?', { worker: r.worker_name }), body: __('Confirms the welder has kept welding within this scope. Valid for six months.'), confirmLabel: __('Confirm continuity') },
            onClick: () => router.post(`/admin/shipbuilding/welders/${r.id}/continuity`, {}, { preserveScroll: true }),
        }] : []),
        { label: r.scope ? __('Edit scope') : __('Record scope'), icon: 'edit', onClick: () => drawer.edit(r) },
    ];

    return (
        <>
            <Head title={__('Welders')} />
            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                <Tile label={__('May weld today')} value={summary.can_weld} />
                <Tile label={__('Expiring in 30 days')} value={summary.expiring_30} tone={summary.expiring_30 ? 'text-om-pending' : ''} />
                <Tile label={__('Continuity due')} value={summary.continuity_due} tone={summary.continuity_due ? 'text-om-pending' : ''} />
                <Tile label={__('Continuity overdue')} value={summary.continuity_overdue} tone={summary.continuity_overdue ? 'text-om-blocked' : ''} />
            </div>
            <ResourceTable
                rows={rows}
                title={__('Welders')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('Welding qualifications come from Qualifications. A welder may weld while the certificate is in date, its scan is on file, its scope is recorded and continuity was confirmed within six months.')}</span>}
                columns={columns}
                actions={actions}
                bodyMaxHeight="none"
                emptyText={__('No welding qualifications yet. Add them under Qualifications with a qualification type of category Welding.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/welders"
                fields={fields}
                initial={initial}
                title={{ create: __('Welding scope'), edit: __('Welding scope') }}
            />
        </>
    );
}

Welders.layout = (page) => <AppLayout>{page}</AppLayout>;
