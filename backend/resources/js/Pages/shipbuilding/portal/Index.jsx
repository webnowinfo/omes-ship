import { Head, Link, usePage } from '@inertiajs/react';
import PortalLayout from '../../../components/shipbuilding/PortalLayout';
import { PARTY_LABELS } from '../../../components/shipbuilding/InspectionList';
import { __ } from '../../../lib/i18n';

/** The projects a surveyor or owner representative is a member of. */
export default function PortalIndex() {
    const { projects = [] } = usePage().props;

    return (
        <>
            <Head title={__('Inspection portal')} />
            <h1 className="text-[22px] font-semibold text-om-ink mb-4">{__('Your projects')}</h1>
            {projects.length === 0 && <p className="text-[13px] text-om-muted">{__('You are not a member of any project yet. The yard adds you to a project when its inspections start.')}</p>}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                {projects.map((p) => (
                    <Link key={p.id} href={`/shipbuilding-portal/projects/${p.id}`} className="block bg-om-card border border-om-line rounded-om p-4 hover:border-om-ink">
                        <div className="text-[17px] font-semibold text-om-ink">{p.code} <span className="font-normal text-om-muted">· {p.name}</span></div>
                        <div className="text-[13px] text-om-muted">{p.vessel ?? '—'} · {__(PARTY_LABELS[p.party] ?? p.party)}</div>
                        <div className={`mt-2 text-[13px] ${p.open ? 'text-om-pending font-medium' : 'text-om-faint'}`}>{__(':n inspections waiting for your signature', { n: p.open })}</div>
                    </Link>
                ))}
            </div>
        </>
    );
}

PortalIndex.layout = (page) => <PortalLayout>{page}</PortalLayout>;
