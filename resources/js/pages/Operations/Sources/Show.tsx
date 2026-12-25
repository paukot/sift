import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { BriefcaseBusiness, Globe, History, RotateCcw, ShieldAlert } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import BackLink from '@/components/BackLink';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import { FactItem, FactList } from '@/components/FactList';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import PollingWindowBadge from '@/components/PollingWindowBadge';
import SectionedPage from '@/components/SectionedPage';
import SectionHeader from '@/components/SectionHeader';
import SourceActions from '@/components/SourceActions';
import SourcesLegend from '@/components/SourcesLegend';
import { CircuitBadge, HealthBadge, PolicyBadge, ReviewBadge, RunStatusBadge } from '@/components/StatusBadges';
import { Button } from '@/components/ui/button';
import type { IngestionRun, RunError, SourcePolicy, SourcesShowPageProps } from '@/contracts/pages';
import { secondsBetween } from '@/lib/time';

const POLL_INTERVAL_MS = 5_000;

function yesNo(value: boolean): string {
    return value ? 'Yes' : 'No';
}

function PolicySection({ policy, reviewBadge }: { policy: SourcePolicy; reviewBadge: ReactNode }) {
    return (
        <section aria-labelledby="policy-heading" className="flex flex-col gap-5">
            <div className="flex flex-col gap-1">
                <h2 id="policy-heading" className="text-xl leading-7 font-semibold text-foreground">
                    Policy
                </h2>
                <p className="text-sm leading-6 text-muted-foreground">
                    Version {policy.version}, effective since <LocalTime value={policy.effectiveFrom} />. The version goes up
                    every time you change this board's collection window, rate or kept pages in Settings.
                </p>
            </div>
            <FactList columns={3}>
                <FactItem term="Status">
                    <span className="inline-flex flex-wrap items-center gap-2">
                        <span>{policy.status}</span>
                        {reviewBadge}
                    </span>
                </FactItem>
                <FactItem term="Acquisition method">{policy.acquisitionMethod}</FactItem>
                <FactItem term="Automated access">{yesNo(policy.automatedAccessAllowed)}</FactItem>
                <FactItem term="Rate limit">
                    {policy.requestsPerMinute} requests per minute, {policy.maxConcurrency} at a time
                </FactItem>
                <FactItem term="Collection window">{policy.pollingWindow ?? 'Any time'}</FactItem>
                <FactItem term="Store raw body">{yesNo(policy.storeRawBodyAllowed)}</FactItem>
                <FactItem term="Store description">{yesNo(policy.storeDescriptionAllowed)}</FactItem>
                <FactItem term="Third-party AI">{yesNo(policy.thirdPartyAiAllowed)}</FactItem>
                <FactItem term="Link back required">{yesNo(policy.linkBackRequired)}</FactItem>
                <FactItem term="Show source name">{yesNo(policy.showSourceName)}</FactItem>
                <FactItem term="Robots reviewed">
                    <LocalTime value={policy.robotsReviewedAt} empty="Not yet" />
                </FactItem>
                <FactItem term="Terms reviewed">
                    <LocalTime value={policy.termsReviewedAt} empty="Not yet" />
                </FactItem>
                <FactItem term="Next review">
                    <LocalTime value={policy.nextReviewAt} empty="Not set" />
                </FactItem>
                <FactItem term="Reviewer">{policy.reviewer ?? 'None recorded'}</FactItem>
                <FactItem term="Allowed hosts" mono>
                    {policy.allowedHosts.length === 0 ? 'None' : policy.allowedHosts.join(', ')}
                </FactItem>
                <FactItem term="Allowed paths">
                    {policy.allowedPaths.length === 0 ? (
                        'None (nothing may be requested)'
                    ) : (
                        <ul className="list-disc pl-4 font-mono text-xs leading-6">
                            {policy.allowedPaths.map((path) => (
                                <li key={path}>{path}</li>
                            ))}
                        </ul>
                    )}
                </FactItem>
                <FactItem term="Forbidden paths">
                    {policy.forbiddenPaths.length === 0 ? 'None' : `${policy.forbiddenPaths.length} patterns`}
                </FactItem>
            </FactList>
            {policy.decisionNotes !== null && (
                <div className="rounded-lg bg-surface-subtle p-4">
                    <p className="max-w-[70ch] whitespace-pre-line text-[0.9375rem] leading-7 text-foreground-secondary">
                        <span className="font-semibold text-foreground">Decision notes: </span>
                        {policy.decisionNotes}
                    </p>
                </div>
            )}
        </section>
    );
}

function RunsSection({ runs }: { runs: SourcesShowPageProps['runs'] }) {
    return (
        <section aria-labelledby="runs-heading" className="flex flex-col gap-4">
            <SectionHeader id="runs-heading" title="Recent runs" />

            {runs.items.length === 0 ? (
                <EmptyState icon={History} title="This source has no runs yet." />
            ) : (
                <DataTable
                    label="Run history table, scrollable"
                    caption={`Newest first, ${runs.pagination.perPage} runs per page. The correlation ID ties a run to its log lines.`}
                >
                    <thead>
                        <tr>
                            <th scope="col">Created</th>
                            <th scope="col">Status</th>
                            <th scope="col">Trigger</th>
                            <th scope="col">Duration</th>
                            <th scope="col">Counts</th>
                            <th scope="col">Adapter</th>
                            <th scope="col">Correlation ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        {runs.items.map((run) => (
                            <RunRow key={run.id} run={run} />
                        ))}
                    </tbody>
                </DataTable>
            )}

            <Pagination
                label="Run history pages"
                pagination={runs.pagination}
                noun="runs"
                firstLabel="Newest runs"
                previousLabel="Newer"
                nextLabel="Older"
                preserveScroll
            />
        </section>
    );
}

function RunRow({ run }: { run: IngestionRun }) {
    const duration = secondsBetween(run.startedAt, run.finishedAt);

    return (
        <tr>
            <th scope="row" className="whitespace-nowrap">
                <LocalTime value={run.createdAt} />
            </th>
            <td>
                <RunStatusBadge status={run.status} />
            </td>
            <td>{run.trigger === 'manual' ? 'Manual' : 'Scheduled'}</td>
            <td className="num text-[13px] whitespace-nowrap">{duration === null ? (run.inProgress ? 'In progress' : '-') : `${duration} s`}</td>
            <td>
                <dl className="flex w-56 flex-wrap gap-x-4 gap-y-1 text-xs leading-5">
                    {(
                        [
                            ['Requests', run.counts.requests],
                            ['Discovered', run.counts.discovered],
                            ['Created', run.counts.created],
                            ['Changed', run.counts.changed],
                            ['Unchanged', run.counts.unchanged],
                            ['Missing', run.counts.missing],
                            ['Errors', run.counts.errors],
                        ] as const
                    ).map(([label, value]) => (
                        <div key={label} className="flex gap-1">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="num font-medium text-foreground">{value}</dd>
                        </div>
                    ))}
                </dl>
            </td>
            <td>{run.adapterVersion ?? '-'}</td>
            <td className="font-mono text-xs">{run.correlationId}</td>
        </tr>
    );
}

function ErrorsSection({ errors }: { errors: RunError[] }) {
    return (
        <section aria-labelledby="errors-heading" className="flex flex-col gap-4">
            <SectionHeader id="errors-heading" title="Recent errors" />

            {errors.length === 0 ? (
                <EmptyState title="No errors have been recorded for this source." />
            ) : (
                <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                    {errors.map((error, index) => (
                        <li
                            key={`${error.runId}-${error.occurredAt}-${index}`}
                            className="flex flex-col gap-2 p-5 text-sm"
                        >
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                                <span className="font-semibold text-foreground">{error.failureCategory}</span>
                                <span className="font-mono text-xs text-muted-foreground">{error.code}</span>
                                <span className="text-foreground-secondary">{error.retryable ? 'Retryable: yes' : 'Retryable: no'}</span>
                                <span className="text-muted-foreground">
                                    <LocalTime value={error.occurredAt} />
                                </span>
                            </div>
                            <p className="max-w-[70ch] leading-6 text-foreground-secondary">{error.message}</p>
                            <p className="font-mono text-xs leading-5 text-muted-foreground">
                                Run {error.runId}
                                {error.listingReference !== null && <> · Listing {error.listingReference}</>}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export default function SourcesShow({ source, policy, runs, recentErrors }: SourcesShowPageProps) {
    const { nav } = usePage().props;
    const [confirmingReset, setConfirmingReset] = useState(false);
    const [resetting, setResetting] = useState(false);

    usePoll(POLL_INTERVAL_MS, { only: ['source', 'runs', 'recentErrors'] });

    const resetCircuit = (): void => {
        router.post(
            source.urls.resetCircuit,
            {},
            {
                preserveScroll: true,
                onStart: () => setResetting(true),
                onFinish: () => {
                    setResetting(false);
                    setConfirmingReset(false);
                },
            },
        );
    };

    return (
        <>
            <Head title={source.name} />

            <div className="flex flex-col gap-3">
                <BackLink href={nav.sources}>Back to sources health</BackLink>

                <PageHeader
                    title={source.name}
                    icon={Globe}
                    description={
                        <>
                            <span className="font-mono text-xs">{source.code}</span> · {source.baseUrl}
                        </>
                    }
                    actions={<SourceActions source={source} prominent />}
                >
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={source.urls.listings}>
                                <BriefcaseBusiness aria-hidden="true" />
                                View listings ({source.listingCounts.total})
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={source.urls.quarantine}>
                                <ShieldAlert aria-hidden="true" />
                                Quarantine ({source.metrics?.openQuarantineCount ?? 0} open)
                            </Link>
                        </Button>
                    </div>
                </PageHeader>
            </div>

            <SectionedPage
                sections={[
                    { id: 'health-heading', label: 'Health' },
                    ...(policy === null ? [] : [{ id: 'policy-heading', label: 'Policy' }]),
                    { id: 'runs-heading', label: 'Recent runs' },
                    { id: 'errors-heading', label: 'Recent errors' },
                ]}
            >
                <section aria-labelledby="health-heading" className="flex flex-col gap-5">
                    <h2 id="health-heading" className="text-xl leading-7 font-semibold text-foreground">
                        Health
                    </h2>
                    <div className="flex flex-wrap items-center gap-3">
                        <HealthBadge state={source.state} />
                        <span className="text-sm text-foreground-secondary">{source.stateReason}</span>
                        {source.incidentOpen && <span className="text-sm font-medium text-destructive">Incident open</span>}
                    </div>
                    <FactList columns={3}>
                        <FactItem term="Last attempted">
                            <LocalTime value={source.lastAttemptedRun?.createdAt ?? null} />
                        </FactItem>
                        <FactItem term="Last successful">
                            <LocalTime value={source.lastSucceededAt} />
                        </FactItem>
                        <FactItem term="Policy">
                            {source.policy === null ? 'No policy' : <PolicyBadge status={source.policy.status} version={source.policy.version} />}
                        </FactItem>
                        <FactItem term="Collection window">
                            <span className="flex flex-col items-start gap-1">
                                <PollingWindowBadge state={source.pollingWindow} />
                                {source.pollingWindow !== null && (
                                    <span className="text-xs leading-5 text-muted-foreground">{source.pollingWindow.description}</span>
                                )}
                            </span>
                        </FactItem>
                        {source.circuit !== null && (
                            <FactItem term="Circuit breaker">
                                <div className="flex flex-col items-start gap-1.5">
                                    <CircuitBadge state={source.circuit.state} />
                                    {source.circuit.reason !== null && (
                                        <span className="text-xs leading-5 text-muted-foreground">Reason: {source.circuit.reason}</span>
                                    )}
                                    {source.circuit.state === 'open' && source.circuit.cooldownEndsAt !== null && (
                                        <span className="text-xs leading-5 text-muted-foreground">
                                            Next try <LocalTime value={source.circuit.cooldownEndsAt} />
                                        </span>
                                    )}
                                    {source.circuit.state === 'half_open' && (
                                        <span className="text-xs leading-5 text-muted-foreground">Next try with the coming run</span>
                                    )}
                                    {source.circuit.failureStreak > 0 && (
                                        <span className="text-xs leading-5 text-muted-foreground">
                                            {source.circuit.failureStreak} {source.circuit.failureStreak === 1 ? 'failure' : 'failures'} in a row
                                        </span>
                                    )}
                                    {source.circuit.resetAllowed && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setConfirmingReset(true)}
                                            disabled={resetting}
                                        >
                                            <RotateCcw aria-hidden="true" />
                                            Try now
                                        </Button>
                                    )}
                                </div>
                            </FactItem>
                        )}
                        {source.metrics !== null && (
                            <>
                                <FactItem term="Last 10 runs">
                                    {source.metrics.recentRunsTotal === 0
                                        ? 'No finished runs'
                                        : `${source.metrics.recentRunsSucceeded}/${source.metrics.recentRunsTotal} succeeded`}
                                </FactItem>
                                <FactItem term="Recent parse failures">{source.metrics.recentParseFailures}</FactItem>
                                <FactItem term="Open quarantine">
                                    <Link href={source.urls.quarantine} className="link">
                                        {source.metrics.openQuarantineCount}
                                    </Link>
                                </FactItem>
                                <FactItem term="Last complete run">
                                    <LocalTime value={source.metrics.lastCompleteRunAt} empty="Never" />
                                </FactItem>
                            </>
                        )}
                    </FactList>
                    <SourcesLegend />
                </section>

                {policy === null ? (
                    <EmptyState title="This source has no effective policy, so it cannot be enabled or polled." />
                ) : (
                    <PolicySection
                        policy={policy}
                        reviewBadge={source.policy === null ? null : <ReviewBadge state={source.policy.reviewState} />}
                    />
                )}
                <RunsSection runs={runs} />
                <ErrorsSection errors={recentErrors} />
            </SectionedPage>

            {source.circuit !== null && (
                <ConfirmDialog
                    open={confirmingReset}
                    title={`End the pause for ${source.name}?`}
                    description="The pause would end by itself. Ending it now lets the next scheduled or manual run contact the board at once."
                    confirmLabel="Try now"
                    processing={resetting}
                    onConfirm={resetCircuit}
                    onCancel={() => setConfirmingReset(false)}
                />
            )}
        </>
    );
}
