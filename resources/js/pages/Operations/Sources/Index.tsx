import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Activity, CircleAlert, LoaderCircle, Play } from 'lucide-react';
import { useState } from 'react';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import HealthSummary from '@/components/HealthSummary';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PollingWindowBadge from '@/components/PollingWindowBadge';
import SourceActions from '@/components/SourceActions';
import SourcesLegend from '@/components/SourcesLegend';
import { CircuitBadge, HealthBadge, PolicyBadge, RunStatusBadge } from '@/components/StatusBadges';
import type { IngestionRun, SourceRow, SourcesIndexPageProps } from '@/contracts/pages';
import { Button } from '@/components/ui/button';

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
                <span className="num">{run.counts.discovered}</span> discovered, <span className="num">{run.counts.requests}</span> requests,{' '}
                <span className="num">{run.counts.errors}</span> errors
            </span>
        </div>
    );
}

function SourceTableRow({ source }: { source: SourceRow }) {
    return (
        <tr>
            <th scope="row">
                <Link href={source.urls.show} className="link-title">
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
                <p className="mt-1.5 max-w-48 text-xs leading-5 text-muted-foreground">{source.stateReason}</p>
                {source.incidentOpen && <p className="mt-1 flex items-center gap-1.5 text-xs font-medium text-destructive"><CircleAlert className="size-3.5" aria-hidden="true" />Incident open</p>}
                {source.circuit !== null && source.circuit.state !== 'closed' && (
                    <div className="mt-1.5">
                        <CircuitBadge state={source.circuit.state} />
                    </div>
                )}
                {source.metrics !== null && source.metrics.openQuarantineCount > 0 && (
                    <p className="mt-1.5 text-xs text-warning">
                        <Link href={source.urls.quarantine} className="underline">
                            {source.metrics.openQuarantineCount} quarantined
                        </Link>
                    </p>
                )}
                <div className="mt-2 flex flex-col items-start gap-1">
                    <PollingWindowBadge state={source.pollingWindow} />
                    {source.pollingWindow !== null && (
                        <span className="text-xs leading-5 text-muted-foreground">{source.pollingWindow.description}</span>
                    )}
                </div>
            </td>
            <td>
                {source.policy === null ? (
                    <span className="text-muted-foreground">No policy</span>
                ) : (
                    <PolicyBadge status={source.policy.status} version={source.policy.version} />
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

export default function SourcesIndex({ counts, sources, urls }: SourcesIndexPageProps) {
    const { auth } = usePage().props;
    const [runningAll, setRunningAll] = useState(false);
    const activeCount = sources.filter((source) => source.enabled).length;

    const runAll = (): void => {
        router.post(
            urls.runAll,
            {},
            {
                preserveScroll: true,
                onStart: () => setRunningAll(true),
                onFinish: () => setRunningAll(false),
            },
        );
    };
    const timezone = auth.user?.timezone ?? 'UTC';

    usePoll(POLL_INTERVAL_MS, { only: ['counts', 'sources'] });

    return (
        <>
            <Head title="Sources health" />
            <PageHeader
                title="Sources health"
                icon={Activity}
                description="Every job board Sift polls, with its kill switch, crawl policy and latest run. Refreshes every ten seconds."
                actions={
                    <Button type="button" onClick={runAll} disabled={runningAll || activeCount === 0}>
                        {runningAll ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Play aria-hidden="true" />}
                        Run all active ({activeCount})
                    </Button>
                }
            />

            <HealthSummary counts={counts} />

            <SourcesLegend />

            {sources.length === 0 ? (
                <EmptyState icon={Activity} title="No sources are registered yet." />
            ) : (
                <DataTable
                    density="compact"
                    label="Sources table, scrollable"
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
                            <th scope="col" className="whitespace-normal!">Last attempted</th>
                            <th scope="col" className="whitespace-normal!">Last successful</th>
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
