import { Head, Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LocalTime from '@/components/LocalTime';
import { LifecycleBadge, MaterialityBadge, ObservationResultBadge } from '@/components/StatusBadges';
import type { ListingDetailPageProps } from '@/contracts/pages';
import { focusRing } from '@/lib/ui';

const relationLabels: Record<string, string> = {
    role: 'Roles',
    skill: 'Skills & technologies',
    seniority: 'Seniority',
    language: 'Languages',
    location: 'Locations',
    contract: 'Contracts',
};

function Fact({ term, children }: { term: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-600">{term}</dt>
            <dd className="text-sm text-slate-900">{children}</dd>
        </div>
    );
}

export default function ListingShow({ listing }: ListingDetailPageProps) {
    const { urls } = usePage().props;
    const current = listing.currentSnapshot;
    const pageTitle = current?.title ?? `Listing ${listing.externalId}`;

    return (
        <>
            <Head title={pageTitle} />

            <p className="text-sm">
                <Link href={urls.listings} className={`text-indigo-700 underline ${focusRing}`}>
                    Back to listings
                </Link>
            </p>

            <header className="mt-4 rounded-lg border border-slate-200 bg-white p-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold text-slate-900">{pageTitle}</h1>
                            <LifecycleBadge status={listing.lifecycleStatus} />
                        </div>
                        <p className="mt-1 text-sm text-slate-700">
                            {listing.employer !== null ? listing.employer.canonicalName : 'Employer not identified'}
                            {listing.employer?.country !== null && listing.employer?.country !== undefined && (
                                <span> ({listing.employer.country})</span>
                            )}
                            {listing.employer?.isAgency === true && <span> · Recruiting agency</span>}
                        </p>
                        <p className="mt-2 text-xs text-slate-600">
                            Source attribution:{' '}
                            <Link
                                href={listing.source.urls.show}
                                className={`font-medium text-indigo-700 underline ${focusRing}`}
                            >
                                {listing.source.name}
                            </Link>{' '}
                            (<span className="font-mono">{listing.source.code}</span>) · External ID{' '}
                            <span className="font-mono">{listing.externalId}</span>
                            {listing.source.linkBackRequired && <span> · Link-back required by source policy</span>}
                        </p>
                    </div>

                    {listing.canonicalUrl !== null ? (
                        <a
                            href={listing.canonicalUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={`inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-indigo-700 underline hover:bg-slate-50 ${focusRing}`}
                        >
                            Open on {listing.source.showSourceName ? listing.source.name : 'source site'}
                        </a>
                    ) : (
                        <span className="text-xs text-slate-500">Original URL scheme unavailable</span>
                    )}
                </div>

                <dl className="mt-5 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-4">
                    <Fact term="First seen">
                        <LocalTime value={listing.firstSeenAt} />
                    </Fact>
                    <Fact term="Last seen">
                        <LocalTime value={listing.lastSeenAt} />
                    </Fact>
                    <Fact term="Last checked">
                        <LocalTime value={listing.lastCheckedAt} empty="Never" />
                    </Fact>
                    <Fact term="Last detail fetch">
                        <LocalTime value={listing.lastDetailFetchedAt} empty="None" />
                    </Fact>
                    <Fact term="Published at">
                        <LocalTime value={listing.publishedAt} empty="Not reported" />
                    </Fact>
                    <Fact term="Expires at">
                        <LocalTime value={listing.expiresAt} empty="Not reported" />
                    </Fact>
                    <Fact term="Missing consecutive runs">{listing.missingRunCount}</Fact>
                    <Fact term="Removed / Reactivated">
                        {listing.removedAt === null && listing.reactivatedAt === null ? (
                            '—'
                        ) : (
                            <span className="flex flex-col text-xs">
                                {listing.removedAt !== null && (
                                    <span>
                                        Removed: <LocalTime value={listing.removedAt} />
                                    </span>
                                )}
                                {listing.reactivatedAt !== null && (
                                    <span>
                                        Reactivated: <LocalTime value={listing.reactivatedAt} />
                                    </span>
                                )}
                            </span>
                        )}
                    </Fact>
                </dl>
            </header>

            <div className="mt-8 flex flex-col gap-8">
                <section aria-labelledby="current-snapshot-heading" className="rounded-lg border border-slate-200 bg-white p-5">
                    <h2 id="current-snapshot-heading" className="text-lg font-semibold">
                        Current snapshot
                    </h2>

                    {current === null ? (
                        <p className="mt-2 text-sm text-slate-700">No snapshot has been stored for this listing yet.</p>
                    ) : (
                        <>
                            <dl className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <Fact term="Snapshot">
                                    #{current.snapshotNumber} (valid from <LocalTime value={current.validFrom} />)
                                </Fact>
                                <Fact term="Normalized title">{current.normalizedTitle}</Fact>
                                <Fact term="Content hash">
                                    <span className="font-mono text-xs" title={current.contentHash}>
                                        {current.shortContentHash}
                                    </span>
                                </Fact>
                                <Fact term="Role">{current.roleName ?? 'Unspecified'}</Fact>
                                <Fact term="Seniority">{current.seniorityName ?? 'Unspecified'}</Fact>
                                <Fact term="Work mode">
                                    {current.workMode ?? 'Unspecified'}
                                    {current.officeFrequency !== null && <span> ({current.officeFrequency})</span>}
                                </Fact>
                                <Fact term="Locations">
                                    {current.locations.length === 0 ? 'None' : current.locations.join('; ')}
                                </Fact>
                                <Fact term="Languages">
                                    {current.languages.length === 0 ? 'None' : current.languages.join(', ')}
                                </Fact>
                                <Fact term="Versions">
                                    <span className="text-xs text-slate-700">
                                        Adapter {current.adapterVersion}, Parser {current.parserVersion}, Normalizer{' '}
                                        {current.normalizerVersion}, Dict {current.dictionaryVersion}, Policy v
                                        {current.policyVersion}
                                    </span>
                                </Fact>
                            </dl>

                            {current.warnings.length > 0 && (
                                <div className="mt-4 rounded-md border border-amber-200 bg-amber-50 p-3">
                                    <h3 className="text-xs font-semibold uppercase tracking-wide text-amber-900">
                                        Normalizer warnings
                                    </h3>
                                    <ul className="mt-1 list-disc pl-5 text-xs text-amber-900">
                                        {current.warnings.map((warning, index) => (
                                            <li key={`${warning}-${index}`}>{warning}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            <div className="mt-5">
                                <h3 className="text-sm font-semibold text-slate-900">Salary ranges</h3>
                                {current.salaryRanges.length === 0 ? (
                                    <p className="mt-1 text-sm text-slate-600">No salary ranges published on this snapshot.</p>
                                ) : (
                                    <div
                                        role="region"
                                        aria-label="Salary ranges table, scrollable"
                                        tabIndex={0}
                                        className={`mt-2 overflow-x-auto rounded-md border border-slate-200 ${focusRing}`}
                                    >
                                        <table className="min-w-full divide-y divide-slate-200 text-sm">
                                            <caption className="sr-only">
                                                Published or inferred salary ranges with contract, period, and tax basis context.
                                            </caption>
                                            <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                                                <tr>
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        Contract
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        Formatted range
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        Period
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        Tax basis
                                                    </th>
                                                    <th scope="col" className="px-3 py-2 font-medium">
                                                        Certainty
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100">
                                                {current.salaryRanges.map((range) => (
                                                    <tr key={range.id}>
                                                        <th scope="row" className="px-3 py-2 text-left font-medium">
                                                            {range.contractLabel ?? 'Unspecified contract'}
                                                        </th>
                                                        <td className="px-3 py-2">{range.formatted}</td>
                                                        <td className="px-3 py-2">{range.period}</td>
                                                        <td className="px-3 py-2">{range.taxBasis}</td>
                                                        <td className="px-3 py-2">
                                                            {range.isExplicit ? 'Explicit' : 'Inferred (uncertain)'}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>

                            <div className="mt-5">
                                <h3 className="text-sm font-semibold text-slate-900">Taxonomy terms</h3>
                                {Object.keys(current.termsByRelation).length === 0 ? (
                                    <p className="mt-1 text-sm text-slate-600">No taxonomy terms attached to this snapshot.</p>
                                ) : (
                                    <div className="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {Object.entries(current.termsByRelation).map(([relation, terms]) => (
                                            <div key={relation} className="rounded-md border border-slate-200 p-3">
                                                <h4 className="text-xs font-semibold uppercase tracking-wide text-slate-700">
                                                    {relationLabels[relation] ?? relation}
                                                </h4>
                                                <ul className="mt-2 flex flex-col gap-1 text-xs">
                                                    {terms.map((term) => (
                                                        <li key={term.termId} className="flex items-center justify-between gap-2">
                                                            <span>
                                                                <span className="font-medium text-slate-900">
                                                                    {term.displayName}
                                                                </span>{' '}
                                                                <span className="text-slate-600">({term.requirement})</span>
                                                            </span>
                                                            <span className="font-mono text-slate-700">{term.confidence}%</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="mt-5">
                                <h3 className="text-sm font-semibold text-slate-900">Plain-text description</h3>
                                {current.description === null ? (
                                    <p className="mt-1 text-sm text-slate-600">
                                        Description not stored (policy excludes description storage or adapter omitted it).
                                    </p>
                                ) : (
                                    <p className="mt-2 max-h-80 overflow-y-auto whitespace-pre-line rounded-md border border-slate-200 bg-slate-50 p-3 text-sm text-slate-800">
                                        {current.description}
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </section>

                <section aria-labelledby="snapshot-history-heading" className="flex flex-col gap-3">
                    <h2 id="snapshot-history-heading" className="text-lg font-semibold">
                        Snapshot history &amp; change events ({listing.snapshots.length})
                    </h2>

                    {listing.snapshots.length === 0 ? (
                        <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                            No snapshots recorded.
                        </p>
                    ) : (
                        <ol className="flex flex-col gap-4">
                            {listing.snapshots.map((snapshot) => (
                                <li key={snapshot.id} className="rounded-lg border border-slate-200 bg-white p-4">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold text-slate-900">
                                                Snapshot #{snapshot.snapshotNumber}
                                            </span>
                                            {snapshot.isCurrent && (
                                                <span className="rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-900">
                                                    Current
                                                </span>
                                            )}
                                            <span className="font-mono text-xs text-slate-600">
                                                {snapshot.shortContentHash}
                                            </span>
                                        </div>
                                        <span className="text-xs text-slate-600">
                                            Valid <LocalTime value={snapshot.validFrom} /> –{' '}
                                            {snapshot.validTo === null ? 'present' : <LocalTime value={snapshot.validTo} />}
                                        </span>
                                    </div>

                                    <p className="mt-1 text-sm text-slate-800">{snapshot.title}</p>
                                    <p className="mt-1 text-xs text-slate-600">
                                        Adapter {snapshot.adapterVersion} · Parser {snapshot.parserVersion} · Normalizer{' '}
                                        {snapshot.normalizerVersion} · Dict {snapshot.dictionaryVersion} · Hash{' '}
                                        {snapshot.hashVersion} · Policy v{snapshot.policyVersion}
                                    </p>

                                    {snapshot.changes.length > 0 && (
                                        <div className="mt-3 border-t border-slate-100 pt-3">
                                            <h3 className="text-xs font-semibold uppercase tracking-wide text-slate-700">
                                                Changes detected
                                            </h3>
                                            <ul className="mt-2 flex flex-col gap-2 text-xs">
                                                {snapshot.changes.map((change) => (
                                                    <li key={change.id} className="flex flex-wrap items-center gap-2">
                                                        <MaterialityBadge materiality={change.materiality} />
                                                        <span className="font-mono font-medium text-slate-900">
                                                            {change.fieldCode}
                                                        </span>
                                                        <span className="text-slate-700">
                                                            {change.oldValue} → {change.newValue}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ol>
                    )}
                </section>

                <section aria-labelledby="observations-heading" className="flex flex-col gap-3">
                    <h2 id="observations-heading" className="text-lg font-semibold">
                        Recent observations (latest 100)
                    </h2>

                    {listing.observations.length === 0 ? (
                        <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                            No observations recorded.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="Observations table, scrollable"
                            tabIndex={0}
                            className={`overflow-x-auto rounded-lg border border-slate-200 bg-white ${focusRing}`}
                        >
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <caption className="px-4 py-2 text-left text-xs text-slate-600">
                                    Newest checks first, capped at the 100 most recent observations.
                                </caption>
                                <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                                    <tr>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Observed at
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Kind
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Result
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            HTTP status
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Run ID
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Hash
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 text-xs">
                                    {listing.observations.map((obs) => (
                                        <tr key={obs.id}>
                                            <th scope="row" className="px-4 py-2 text-left font-normal">
                                                <LocalTime value={obs.observedAt} />
                                            </th>
                                            <td className="px-4 py-2">{obs.kind}</td>
                                            <td className="px-4 py-2">
                                                <ObservationResultBadge result={obs.result} />
                                            </td>
                                            <td className="px-4 py-2">{obs.httpStatus ?? '—'}</td>
                                            <td className="px-4 py-2 font-mono">{obs.runId}</td>
                                            <td className="px-4 py-2 font-mono">{obs.shortContentHash ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section aria-labelledby="status-events-heading" className="flex flex-col gap-3">
                    <h2 id="status-events-heading" className="text-lg font-semibold">
                        Lifecycle status history ({listing.statusEvents.length})
                    </h2>

                    {listing.statusEvents.length === 0 ? (
                        <p className="rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                            No lifecycle transitions recorded.
                        </p>
                    ) : (
                        <div
                            role="region"
                            aria-label="Status events table, scrollable"
                            tabIndex={0}
                            className={`overflow-x-auto rounded-lg border border-slate-200 bg-white ${focusRing}`}
                        >
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <caption className="sr-only">Append-only listing lifecycle status transitions.</caption>
                                <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                                    <tr>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Occurred at
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Transition
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Reason
                                        </th>
                                        <th scope="col" className="px-4 py-2 font-medium">
                                            Run ID
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 text-xs">
                                    {listing.statusEvents.map((event) => (
                                        <tr key={event.id}>
                                            <th scope="row" className="px-4 py-2 text-left font-normal">
                                                <LocalTime value={event.occurredAt} />
                                            </th>
                                            <td className="px-4 py-2">
                                                {event.fromStatus ?? 'created'} → {event.toStatus}
                                            </td>
                                            <td className="px-4 py-2 font-mono">{event.reasonCode}</td>
                                            <td className="px-4 py-2 font-mono">{event.runId ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}
