import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '../../../layouts/AppLayout';
import ResourceTable from '../../../components/ResourceTable';
import ResourceFormDrawer, { useResourceDrawer } from '../../../components/ResourceFormDrawer';
import { __ } from '../../../lib/i18n';

export const FORM_LABELS = { plate: 'Plate', profile: 'Profile', pipe: 'Pipe', bar: 'Bar' };
const str = (v) => (v === null || v === undefined ? '' : String(v));

/**
 * Which stock materials are steel, and what their lots need: grade, form,
 * thickness, standard size, and the EN 10204 certificate required before a
 * lot may be released.
 */
export default function SteelGrades() {
    const { specs = [], materials = [], forms = [], certificates = [] } = usePage().props;
    const drawer = useResourceDrawer();

    const fields = (mode) => [
        ...(mode === 'create'
            ? [{ name: 'material_id', label: 'Material', type: 'select', required: true, options: materials.map((m) => ({ value: m.id, label: `${m.code} — ${m.name}` })) }]
            : []),
        { name: 'form', label: 'Form', type: 'select', required: true, options: forms.map((f) => ({ value: f, label: FORM_LABELS[f] ?? f })) },
        { name: 'grade', label: 'Grade', required: true },
        { name: 'thickness_mm', label: 'Thickness (mm)', type: 'number', min: 0, step: 0.5 },
        { name: 'std_width_mm', label: 'Standard width (mm)', type: 'number', min: 0, step: 1 },
        { name: 'std_length_mm', label: 'Standard length (mm)', type: 'number', min: 0, step: 1 },
        { name: 'profile_designation', label: 'Profile designation (e.g. HP 200x10)' },
        { name: 'required_certificate', label: 'Certificate required before release (EN 10204)', type: 'select', options: [{ value: '', label: '— None —' }, ...certificates.map((c) => ({ value: c, label: c }))] },
    ];

    const initial = (r) => ({
        material_id: str(r?.material_id), form: r?.form ?? 'plate', grade: str(r?.grade), thickness_mm: str(r?.thickness_mm),
        std_width_mm: str(r?.std_width_mm), std_length_mm: str(r?.std_length_mm), profile_designation: str(r?.profile_designation),
        required_certificate: str(r?.required_certificate),
    });

    const columns = [
        { key: 'material_code', label: __('Material'), className: 'font-mono text-om-ink' },
        { key: 'material_name', label: __('Name') },
        { key: 'form', label: __('Form'), value: (r) => __(FORM_LABELS[r.form] ?? r.form) },
        { key: 'grade', label: __('Grade'), className: 'font-medium text-om-ink' },
        { key: 'thickness_mm', label: __('t (mm)'), render: (r) => r.thickness_mm ?? '—' },
        { key: 'size', label: __('Standard size'), filter: false, sortable: false, value: (r) => (r.std_width_mm ? `${Number(r.std_width_mm)} × ${Number(r.std_length_mm ?? 0)}` : r.profile_designation ?? '—') },
        { key: 'required_certificate', label: __('Certificate required'), render: (r) => r.required_certificate ?? __('none') },
        { key: 'lot_count', label: __('Lots') },
    ];

    const actions = (r) => [
        { label: __('Edit'), icon: 'edit', onClick: () => drawer.edit(r) },
        {
            label: __('Remove'),
            icon: 'delete',
            variant: 'danger',
            confirm: { title: __('Remove the steel specification of :code?', { code: r.material_code }), body: __('The material and its lots stay; its lots stop being treated as steel.'), confirmLabel: __('Remove') },
            onClick: () => router.delete(`/admin/shipbuilding/steel-grades/${r.id}`, { preserveScroll: true }),
        },
    ];

    return (
        <>
            <Head title={__('Steel grades')} />
            <ResourceTable
                rows={specs}
                title={__('Steel grades')}
                breadcrumbs={[{ label: 'Shipbuilding', href: '/admin/shipbuilding' }]}
                subtitle={<span className="text-[12.5px] text-om-muted">{__('A lot of a grade that requires a certificate cannot be released without its heat number and that certificate.')}</span>}
                onCreate={drawer.create}
                createLabel={__('New steel specification')}
                columns={columns}
                actions={actions}
                orderBy="grade"
                emptyText={__('No steel specifications yet. Mark the plate, profile and pipe materials that are steel.')}
            />
            <ResourceFormDrawer
                {...drawer.props}
                action="/admin/shipbuilding/steel-grades"
                fields={fields}
                initial={initial}
                title={{ create: __('New steel specification'), edit: __('Edit steel specification') }}
            />
        </>
    );
}

SteelGrades.layout = (page) => <AppLayout>{page}</AppLayout>;
