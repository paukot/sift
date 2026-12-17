import { Head, Link, usePage } from '@inertiajs/react';
import EmptyState from '@/components/EmptyState';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import AddApplicationButton from '@/components/AddApplicationButton';
import BackLink from '@/components/BackLink';
import ScoreTile from '@/components/ScoreTile';
import { ExternalLink } from 'lucide-react';
import type { ReactNode } from 'react';
import { buttonVariants } from '@/components/ui/button';
import LocalTime from '@/components/LocalTime';
import { LifecycleBadge, MaterialityBadge, ObservationResultBadge } from '@/components/StatusBadges';
import type { ListingDetailPageProps } from '@/contracts/pages';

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
            <dt className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{term}</dt>
            <dd className="text-sm text-foreground">{children}</dd>
        </div>
    );
}

export default function ListingShow({ listing, tracking }: ListingDetailPageProps) {
    const { nav } = usePage().props;
    const current = listing.currentSnapshot;
    const pageTitle = current?.title ?? `Listing ${listing.externalId}`;

    return (
        <>
            <Head title={pageTitle} />

            <BackLink href={nav.listings}>Back to listings</BackLink>

            <header className="rounded-xl border bg-linear-to-b from-card to-card/60 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <ScoreTile score={listing.score} size="lg" />
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-3">
                            <h1 className="text-2xl font-semibold tracking-tight text-balance">{pageTitle}</h1>
                            <LifecycleBadge status={listing.lifecycleStatus} />
                            {listing.employer !== null && listing.employer.block !== null && <BlockedBadge />}
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {listing.employer !== null ? listing.employer.canonicalName : 'Employer not identified'}
                            {listing.employer?.country !== null && listing.employer?.country !== undefined && (
                                <span> ({listing.employer.country})</span>
                            )}
                            {listing.employer?.isAgency === true && <span> · Recruiting agency</span>}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Source attribution:{' '}
                            <Link
                                href={listing.source.urls.show}
                                className="link"
                            >
                                {listing.source.name}
                            </Link>{' '}
                            (<span className="font-mono">{listing.source.code}</span>) · External ID{' '}
                            <span className="font-mono">{listing.externalId}</span>
                            {listing.source.linkBackRequired && <span> · Link-back required by source policy</span>}
                        </p>
                        {listing.application !== null && (
                            <div className="mt-3">
                                <AddApplicationButton application={listing.application} tracking={tracking} />
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {listing.employer !== null && (
                            <BlockCompanyControl
                                employerId={listing.employer.id}
                                employerName={listing.employer.canonicalName}
                                block={listing.employer.block}
                                appearance="button"
                            />
                        )}
                        {listing.canonicalUrl !== null ? (
                            <a
                                href={listing.canonicalUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={buttonVariants({ variant: 'outline' })}
                            >
                                Open on {listing.source.showSourceName ? listing.source.name : 'source site'}
                                <ExternalLink aria-hidden="true" />
                            </a>
                        ) : (
                            <span className="text-xs text-muted-foreground">Original URL scheme unavailable</span>
                        )}
                    </div>
                </div>

                <dl className="mt-5 grid grid-cols-2 gap-4 border-t border-border pt-4 sm:grid-cols-4">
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
                <section aria-labelledby="current-snapshot-heading" className="rounded-xl border bg-card p-5">
                    <h2 id="current-snapshot-heading" className="text-base font-semibold">
                        Current snapshot
                    </h2>

                    {current === null ? (
                        <p className="mt-2 text-sm text-muted-foreground">No snapshot has been stored for this listing yet.</p>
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
                                <Fact term="Seniority">
                                    {current.seniorityNames.length > 0 ? current.seniorityNames.join(', ') : (current.seniorityName ?? 'Unspecified')}
                                </Fact>
                                <Fact term="Work mode">
                                    {current.workModes.length > 0 ? current.workModes.join(', ') : (current.workMode ?? 'Unspecified')}
                                    {current.officeFrequency !== null && <span> ({current.officeFrequency})</span>}
                                </Fact>
                                <Fact term="Locations">
                                    {current.locations.length === 0 ? 'None' : current.locations.join('; ')}
                                </Fact>
                                <Fact term="Languages">
                                    {current.languages.length === 0 ? 'None' : current.languages.join(', ')}
                                </Fact>
                                <Fact term="Versions">
                                    <span className="text-xs text-muted-foreground">
                                        Adapter {current.adapterVersion}, Parser {current.parserVersion}, Normalizer{' '}
                                        {current.normalizerVersion}, Dict {current.dictionaryVersion}, Policy v
                                        {current.policyVersion}
                                    </span>
                                </Fact>
                            </dl>

                            {current.warnings.length > 0 && (
                                <div className="mt-4 rounded-md border border-warning/30 bg-warning/10 p-3">
                                    <h3 className="text-xs font-semibold uppercase tracking-wide text-warning">
                                        Gaps in this listing’s data
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        What Sift could not read, or had to assume, when it saved this listing.
                                    </p>
                                    <ul className="mt-2 flex flex-col gap-2 text-sm">
                                        {current.warnings.map((warning) => (
                                            <li key={`${warning.code}:${warning.title}`}>
                                                <p className="font-medium text-foreground">{warning.title}</p>
                                                {warning.details.length > 0 && (
                                                    <p className="text-foreground/90">
                                                        <span className="text-muted-foreground">Found: </span>
                                                        {warning.details.map((detail, index) => (
                                                            <span key={detail}>
                                                                {index > 0 && ', '}
                                                                <q>{detail}</q>
                                                            </span>
                                                        ))}
                                                    </p>
                                                )}
                                                <p className="text-muted-foreground">{warning.meaning}</p>
                                                <p className="font-mono text-[11px] text-muted-foreground/80">{warning.code}</p>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            <div className="mt-5">
                                <h3 className="text-sm font-semibold text-foreground">Salary ranges</h3>
                                {current.salaryRanges.length === 0 ? (
                                    <p className="mt-1 text-sm text-muted-foreground">No salary ranges published on this snapshot.</p>
                                ) : (
                                    <div
                                        role="region"
                                        aria-label="Salary ranges table, scrollable"
                                        tabIndex={0}
                                        className="relative mt-2 overflow-x-auto rounded-md border border-border"
                                    >
                                        <table className="data-table">
                                            <caption>
                                                Published or inferred salary ranges with contract, period, and tax basis context.
                                            </caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">Contract</th>
                                                    <th scope="col">Formatted range</th>
                                                    <th scope="col">Period</th>
                                                    <th scope="col">Tax basis</th>
                                                    <th scope="col">Certainty</th>
                                                </tr>
                                            </thead>
                                            <tbody>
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
                                <h3 className="text-sm font-semibold text-foreground">Taxonomy terms</h3>
                                {Object.keys(current.termsByRelation).length === 0 ? (
                                    <p className="mt-1 text-sm text-muted-foreground">No taxonomy terms attached to this snapshot.</p>
                                ) : (
                                    <div className="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {Object.entries(current.termsByRelation).map(([relation, terms]) => (
                                            <div key={relation} className="rounded-md border border-border p-3">
                                                <h4 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                    {relationLabels[relation] ?? relation}
                                                </h4>
                                                <ul className="mt-2 flex flex-col gap-1 text-xs">
                                                    {terms.map((term) => (
                                                        <li key={term.termId} className="flex items-center justify-between gap-2">
                                                            <span>
                                                                <span className="font-medium text-foreground">
                                                                    {term.displayName}
                                                                </span>{' '}
                                                                <span className="text-muted-foreground">({term.requirement})</span>
                                                            </span>
                                                            <span className="font-mono text-muted-foreground">{term.confidence}%</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="mt-5">
                                <h3 className="text-sm font-semibold text-foreground">Plain-text description</h3>
                                {current.description === null ? (
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Description not stored (policy excludes description storage or adapter omitted it).
                                    </p>
                                ) : (
                                    <p className="mt-2 max-h-80 overflow-y-auto whitespace-pre-line rounded-md border border-border bg-muted/40 p-3 text-sm text-foreground/90">
                                        {current.description}
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </section>

                <section aria-labelledby="snapshot-history-heading" className="flex flex-col gap-3">
                    <h2 id="snapshot-history-heading" className="text-base font-semibold">
                        Snapshot history &amp; change events ({listing.snapshots.length})
                    </h2>

                    {listing.snapshots.length === 0 ? (
                        <EmptyState title="No snapshots recorded." />
                    ) : (
                        <ol className="flex flex-col gap-4">
                            {listing.snapshots.map((snapshot) => (
                                <li key={snapshot.id} className="rounded-xl border bg-card p-5">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold text-foreground">
                                                Snapshot #{snapshot.snapshotNumber}
                                            </span>
                                            {snapshot.isCurrent && (
                                                <span className="rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                                    Current
                                                </span>
                                            )}
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {snapshot.shortContentHash}
                                            </span>
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            Valid <LocalTime value={snapshot.validFrom} /> –{' '}
                                            {snapshot.validTo === null ? 'present' : <LocalTime value={snapshot.validTo} />}
                                        </span>
                                    </div>

                                    <p className="mt-1 text-sm text-foreground/90">{snapshot.title}</p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Adapter {snapshot.adapterVersion} · Parser {snapshot.parserVersion} · Normalizer{' '}
                                        {snapshot.normalizerVersion} · Dict {snapshot.dictionaryVersion} · Hash{' '}
                                        {snapshot.hashVersion} · Policy v{snapshot.policyVersion}
                                    </p>

                                    {snapshot.changes.length > 0 && (
                                        <div className="mt-3 border-t border-border pt-3">
                                            <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                                Changes detected
                                            </h3>
                                            <ul className="mt-2 flex flex-col gap-2 text-xs">
                                                {snapshot.changes.map((change) => (
                                                    <li key={change.id} className="flex flex-wrap items-center gap-2">
                                                        <MaterialityBadge materiality={change.materiality} />
                                                        <span className="font-mono font-medium text-foreground">
                                                            {change.fieldCode}
                                                        </span>
                                                        <span className="min-w-0 break-all text-muted-foreground">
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
                    <h2 id="observations-heading" className="text-base font-semibold">
                        Recent observations (latest 100)
                    </h2>

                    {listing.observations.length === 0 ? (
                        <EmptyState title="No observations recorded." />
                    ) : (
                        <div
                            role="region"
                            aria-label="Observations table, scrollable"
                            tabIndex={0}
                            className="relative overflow-x-auto rounded-xl border bg-card"
                        >
                            <table className="data-table">
                                <caption>
                                    Newest checks first, capped at the 100 most recent observations.
                                </caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Observed at</th>
                                        <th scope="col">Kind</th>
                                        <th scope="col">Result</th>
                                        <th scope="col">HTTP status</th>
                                        <th scope="col">Run ID</th>
                                        <th scope="col">Hash</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border text-xs">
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
                    <h2 id="status-events-heading" className="text-base font-semibold">
                        Lifecycle status history ({listing.statusEvents.length})
                    </h2>

                    {listing.statusEvents.length === 0 ? (
                        <EmptyState title="No lifecycle transitions recorded." />
                    ) : (
                        <div
                            role="region"
                            aria-label="Status events table, scrollable"
                            tabIndex={0}
                            className="relative overflow-x-auto rounded-xl border bg-card"
                        >
                            <table className="data-table">
                                <caption>Append-only listing lifecycle status transitions.</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Occurred at</th>
                                        <th scope="col">Transition</th>
                                        <th scope="col">Reason</th>
                                        <th scope="col">Run ID</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border text-xs">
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
