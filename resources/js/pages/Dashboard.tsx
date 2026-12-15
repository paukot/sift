import { Head, Link, usePage } from '@inertiajs/react';
import HealthSummary from '@/components/HealthSummary';
import type { DashboardPageProps } from '@/contracts/pages';
import { focusRing } from '@/lib/ui';

export default function Dashboard({ counts, listingCounts, openQuarantineCount }: DashboardPageProps) {
    const { urls } = usePage().props;

    return (
        <>
            <Head title="Dashboard" />
            <h1 className="text-2xl font-semibold">Dashboard</h1>

            <section aria-labelledby="source-health-heading" className="mt-8 flex flex-col gap-4">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="source-health-heading" className="text-lg font-semibold">
                        Source health
                    </h2>
                    <Link href={urls.sources} className={`text-sm font-medium text-indigo-700 underline ${focusRing}`}>
                        Open sources health
                    </Link>
                </div>

                {counts.total === 0 ? (
                    <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                        No sources are registered yet.
                    </p>
                ) : (
                    <HealthSummary counts={counts} />
                )}
            </section>

            <section aria-labelledby="ingestion-summary-heading" className="mt-10 flex flex-col gap-4">
                <div className="flex flex-wrap items-baseline justify-between gap-4">
                    <h2 id="ingestion-summary-heading" className="text-lg font-semibold">
                        Tracked listings and quarantine
                    </h2>
                    <div className="flex flex-wrap gap-4 text-sm">
                        <Link href={urls.listings} className={`font-medium text-indigo-700 underline ${focusRing}`}>
                            Browse listings
                        </Link>
                        <Link href={urls.quarantine} className={`font-medium text-indigo-700 underline ${focusRing}`}>
                            Review quarantine
                        </Link>
                    </div>
                </div>

                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">Total listings</dt>
                        <dd className="mt-2 text-2xl font-semibold">{listingCounts.total}</dd>
                    </div>
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">Active</dt>
                        <dd className="mt-2 text-2xl font-semibold">{listingCounts.active}</dd>
                    </div>
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">Stale</dt>
                        <dd className="mt-2 text-2xl font-semibold">{listingCounts.stale}</dd>
                    </div>
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">Removed</dt>
                        <dd className="mt-2 text-2xl font-semibold">{listingCounts.removed}</dd>
                    </div>
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">Open quarantine</dt>
                        <dd className="mt-2 text-2xl font-semibold">
                            <Link href={urls.quarantine} className={`text-indigo-700 underline ${focusRing}`}>
                                {openQuarantineCount}
                            </Link>
                        </dd>
                    </div>
                </dl>
            </section>
        </>
    );
}
