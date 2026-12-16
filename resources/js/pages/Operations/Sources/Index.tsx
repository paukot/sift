import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { Activity } from 'lucide-react';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import HealthSummary from '@/components/HealthSummary';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PollingWindowBadge from '@/components/PollingWindowBadge';
import SourceActions from '@/components/SourceActions';
import { CircuitBadge, HealthBadge, ReviewBadge, RunStatusBadge } from '@/components/StatusBadges';
import type { IngestionRun, SourceRow, SourcesIndexPageProps } from '@/contracts/pages';

const POLL_INTERVAL_MS = 10_000;

function LastRun({ run }: { run: IngestionRun | null }) {
    if (run === null) {
        return <span className="text-muted-foreground">No runs yet</span>;
    }

    return (
        <div className="flex flex-col gap-1">
            <div className="flex flex-wrap items-center gap-2">
                <RunStatusBadge status={run.status} />
                <span className="text-xs text-muted-foreground">{run.trigger === 'manual' ? 'Manual' : 'Scheduled'}</span>
            </div>
            <span className="text-xs text-muted-foreground">
                {run.counts.discovered} discovered, {run.counts.requests} requests, {run.counts.errors} errors
            </span>
        </div>
    );
}

function SourceTableRow({ source }: { source: SourceRow }) {
    return (
        <tr>
            <th scope="row">
                <Link href={source.urls.show} className="link">
                    {source.name}
                </Link>
                <div className="font-mono text-xs text-muted-foreground">{source.code}</div>
                <div className="mt-1 text-xs text-muted-foreground">
                    <Link href={source.urls.listings} className="link">
                        {source.listingCounts.total} listings
                    </Link>
                    {source.listingCounts.total > 0 && (
                        <span> ({source.listingCounts.active} active)</span>
                    )}
                </div>
            </th>
            <td>
                <HealthBadge state={source.state} />
                <p className="mt-1 max-w-48 text-xs text-muted-foreground">{source.stateReason}</p>
                {source.incidentOpen && <p className="mt-1 text-xs font-medium text-destructive">Incident open</p>}
                {source.circuit !== null && source.circuit.state !== 'closed' && (
                    <div className="mt-1">
                        <CircuitBadge state={source.circuit.state} />
                    </div>
                )}
                {source.metrics !== null && source.metrics.openQuarantineCount > 0 && (
                    <p className="mt-1 text-xs text-warning">
                        <Link href={source.urls.quarantine} className="underline">
                            {source.metrics.openQuarantineCount} quarantined
                        </Link>
                    </p>
                )}
                {source.pollingWindow !== null && (
                    <div className="mt-2 flex flex-col items-start gap-1">
                        <PollingWindowBadge state={source.pollingWindow} />
                        <span className="text-xs text-muted-foreground">{source.pollingWindow.description}</span>
                    </div>
                )}
            </td>
            <td>
                {source.policy === null ? (
                    <span className="text-muted-foreground">No policy</span>
                ) : (
                    <div className="flex flex-col items-start gap-1">
                        <span>
                            {source.policy.status} <span className="text-xs text-muted-foreground">v{source.policy.version}</span>
                        </span>
                        <ReviewBadge state={source.policy.reviewState} />
                        <span className="text-xs text-muted-foreground">
                            Next review: <LocalTime value={source.policy.nextReviewAt} empty="not set" />
                        </span>
                    </div>
                )}
            </td>
            <td>
                <LocalTime value={source.lastAttemptedRun?.createdAt ?? null} />
            </td>
            <td>
                <LocalTime value={source.lastSucceededAt} />
            </td>
            <td>
                <LastRun run={source.lastAttemptedRun} />
            </td>
            <td>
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
            <PageHeader
                title="Sources health"
                icon={Activity}
                description="Every job board Sift polls, with its kill switch, crawl policy and latest run. Refreshes every ten seconds."
            />

            <HealthSummary counts={counts} />

            {sources.length === 0 ? (
                <EmptyState icon={Activity} title="No sources are registered yet." className="mt-8" />
            ) : (
                <DataTable
                    label="Sources table, scrollable"
                    className="mt-8"
                    caption={
                        <>
                            Every registered source with its kill switch, policy and latest run. Times are shown in{' '}
                            {timezone}; hover a time for UTC.
                        </>
                    }
                >
                    <thead>
                        <tr>
                            <th scope="col">Source</th>
                            <th scope="col">Health</th>
                            <th scope="col">Policy</th>
                            <th scope="col">Last attempted</th>
                            <th scope="col">Last successful</th>
                            <th scope="col">Last run</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {sources.map((source) => (
                            <SourceTableRow key={source.code} source={source} />
                        ))}
                    </tbody>
                </DataTable>
            )}
        </>
    );
}
