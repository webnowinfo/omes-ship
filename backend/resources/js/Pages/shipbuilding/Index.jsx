import { Head, Link, usePage } from '@inertiajs/react';
import { Icon } from '@openmes/ui';
import AppLayout from '../../layouts/AppLayout';
import { __ } from '../../lib/i18n';

/**
 * Shipbuilding landing page. The server sends the sections (see
 * ShipbuildingHomeController::sections), so each phase adds its pages there
 * without touching this file.
 */
function SectionCard({ href, icon, label }) {
    return (
        <Link
            href={href}
            className="bg-om-card border border-om-line rounded-om px-4 py-3 hover:border-om-faint transition-colors flex items-center gap-3"
        >
            <span className="bg-om-chip rounded-full p-2 flex-shrink-0 text-om-muted">
                <Icon name={icon} size={16} />
            </span>
            <span className="flex-1 text-[13.5px] font-medium text-om-ink">{__(label)}</span>
            <Icon name="chevron-right" size={16} className="text-om-faint" />
        </Link>
    );
}

export default function ShipbuildingIndex() {
    const { sections = [] } = usePage().props;

    return (
        <div className="max-w-5xl mx-auto">
            <Head title={__('Shipbuilding')} />
            <h1 className="text-[26px] font-semibold tracking-[-0.02em] text-om-ink mb-1">{__('Shipbuilding')}</h1>
            <p className="text-om-muted text-[13px] mb-6">
                {__('Projects, hull construction, welding, outfitting and commissioning for newbuild vessels.')}
            </p>

            {sections.length === 0 && (
                <p className="text-om-muted text-[13px]">{__('No shipbuilding pages are available yet.')}</p>
            )}

            {sections.map((section) => (
                <section key={section.title} className="mb-8">
                    <h2 className="text-[15px] font-semibold text-om-ink">{__(section.title)}</h2>
                    <p className="text-om-muted text-[12.5px] mb-3">{__(section.description)}</p>
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                        {section.items.map((item) => (
                            <SectionCard key={item.href} {...item} />
                        ))}
                    </div>
                </section>
            ))}
        </div>
    );
}

ShipbuildingIndex.layout = (page) => <AppLayout>{page}</AppLayout>;
