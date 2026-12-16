import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import BackLink from '@/components/BackLink';
import { BriefcaseBusiness, Globe, History, RotateCcw, ShieldAlert } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PollingWindowBadge from '@/components/PollingWindowBadge';
import SourceActions from '@/components/SourceActions';
import SourcesLegend from '@/components/SourcesLegend';
import { CircuitBadge, HealthBadge, PolicyBadge, ReviewBadge, RunStatusBadge } from '@/components/StatusBadges';
import type { IngestionRun, RunError, SourcePolicy, SourcesShowPageProps } from '@/contracts/pages';
import { secondsBetween } from '@/lib/time';
import { Button, buttonVariants } from '@/components/ui/button';

const POLL_INTERVAL_MS = 5_000;

function yesNo(value: boolean): string {
    return value ? 'Yes' : 'No';
}

function Fact({ term, children }: { term: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{term}</dt>
            <dd className="text-sm">{children}</dd>
        </div>
    );
}

function PolicySection({ policy, reviewBadge }: { policy: SourcePolicy; reviewBadge: ReactNode }) {
    return (
        <section aria-labelledby="policy-heading" className="rounded-xl border bg-card p-5">
            <h2 id="policy-heading" className="text-base font-semibold">
                Policy
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">
                Version {policy.version}, effective since <LocalTime value={policy.effectiveFrom} />. The version goes up
                every time you change this board's collection window, rate or kept pages in Settings.
            </p>
            <dl className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <Fact term="Status">
                    {policy.status} {reviewBadge}
                </Fact>
                <Fact term="Acquisition method">{policy.acquisitionMethod}</Fact>
                <Fact term="Automated access">{yesNo(policy.automatedAccessAllowed)}</Fact>
                <Fact term="Rate limit">
                    {policy.requestsPerMinute} requests per minute, {policy.maxConcurrency} at a time
                </Fact>
                <Fact term="Collection window">{policy.pollingWindow ?? 'Any time'}</Fact>
                <Fact term="Store raw body">{yesNo(policy.storeRawBodyAllowed)}</Fact>
                <Fact term="Store description">{yesNo(policy.storeDescriptionAllowed)}</Fact>
                <Fact term="Third-party AI">{yesNo(policy.thirdPartyAiAllowed)}</Fact>
                <Fact term="Link back required">{yesNo(policy.linkBackRequired)}</Fact>
                <Fact term="Show source name">{yesNo(policy.showSourceName)}</Fact>
                <Fact term="Robots reviewed">
                    <LocalTime value={policy.robotsReviewedAt} empty="Not yet" />
                </Fact>
                <Fact term="Terms reviewed">
                    <LocalTime value={policy.termsReviewedAt} empty="Not yet" />
                </Fact>
                <Fact term="Next review">
                    <LocalTime value={policy.nextReviewAt} empty="Not set" />
                </Fact>
                <Fact term="Reviewer">{policy.reviewer ?? 'None recorded'}</Fact>
                <Fact term="Allowed hosts">
                    {policy.allowedHosts.length === 0 ? 'None' : policy.allowedHosts.join(', ')}
                </Fact>
                <Fact term="Allowed paths">
                    {policy.allowedPaths.length === 0 ? (
                        'None (nothing may be requested)'
                    ) : (
                        <ul className="list-disc pl-4">
                            {policy.allowedPaths.map((path) => (
                                <li key={path}>{path}</li>
                            ))}
                        </ul>
                    )}
                </Fact>
                <Fact term="Forbidden paths">
                    {policy.forbiddenPaths.length === 0 ? 'None' : `${policy.forbiddenPaths.length} patterns`}
                </Fact>
            </dl>
            {policy.decisionNotes !== null && (
                <p className="mt-4 whitespace-pre-line text-sm text-foreground/90">
                    <span className="font-medium">Decision notes: </span>
                    {policy.decisionNotes}
                </p>
            )}
        </section>
    );
}

function RunsSection({ runs }: { runs: SourcesShowPageProps['runs'] }) {
    return (
        <section aria-labelledby="runs-heading" className="flex flex-col gap-3">
            <h2 id="runs-heading" className="text-base font-semibold">
                Recent runs
            </h2>

            {runs.items.length === 0 ? (
                <EmptyState icon={History} title="This source has no runs yet." />
            ) : (
                <div
                    role="region"
                    aria-label="Run history table, scrollable"
                    tabIndex={0}
                    className="relative overflow-x-auto rounded-xl border bg-card"
                >
                    <table className="data-table">
                        <caption>
                            Newest first, {runs.perPage} runs per page. The correlation ID ties a run to its log lines.
                        </caption>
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
                    </table>
                </div>
            )}

            <nav aria-label="Run history pages" className="flex gap-3">
                {runs.previousUrl !== null && (
                    <Link href={runs.firstUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                        Newest runs
                    </Link>
                )}
                {runs.previousUrl !== null && (
                    <Link href={runs.previousUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                        Newer
                    </Link>
                )}
                {runs.nextUrl !== null && (
                    <Link href={runs.nextUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                        Older
                    </Link>
                )}
            </nav>
        </section>
    );
}

function RunRow({ run }: { run: IngestionRun }) {
    const duration = secondsBetween(run.startedAt, run.finishedAt);

    return (
        <tr className="align-top">
            <th scope="row" className="px-4 py-3 text-left font-normal">
                <LocalTime value={run.createdAt} />
            </th>
            <td className="px-4 py-3">
                <RunStatusBadge status={run.status} />
            </td>
            <td className="px-4 py-3">{run.trigger === 'manual' ? 'Manual' : 'Scheduled'}</td>
            <td className="px-4 py-3">{duration === null ? (run.inProgress ? 'In progress' : '-') : `${duration} s`}</td>
            <td className="px-4 py-3">
                <dl className="flex max-w-xs flex-wrap gap-x-4 gap-y-1 text-xs">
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
                            <dt>{label}</dt>
                            <dd className="font-medium">{value}</dd>
                        </div>
                    ))}
                </dl>
            </td>
            <td className="px-4 py-3">{run.adapterVersion ?? '-'}</td>
            <td className="px-4 py-3 font-mono text-xs">{run.correlationId}</td>
        </tr>
    );
}

function ErrorsSection({ errors }: { errors: RunError[] }) {
    return (
        <section aria-labelledby="errors-heading" className="flex flex-col gap-3">
            <h2 id="errors-heading" className="text-base font-semibold">
                Recent errors
            </h2>

            {errors.length === 0 ? (
                <EmptyState title="No errors have been recorded for this source." />
            ) : (
                <ul className="flex flex-col gap-3">
                    {errors.map((error, index) => (
                        <li
                            key={`${error.runId}-${error.occurredAt}-${index}`}
                            className="rounded-xl border bg-card p-5 text-sm"
                        >
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                                <span className="font-medium">{error.failureCategory}</span>
                                <span className="font-mono text-xs">{error.code}</span>
                                <span>{error.retryable ? 'Retryable: yes' : 'Retryable: no'}</span>
                                <LocalTime value={error.occurredAt} />
                            </div>
                            <p className="mt-2 text-foreground/90">{error.message}</p>
                            <p className="mt-1 text-xs text-muted-foreground">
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

            <BackLink href={nav.sources}>Back to sources health</BackLink>

            <PageHeader
                title={source.name}
                icon={Globe}
                description={
                    <>
                        <span className="font-mono text-xs">{source.code}</span> · {source.baseUrl}
                    </>
                }
                actions={<SourceActions source={source} />}
            >
                <div className="mt-1 flex flex-wrap gap-2">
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

            <SourcesLegend className="mt-6" />

            <section aria-labelledby="health-heading" className="mt-6 rounded-xl border bg-card p-5">
                <h2 id="health-heading" className="text-base font-semibold">
                    Health
                </h2>
                <div className="mt-2 flex flex-wrap items-center gap-3">
                    <HealthBadge state={source.state} />
                    <span className="text-sm text-foreground/90">{source.stateReason}</span>
                    {source.incidentOpen && <span className="text-sm font-medium text-destructive">Incident open</span>}
                </div>
                <dl className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Fact term="Last attempted">
                        <LocalTime value={source.lastAttemptedRun?.createdAt ?? null} />
                    </Fact>
                    <Fact term="Last successful">
                        <LocalTime value={source.lastSucceededAt} />
                    </Fact>
                    <Fact term="Policy">
                        {source.policy === null ? 'No policy' : <PolicyBadge status={source.policy.status} version={source.policy.version} />}
                    </Fact>
                    <Fact term="Collection window">
                        <span className="flex flex-col items-start gap-1">
                            <PollingWindowBadge state={source.pollingWindow} />
                            {source.pollingWindow !== null && (
                                <span className="text-xs text-muted-foreground">{source.pollingWindow.description}</span>
                            )}
                        </span>
                    </Fact>
                    {source.circuit !== null && (
                        <Fact term="Circuit breaker">
                            <div className="flex flex-col items-start gap-1">
                                <CircuitBadge state={source.circuit.state} />
                                {source.circuit.reason !== null && (
                                    <span className="text-xs text-muted-foreground">Reason: {source.circuit.reason}</span>
                                )}
                                {source.circuit.manualResetRequired && (
                                    <span className="text-xs text-destructive">Manual reset required</span>
                                )}
                                {!source.circuit.manualResetRequired && source.circuit.cooldownEndsAt !== null && (
                                    <span className="text-xs text-muted-foreground">
                                        Cooldown ends <LocalTime value={source.circuit.cooldownEndsAt} />
                                    </span>
                                )}
                                {source.circuit.resetAllowed && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setConfirmingReset(true)}
                                        disabled={resetting}
                                        className="mt-1"
                                    >
                                        <RotateCcw aria-hidden="true" />
                                        Reset circuit
                                    </Button>
                                )}
                            </div>
                        </Fact>
                    )}
                    {source.metrics !== null && (
                        <>
                            <Fact term="Last 10 runs">
                                {source.metrics.recentRunsTotal === 0
                                    ? 'No finished runs'
                                    : `${source.metrics.recentRunsSucceeded}/${source.metrics.recentRunsTotal} succeeded`}
                            </Fact>
                            <Fact term="Recent parse failures">{source.metrics.recentParseFailures}</Fact>
                            <Fact term="Open quarantine">
                                <Link href={source.urls.quarantine} className="link">
                                    {source.metrics.openQuarantineCount}
                                </Link>
                            </Fact>
                            <Fact term="Last complete run">
                                <LocalTime value={source.metrics.lastCompleteRunAt} empty="Never" />
                            </Fact>
                        </>
                    )}
                </dl>
            </section>

            {source.circuit !== null && (
                <ConfirmDialog
                    open={confirmingReset}
                    title={`Reset circuit breaker for ${source.name}?`}
                    description="Resetting closes the breaker so the next scheduled or manual poll may run when policy permits."
                    confirmLabel="Reset circuit"
                    processing={resetting}
                    onConfirm={resetCircuit}
                    onCancel={() => setConfirmingReset(false)}
                />
            )}

            <div className="mt-6 flex flex-col gap-8">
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
            </div>
        </>
    );
}
