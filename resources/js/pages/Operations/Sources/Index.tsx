import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import HealthSummary from '@/components/HealthSummary';
import LocalTime from '@/components/LocalTime';
import PollingWindowBadge from '@/components/PollingWindowBadge';
import SourceActions from '@/components/SourceActions';
import { CircuitBadge, HealthBadge, ReviewBadge, RunStatusBadge } from '@/components/StatusBadges';
import type { IngestionRun, SourceRow, SourcesIndexPageProps } from '@/contracts/pages';
import { focusRing } from '@/lib/ui';

const POLL_INTERVAL_MS = 10_000;

function LastRun({ run }: { run: IngestionRun | null }) {
    if (run === null) {
        return <span className="text-slate-500">No runs yet</span>;
    }

    return (
        <div className="flex flex-col gap-1">
            <div className="flex flex-wrap items-center gap-2">
                <RunStatusBadge status={run.status} />
                <span className="text-xs text-slate-600">{run.trigger === 'manual' ? 'Manual' : 'Scheduled'}</span>
            </div>
            <span className="text-xs text-slate-700">
                {run.counts.discovered} discovered, {run.counts.requests} requests, {run.counts.errors} errors
            </span>
        </div>
    );
}

function SourceTableRow({ source }: { source: SourceRow }) {
    return (
        <tr className="align-top">
            <th scope="row" className="px-4 py-3 text-left font-normal">
                <Link href={source.urls.show} className={`font-medium text-indigo-700 underline ${focusRing}`}>
                    {source.name}
                </Link>
                <div className="text-xs text-slate-600">{source.code}</div>
                <div className="mt-1 text-xs text-slate-700">
                    <Link href={source.urls.listings} className={`text-indigo-700 underline ${focusRing}`}>
                        {source.listingCounts.total} listings
                    </Link>
                    {source.listingCounts.total > 0 && (
                        <span> ({source.listingCounts.active} active)</span>
                    )}
                </div>
            </th>
            <td className="px-4 py-3">
                <HealthBadge state={source.state} />
                <p className="mt-1 max-w-48 text-xs text-slate-700">{source.stateReason}</p>
                {source.incidentOpen && <p className="mt-1 text-xs font-medium text-red-800">Incident open</p>}
                {source.circuit !== null && source.circuit.state !== 'closed' && (
                    <div className="mt-1">
                        <CircuitBadge state={source.circuit.state} />
                    </div>
                )}
                {source.metrics !== null && source.metrics.openQuarantineCount > 0 && (
                    <p className="mt-1 text-xs text-amber-900">
                        <Link href={source.urls.quarantine} className={`underline ${focusRing}`}>
                            {source.metrics.openQuarantineCount} quarantined
                        </Link>
                    </p>
                )}
                {source.pollingWindow !== null && (
                    <div className="mt-2 flex flex-col items-start gap-1">
                        <PollingWindowBadge state={source.pollingWindow} />
                        <span className="text-xs text-slate-600">{source.pollingWindow.description}</span>
                    </div>
                )}
            </td>
            <td className="px-4 py-3">
                {source.policy === null ? (
                    <span className="text-slate-600">No policy</span>
                ) : (
                    <div className="flex flex-col items-start gap-1">
                        <span>
                            {source.policy.status} <span className="text-xs text-slate-600">v{source.policy.version}</span>
                        </span>
                        <ReviewBadge state={source.policy.reviewState} />
                        <span className="text-xs text-slate-600">
                            Next review: <LocalTime value={source.policy.nextReviewAt} empty="not set" />
                        </span>
                    </div>
                )}
            </td>
            <td className="px-4 py-3">
                <LocalTime value={source.lastAttemptedRun?.createdAt ?? null} />
            </td>
            <td className="px-4 py-3">
                <LocalTime value={source.lastSucceededAt} />
            </td>
            <td className="px-4 py-3">
                <LastRun run={source.lastAttemptedRun} />
            </td>
            <td className="px-4 py-3">
                <SourceActions source={source} />
            </td>
        </tr>
    );
}

export default function SourcesIndex({ counts, sources }: SourcesIndexPageProps) {
    const { auth } = usePage().props;
    const timezone = auth.user?.timezone ?? 'UTC';

    usePoll(POLL_INTERVAL_MS, { only: ['counts', 'sources'] });

    return (
        <>
            <Head title="Sources health" />
            <h1 className="text-2xl font-semibold">Sources health</h1>

            <div className="mt-6">
                <HealthSummary counts={counts} />
            </div>

            {sources.length === 0 ? (
                <p className="mt-8 rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                    No sources are registered yet.
                </p>
            ) : (
                <div
                    role="region"
                    aria-label="Sources table, scrollable"
                    tabIndex={0}
                    className={`mt-8 overflow-x-auto rounded-lg border border-slate-200 bg-white ${focusRing}`}
                >
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <caption className="px-4 py-3 text-left text-sm text-slate-700">
                            Every registered source with its kill switch, policy and latest run. Times are shown in{' '}
                            {timezone}; the UTC time is in each time&apos;s tooltip. The list refreshes every ten seconds.
                        </caption>
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                            <tr>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Source
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Health
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Policy
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Last attempted
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Last successful
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Last run
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {sources.map((source) => (
                                <SourceTableRow key={source.code} source={source} />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}
