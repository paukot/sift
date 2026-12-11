import { Head, Link, usePage } from '@inertiajs/react';
import HealthSummary from '@/components/HealthSummary';
import type { DashboardPageProps } from '@/contracts/pages';
import { focusRing } from '@/lib/ui';

export default function Dashboard({ counts }: DashboardPageProps) {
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
        </>
    );
}
