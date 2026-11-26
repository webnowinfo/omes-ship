import { Link, router, usePage } from '@inertiajs/react';
import { __ } from '../../lib/i18n';

const FLASH = [
    ['success', 'bg-om-running-bg text-om-running'],
    ['error', 'bg-om-blocked-bg text-om-blocked'],
    ['warning', 'bg-om-downtime-bg text-om-downtime'],
    ['info', 'bg-om-chip text-om-ink'],
];

/**
 * The shell of the shipbuilding portal for class surveyors and owner
 * representatives: no admin navigation (they have none), just their
 * projects, their name and sign-out.
 */
export default function PortalLayout({ children }) {
    const { auth, flash } = usePage().props;

    return (
        <div className="min-h-screen bg-om-bg">
            <header className="bg-om-card border-b border-om-line">
                <div className="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
                    <Link href="/shipbuilding-portal" className="text-[15px] font-semibold text-om-ink">{__('Inspection portal')}</Link>
                    <div className="flex items-center gap-4 text-[13px] text-om-muted">
                        <span>{auth?.user?.name}</span>
                        <button type="button" className="underline hover:text-om-ink" onClick={() => router.post('/logout')}>{__('Sign out')}</button>
                    </div>
                </div>
            </header>
            <main className="max-w-6xl mx-auto px-4 py-6">
                {FLASH.filter(([k]) => flash?.[k]).map(([k, tone]) => (
                    <div key={k} role="status" className={`mb-4 p-3 rounded-om-sm border border-om-line text-[13px] ${tone}`}>{__(flash[k])}</div>
                ))}
                {children}
            </main>
        </div>
    );
}
