import { Head, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable, { ActiveBadge } from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

const initial = (r) => ({
    trade_id: r?.trade_id != null ? String(r.trade_id) : '',
    contractor_company_id: r?.contractor_company_id != null ? String(r.contractor_company_id) : '',
    badge_no: r?.badge_no ?? '',
});

/** "3 valid · 1 expiring · 1 expired" — only the statuses that occur. */
function QualificationSummary({ counts }) {
    const parts = [
        ['valid', 'valid', 'text-om-running'],
        ['expiring', 'expiring', 'text-om-pending'],
        ['missing_document', 'missing document', 'text-om-pending'],
        ['expired', 'expired', 'text-om-blocked'],
    ].filter(([key]) => (counts?.[key] ?? 0) > 0);

    if (parts.length === 0) return <span className="text-om-faint">—</span>;

    return (
        <span className="text-[12.5px]">
            {parts.map(([key, label, cls], i) => (
                <span key={key} className={cls}>
                    {i > 0 && <span className="text-om-faint"> · </span>}
                    {counts[key]} {__(label)}
                </span>
            ))}
        </span>
    );
}

/**
 * The shipyard workforce: core workers with their trade, subcontractor and
 * badge, and how their qualifications stand. Served page by page.
 */
export default function WorkforceIndex() {
    const { trades = [], contractors = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const none = { value: '', label: '— None —' };
    const fields = [
        { name: 'trade_id', label: 'Trade', type: 'select', options: [none, ...trades.map((t) => ({ value: t.id, label: t.name }))] },
        { name: 'contractor_company_id', label: 'Subcontractor', type: 'select', options: [none, ...contractors.map((c) => ({ value: c.id, label: c.name }))] },
        { name: 'badge_no', label: 'Badge no.' },
    ];

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-muted' },
        { key: 'name', label: __('Name'), className: 'font-medium text-om-ink' },
        { key: 'trade_name', label: __('Trade'), render: (r) => r.trade_name ?? '—' },
        { key: 'contractor_name', label: __('Subcontractor'), render: (r) => r.contractor_name ?? __('Own staff') },
        { key: 'badge_no', label: __('Badge no.'), className: 'font-mono', render: (r) => r.badge_no ?? '—' },
        { key: 'qualifications', label: __('Qualifications'), filter: false, sortable: false, value: () => '', render: (r) => <QualificationSummary counts={r.qualifications} /> },
        {
            key: 'is_active',
            label: __('Status'),
            filter: 'select',
            options: [{ value: 'true', label: 'Active' }, { value: 'false', label: 'Inactive' }],
            render: (r) => <ActiveBadge active={r.is_active} />,
        },
    ];

    const actions = (r) => [
        { label: __('Edit profile'), icon: 'edit', onClick: () => drawer.edit(r) },
        { label: __('Qualifications'), icon: 'open', href: `/admin/shipbuilding/qualifications?worker=${r.id}` },
    ];

    return (
        <>
            <Head title={__('Workforce')} />
            <ResourceTable
                endpoint="/admin/shipbuilding/workforce/rows"
                title={__('Workforce')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-om-muted text-[12.5px]">{__('Workers are added under HR → Workers; set their shipyard trade, subcontractor and badge here.')}</span>}
                columns={columns}
                actions={actions}
                detailHref={(r) => `/admin/shipbuilding/qualifications?worker=${r.id}`}
                emptyText={__('No workers yet.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/workforce"
                fields={fields}
                initial={initial}
                title={{ create: __('Edit profile'), edit: __('Edit profile') }}
                subtitle={drawer.props.record ? `${drawer.props.record.code} — ${drawer.props.record.name}` : undefined}
            />
        </>
    );
}

WorkforceIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
