import { Head, Link, usePage } from '@inertiajs/react';
import PortalLayout from '../../../components/shipbuilding/PortalLayout';
import InspectionList, { PARTY_LABELS } from '../../../components/shipbuilding/InspectionList';
import { __ } from '../../../lib/i18n';

/** A project in the portal: its inspections (signing one's own party) and the released drawings. */
export default function PortalProject() {
    const { project, party, requests = [], drawings = [] } = usePage().props;

    return (
        <>
            <Head title={project.code} />
            <p className="text-[12.5px] text-om-faint"><Link href="/shipbuilding-portal" className="underline">{__('Your projects')}</Link></p>
            <h1 className="text-[22px] font-semibold text-om-ink">{project.code} <span className="font-normal text-om-muted">· {project.name}</span></h1>
            <p className="text-[13px] text-om-muted mb-4">{project.vessel ?? '—'} · {__('You sign for the :party.', { party: __(PARTY_LABELS[party] ?? party) })}</p>

            <h2 className="text-[15px] font-semibold text-om-ink mb-2">{__('Inspections')}</h2>
            <InspectionList requests={requests} canSign={(p) => p === party} signUrl={(r) => `/shipbuilding-portal/projects/${project.id}/inspections/${r.id}/sign`} />

            <h2 className="text-[15px] font-semibold text-om-ink mt-6 mb-2">{__('Released drawings')}</h2>
            <div className="bg-om-card border border-om-line rounded-om divide-y divide-om-line text-[13px]">
                {drawings.length === 0 && <p className="px-4 py-3 text-om-faint">{__('No released drawings.')}</p>}
                {drawings.map((d) => (
                    <div key={d.id} className="px-4 py-2 flex justify-between gap-3">
                        <span><span className="font-mono text-om-ink">{d.drawing_no}</span> rev {d.revision}{d.title && <span className="text-om-muted"> · {d.title}</span>}{d.unit && <span className="text-om-faint"> · {d.unit}</span>}</span>
                        <span className="text-om-muted">{d.released_at}{d.has_file && <> · <a href={`/shipbuilding-portal/projects/${project.id}/drawings/${d.id}`} className="underline">{__('Download')}</a></>}</span>
                    </div>
                ))}
            </div>
        </>
    );
}

PortalProject.layout = (page) => <PortalLayout>{page}</PortalLayout>;
