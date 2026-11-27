import { Head, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { TEST_STAGE_LABELS } from '../../../components/shipbuilding/labels';
import { __ } from '../../../lib/i18n';

const str = (v) => (v === null || v === undefined ? '' : String(v));

export function procedureFields(stages, itpItems) {
    return [
        { name: 'code', label: 'Code', required: true, help: 'e.g. HAT-721' },
        { name: 'revision', label: 'Revision', required: true },
        { name: 'title', label: 'Title', required: true, help: 'e.g. Fuel oil transfer system — harbour acceptance test' },
        { name: 'stage', label: 'Stage', type: 'select', required: true, options: stages.map((s) => ({ value: s, label: TEST_STAGE_LABELS[s] ?? s })) },
        { name: 'system_kind', label: 'For systems named like', help: 'e.g. Fuel oil transfer — the procedure is suggested for systems whose name contains it' },
        {
            name: 'itp_item_id', label: 'Witnessed through ITP item', type: 'select',
            options: [{ value: '', label: '— No witnesses —' }, ...itpItems.map((i) => ({ value: i.id, label: i.label }))],
            help: 'Its parties are called to the test as an inspection, with its notice period',
        },
        { name: 'notes', label: 'Notes', type: 'textarea' },
        { name: 'is_active', label: 'Active', type: 'checkbox' },
    ];
}

export const procedureInitial = (r) => ({
    code: str(r?.code), revision: str(r?.revision ?? 'A'), title: str(r?.title), stage: str(r?.stage ?? 'harbour_test'),
    system_kind: str(r?.system_kind), itp_item_id: str(r?.itp_item_id), notes: str(r?.notes), is_active: r?.is_active ?? true,
});

/** Commissioning test procedures: what each test checks and who witnesses it. */
export default function TestProcedures() {
    const { rows = [], stages = [], itpItems = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const columns = [
        { key: 'code', label: __('Code'), className: 'font-mono text-om-ink' },
        { key: 'revision', label: __('Rev.') },
        { key: 'title', label: __('Title') },
        { key: 'stage', label: __('Stage'), render: (r) => __(TEST_STAGE_LABELS[r.stage] ?? r.stage) },
        { key: 'system_kind', label: __('For systems'), render: (r) => r.system_kind ?? '—' },
        { key: 'items_count', label: __('Items'), filter: false },
        { key: 'witnesses', label: __('Witnesses'), render: (r) => r.witnesses ?? '—' },
        { key: 'tests', label: __('Tests'), filter: false },
        { key: 'is_active', label: __('Active'), render: (r) => (r.is_active ? __('Yes') : <span className="text-om-faint">{__('Retired')}</span>) },
    ];

    return (
        <>
            <Head title={__('Test procedures')} />
            <ResourceTable
                rows={rows}
                title={__('Test procedures')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                detailHref={(r) => `/admin/shipbuilding/test-procedures/${r.id}`}
                onCreate={drawer.create}
                createLabel={__('New procedure')}
                columns={columns}
                emptyText={__('No test procedures yet.')}
            />
            <ResourceFormDrawer {...drawer.props} action="/admin/shipbuilding/test-procedures" fields={procedureFields(stages, itpItems)} initial={procedureInitial} title={{ create: __('New test procedure'), edit: __('Edit test procedure') }} />
        </>
    );
}

TestProcedures.layout = (page) => <AppLayout>{page}</AppLayout>;
