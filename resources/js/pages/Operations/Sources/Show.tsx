import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { type ReactNode, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import LocalTime from '@/components/LocalTime';
import PollingWindowBadge from '@/components/PollingWindowBadge';
import SourceActions from '@/components/SourceActions';
import { CircuitBadge, HealthBadge, ReviewBadge, RunStatusBadge } from '@/components/StatusBadges';
import type { IngestionRun, RunError, SourcePolicy, SourcesShowPageProps } from '@/contracts/pages';
import { secondsBetween } from '@/lib/time';
import { buttonSecondary, focusRing } from '@/lib/ui';

const POLL_INTERVAL_MS = 5_000;

function yesNo(value: boolean): string {
    return value ? 'Yes' : 'No';
}

function Fact({ term, children }: { term: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">{term}</dt>
            <dd className="text-sm">{children}</dd>
        </div>
    );
}

function PolicySection({ policy, reviewBadge }: { policy: SourcePolicy; reviewBadge: ReactNode }) {
    return (
        <section aria-labelledby="policy-heading" className="rounded-lg border border-slate-200 bg-white p-4">
            <h2 id="policy-heading" className="text-lg font-semibold">
                Policy
            </h2>
            <p className="mt-1 text-sm text-slate-700">
                Version {policy.version}, effective since <LocalTime value={policy.effectiveFrom} />. Network access
                needs an APPROVED or RESTRICTED status.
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
                <Fact term="Polling window">{policy.pollingWindow ?? 'No restriction'}</Fact>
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
                <p className="mt-4 whitespace-pre-line text-sm text-slate-800">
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
            <h2 id="runs-heading" className="text-lg font-semibold">
                Recent runs
            </h2>

            {runs.items.length === 0 ? (
                <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                    This source has no runs yet.
                </p>
            ) : (
                <div
                    role="region"
                    aria-label="Run history table, scrollable"
                    tabIndex={0}
                    className={`overflow-x-auto rounded-lg border border-slate-200 bg-white ${focusRing}`}
                >
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <caption className="px-4 py-3 text-left text-sm text-slate-700">
                            Newest first, {runs.perPage} runs per page. The correlation ID ties a run to its log lines.
                        </caption>
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                            <tr>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Created
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Trigger
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Duration
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Counts
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Adapter
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Correlation ID
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {runs.items.map((run) => (
                                <RunRow key={run.id} run={run} />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <nav aria-label="Run history pages" className="flex gap-3">
                {runs.previousUrl !== null && (
                    <Link href={runs.firstUrl} preserveScroll className={buttonSecondary}>
                        Newest runs
                    </Link>
                )}
                {runs.previousUrl !== null && (
                    <Link href={runs.previousUrl} preserveScroll className={buttonSecondary}>
                        Newer
                    </Link>
                )}
                {runs.nextUrl !== null && (
                    <Link href={runs.nextUrl} preserveScroll className={buttonSecondary}>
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
            <h2 id="errors-heading" className="text-lg font-semibold">
                Recent errors
            </h2>

            {errors.length === 0 ? (
                <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                    No errors have been recorded for this source.
                </p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {errors.map((error, index) => (
                        <li
                            key={`${error.runId}-${error.occurredAt}-${index}`}
                            className="rounded-lg border border-slate-200 bg-white p-4 text-sm"
                        >
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                                <span className="font-medium">{error.failureCategory}</span>
                                <span className="font-mono text-xs">{error.code}</span>
                                <span>{error.retryable ? 'Retryable: yes' : 'Retryable: no'}</span>
                                <LocalTime value={error.occurredAt} />
                            </div>
                            <p className="mt-2 text-slate-800">{error.message}</p>
                            <p className="mt-1 text-xs text-slate-600">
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
    const { urls } = usePage().props;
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

            <p className="text-sm">
                <Link href={urls.sources} className={`text-indigo-700 underline ${focusRing}`}>
                    Back to sources health
                </Link>
            </p>

            <div className="mt-4 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">{source.name}</h1>
                    <p className="mt-1 text-sm text-slate-700">
                        Source code <span className="font-mono">{source.code}</span>, {source.baseUrl}
                    </p>
                    <div className="mt-2 flex flex-wrap gap-4 text-sm">
                        <Link href={source.urls.listings} className={`text-indigo-700 underline ${focusRing}`}>
                            View listings ({source.listingCounts.total})
                        </Link>
                        <Link href={source.urls.quarantine} className={`text-indigo-700 underline ${focusRing}`}>
                            Quarantine ({source.metrics?.openQuarantineCount ?? 0} open)
                        </Link>
                    </div>
                </div>
                <SourceActions source={source} />
            </div>

            <section aria-labelledby="health-heading" className="mt-6 rounded-lg border border-slate-200 bg-white p-4">
                <h2 id="health-heading" className="text-lg font-semibold">
                    Health
                </h2>
                <div className="mt-2 flex flex-wrap items-center gap-3">
                    <HealthBadge state={source.state} />
                    <span className="text-sm text-slate-800">{source.stateReason}</span>
                    {source.incidentOpen && <span className="text-sm font-medium text-red-800">Incident open</span>}
                </div>
                <dl className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <Fact term="Last attempted">
                        <LocalTime value={source.lastAttemptedRun?.createdAt ?? null} />
                    </Fact>
                    <Fact term="Last successful">
                        <LocalTime value={source.lastSucceededAt} />
                    </Fact>
                    <Fact term="Policy">
                        {source.policy === null ? 'No policy' : `${source.policy.status}, version ${source.policy.version}`}
                    </Fact>
                    <Fact term="Polling window">
                        {source.pollingWindow === null ? (
                            'No restriction'
                        ) : (
                            <span className="flex flex-col items-start gap-1">
                                <PollingWindowBadge state={source.pollingWindow} />
                                <span className="text-xs text-slate-700">{source.pollingWindow.description}</span>
                            </span>
                        )}
                    </Fact>
                    {source.circuit !== null && (
                        <Fact term="Circuit breaker">
                            <div className="flex flex-col items-start gap-1">
                                <CircuitBadge state={source.circuit.state} />
                                {source.circuit.reason !== null && (
                                    <span className="text-xs text-slate-700">Reason: {source.circuit.reason}</span>
                                )}
                                {source.circuit.manualResetRequired && (
                                    <span className="text-xs text-red-800">Manual reset required</span>
                                )}
                                {!source.circuit.manualResetRequired && source.circuit.cooldownEndsAt !== null && (
                                    <span className="text-xs text-slate-700">
                                        Cooldown ends <LocalTime value={source.circuit.cooldownEndsAt} />
                                    </span>
                                )}
                                {source.circuit.resetAllowed && (
                                    <button
                                        type="button"
                                        onClick={() => setConfirmingReset(true)}
                                        disabled={resetting}
                                        className={`${buttonSecondary} mt-1`}
                                    >
                                        Reset circuit
                                    </button>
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
                                <Link href={source.urls.quarantine} className={`text-indigo-700 underline ${focusRing}`}>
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
                    <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                        This source has no effective policy, so it cannot be enabled or polled.
                    </p>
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
