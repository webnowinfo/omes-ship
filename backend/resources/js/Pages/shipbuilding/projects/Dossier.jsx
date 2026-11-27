import { Head, Link, usePage } from '@inertiajs/react';
import { InlineAlert } from '@openmes/ui';
import AppLayout from '../../../layouts/AppLayout';
import ProjectHeader from '../../../components/shipbuilding/ProjectHeader';
import { __ } from '../../../lib/i18n';

/**
 * The delivery dossier (docs/shipbuilding §7.2): each section's completeness,
 * what still blocks delivery, and the ZIP with its index PDF.
 */
export default function ProjectDossier() {
    const { project, sections = [], problems = [], delivery } = usePage().props;
    const complete = sections.filter((s) => s.gaps.length === 0).length;

    return (
        <>
            <Head title={`${project.code} · ${__('Delivery dossier')}`} />
            <ProjectHeader project={project} active="dossier" />
            <div className="max-w-4xl space-y-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 className="text-[19px] font-semibold text-om-ink">{__('Delivery dossier')}</h2>
                        <p className="text-[13px] text-om-muted">
                            {__(':n of :total sections complete', { n: complete, total: sections.length })}
                            {delivery && ` · ${__('Delivery')}: ${delivery.actual_date ? __('delivered :date', { date: delivery.actual_date }) : (delivery.forecast_date ?? delivery.planned_date ?? '—')}`}
                        </p>
                    </div>
                    <a href={`/admin/shipbuilding/projects/${project.id}/dossier/download`} className="inline-flex items-center rounded-om bg-om-ink text-om-on-ink px-4 py-2.5 text-[13px] font-medium hover:bg-om-ink-hover">{__('Download dossier (ZIP)')}</a>
                </div>

                {problems.length === 0
                    ? <InlineAlert severity="success" title={__('Ready for delivery: every system handed over, no open A or B punch items.')} />
                    : (
                        <InlineAlert severity="warning" title={__('Not ready for delivery yet')}>
                            <ul className="list-disc pl-5">{problems.map((p) => <li key={p}>{p}</li>)}</ul>
                            <p className="mt-1">{__('The delivery milestone\'s actual date can only be set once these are cleared.')} <Link href={`/admin/shipbuilding/projects/${project.id}/commissioning`} className="underline">{__('Commissioning board')}</Link></p>
                        </InlineAlert>
                    )}

                <section className="bg-om-card border border-om-line rounded-om divide-y divide-om-line">
                    {sections.map((s) => (
                        <div key={s.key} className="px-4 py-3 flex flex-wrap justify-between gap-3 text-[13px]">
                            <div>
                                <div className="text-[14px] font-medium text-om-ink">{__(s.title)}</div>
                                <div className="text-om-muted">{__(':n entries', { n: s.count })}</div>
                            </div>
                            <div className="text-right">
                                {s.gaps.length === 0
                                    ? <span className="text-om-done font-medium">✓ {__('Complete')}</span>
                                    : <ul className="text-om-pending">{s.gaps.map((g) => <li key={g}>{g}</li>)}</ul>}
                            </div>
                        </div>
                    ))}
                </section>
                <p className="text-[12.5px] text-om-faint">{__('The ZIP holds an index PDF of all seven sections and the files behind them: steel certificates per hull unit, NDT reports and vendor documents per equipment tag.')}</p>
            </div>
        </>
    );
}

ProjectDossier.layout = (page) => <AppLayout>{page}</AppLayout>;
