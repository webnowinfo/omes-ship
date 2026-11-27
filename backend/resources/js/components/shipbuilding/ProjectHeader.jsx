import { Link } from '@inertiajs/react';
import { StatusPill } from '@openmes/ui';
import { __ } from '../../lib/i18n';
import { STATUS_LABELS, STATUS_PILL } from '../../Pages/shipbuilding/projects/fields';

const TABS = [
    { key: 'overview', label: 'Overview', href: (id) => `/admin/shipbuilding/projects/${id}` },
    { key: 'work-packages', label: 'Work packages', href: (id) => `/admin/shipbuilding/projects/${id}/work-packages` },
    { key: 'gantt', label: 'Gantt', href: (id) => `/admin/shipbuilding/projects/${id}/gantt` },
    { key: 'hull', label: 'Hull', href: (id) => `/admin/shipbuilding/projects/${id}/hull` },
    { key: 'parts', label: 'Parts', href: (id) => `/admin/shipbuilding/projects/${id}/parts` },
    { key: 'nests', label: 'Nests', href: (id) => `/admin/shipbuilding/projects/${id}/nests` },
    { key: 'welds', label: 'Weld map', href: (id) => `/admin/shipbuilding/projects/${id}/welds` },
    { key: 'ndt', label: 'NDT', href: (id) => `/admin/shipbuilding/projects/${id}/ndt` },
    { key: 'inspections', label: 'Inspections', href: (id) => `/admin/shipbuilding/projects/${id}/inspections` },
    { key: 'zones', label: 'Zones', href: (id) => `/admin/shipbuilding/projects/${id}/zones` },
    { key: 'systems', label: 'Systems', href: (id) => `/admin/shipbuilding/projects/${id}/systems` },
    { key: 'equipment', label: 'Equipment', href: (id) => `/admin/shipbuilding/projects/${id}/equipment` },
    { key: 'spools', label: 'Spools', href: (id) => `/admin/shipbuilding/projects/${id}/spools` },
    { key: 'cables', label: 'Cables', href: (id) => `/admin/shipbuilding/projects/${id}/cables` },
    { key: 'outfitting', label: 'Outfitting', href: (id) => `/admin/shipbuilding/projects/${id}/outfitting` },
    { key: 'tests', label: 'Tests', href: (id) => `/admin/shipbuilding/projects/${id}/tests` },
    { key: 'punch', label: 'Punch list', href: (id) => `/admin/shipbuilding/projects/${id}/punch` },
    { key: 'commissioning', label: 'Commissioning', href: (id) => `/admin/shipbuilding/projects/${id}/commissioning` },
    { key: 'trials', label: 'Trials', href: (id) => `/admin/shipbuilding/projects/${id}/trials` },
    { key: 'dossier', label: 'Dossier', href: (id) => `/admin/shipbuilding/projects/${id}/dossier` },
    { key: 'erection', label: 'Erection', href: (id) => `/admin/shipbuilding/projects/${id}/erection` },
    { key: 'drawings', label: 'Drawings', href: (id) => `/admin/shipbuilding/projects/${id}/drawings` },
    { key: 'production', label: 'Production', href: (id) => `/admin/shipbuilding/projects/${id}/production` },
    // The shared planner, with this project's bookings highlighted.
    { key: 'facilities', label: 'Facilities', href: (id) => `/admin/shipbuilding/facility-planner?project=${id}` },
];

/**
 * The strip at the top of every project page: code, status, name and vessel,
 * and the tabs between the project's pages. `actions` sits on the right.
 */
export default function ProjectHeader({ project, active, actions = null }) {
    return (
        <div className="bg-om-card border border-om-line rounded-om px-5 pt-4 mb-4">
            <div className="flex items-start justify-between gap-4">
                <div>
                    <div className="flex items-center gap-2">
                        <h1 className="text-[22px] font-semibold tracking-[-0.02em] text-om-ink">{project.code}</h1>
                        <StatusPill status={STATUS_PILL[project.status]} pulse={false} label={__(STATUS_LABELS[project.status] ?? project.status)} />
                    </div>
                    <p className="text-om-muted text-[13.5px]">
                        {project.name}
                        {project.vessel ? <span className="text-om-faint"> · {project.vessel}</span> : null}
                    </p>
                </div>
                {actions}
            </div>
            <nav className="flex gap-5 mt-3 -mb-px overflow-x-auto whitespace-nowrap">
                {TABS.map((tab) => (
                    <Link
                        key={tab.key}
                        href={tab.href(project.id)}
                        className={`pb-2.5 text-[13.5px] border-b-2 ${active === tab.key ? 'border-om-ink text-om-ink font-medium' : 'border-transparent text-om-muted hover:text-om-ink'}`}
                    >
                        {__(tab.label)}
                    </Link>
                ))}
            </nav>
        </div>
    );
}
