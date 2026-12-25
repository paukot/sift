import { Head, Link, usePage } from '@inertiajs/react';
import { ExternalLink, TriangleAlert } from 'lucide-react';
import AddApplicationButton from '@/components/AddApplicationButton';
import BackLink from '@/components/BackLink';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import { FactItem, FactList } from '@/components/FactList';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import ScoreTile from '@/components/ScoreTile';
import SectionedPage from '@/components/SectionedPage';
import SectionHeader from '@/components/SectionHeader';
import { LifecycleBadge, MaterialityBadge, ObservationResultBadge, StatusPill } from '@/components/StatusBadges';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { buttonVariants } from '@/components/ui/button';
import type { ListingDetailPageProps } from '@/contracts/pages';
import { cn } from '@/lib/utils';

const relationLabels: Record<string, string> = {
    role: 'Roles',
    skill: 'Skills & technologies',
    seniority: 'Seniority',
    language: 'Languages',
    location: 'Locations',
    contract: 'Contracts',
};

export default function ListingShow({ listing, tracking }: ListingDetailPageProps) {
    const { nav } = usePage().props;
    const current = listing.currentSnapshot;
    const pageTitle = current?.title ?? `Listing ${listing.externalId}`;

    return (
        <>
            <Head title={pageTitle} />

            <div className="flex flex-col gap-3">
                <BackLink href={nav.listings}>Back to listings</BackLink>

                <div className="flex flex-col gap-5 sm:flex-row sm:items-start">
                    <ScoreTile score={listing.score} size="lg" applied={listing.isApplied} />
                    <div className="min-w-0 flex-1">
                        <PageHeader
                            title={pageTitle}
                            description={
                                <>
                                    {listing.employer !== null ? listing.employer.canonicalName : 'Employer not identified'}
                                    {listing.employer?.country !== null && listing.employer?.country !== undefined && (
                                        <span className="text-muted-foreground"> ({listing.employer.country})</span>
                                    )}
                                    {listing.employer?.isAgency === true && <span className="text-muted-foreground"> · Recruiting agency</span>}
                                </>
                            }
                            actions={
                                <>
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
                                    {listing.application !== null && (
                                        <AddApplicationButton application={listing.application} tracking={tracking} />
                                    )}
                                    {listing.employer !== null && (
                                        <BlockCompanyControl
                                            employerId={listing.employer.id}
                                            employerName={listing.employer.canonicalName}
                                            block={listing.employer.block}
                                            appearance="button"
                                        />
                                    )}
                                </>
                            }
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                <LifecycleBadge status={listing.lifecycleStatus} />
                                {listing.employer !== null && listing.employer.block !== null && <BlockedBadge />}
                            </div>
                            <p className="text-xs leading-5 text-muted-foreground">
                                Source attribution:{' '}
                                <Link href={listing.source.urls.show} className="link">
                                    {listing.source.name}
                                </Link>{' '}
                                (<span className="font-mono">{listing.source.code}</span>) · External ID{' '}
                                <span className="font-mono">{listing.externalId}</span>
                                {listing.source.linkBackRequired && <span> · Link-back required by source policy</span>}
                            </p>
                        </PageHeader>
                    </div>
                </div>
            </div>

            <FactList columns={4} className="rounded-xl border border-border p-5">
                <FactItem term="First seen">
                    <LocalTime value={listing.firstSeenAt} />
                </FactItem>
                <FactItem term="Last seen">
                    <LocalTime value={listing.lastSeenAt} />
                </FactItem>
                <FactItem term="Last checked">
                    <LocalTime value={listing.lastCheckedAt} empty="Never" />
                </FactItem>
                <FactItem term="Last detail fetch">
                    <LocalTime value={listing.lastDetailFetchedAt} empty="None" />
                </FactItem>
                <FactItem term="Published at">
                    <LocalTime value={listing.publishedAt} empty="Not reported" />
                </FactItem>
                <FactItem term="Expires at">
                    <LocalTime value={listing.expiresAt} empty="Not reported" />
                </FactItem>
                <FactItem term="Missing consecutive runs">{listing.missingRunCount}</FactItem>
                <FactItem term="Removed / Reactivated">
                    {listing.removedAt === null && listing.reactivatedAt === null ? (
                        '—'
                    ) : (
                        <span className="flex flex-col text-xs leading-5">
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
                </FactItem>
            </FactList>

            <SectionedPage
                sections={[
                    { id: 'current-snapshot-heading', label: 'Current snapshot' },
                    { id: 'snapshot-history-heading', label: 'Snapshot history' },
                    { id: 'observations-heading', label: 'Observations' },
                    { id: 'status-events-heading', label: 'Lifecycle history' },
                ]}
            >
                <section
                    aria-labelledby="current-snapshot-heading"
                    className="flex flex-col gap-6"
                >
                    <SectionHeader id="current-snapshot-heading" title="Current snapshot" />

                    {current === null ? (
                        <p className="text-sm leading-6 text-muted-foreground">No snapshot has been stored for this listing yet.</p>
                    ) : (
                        <>
                            <FactList columns={3}>
                                <FactItem term="Snapshot">
                                    #{current.snapshotNumber} (valid from <LocalTime value={current.validFrom} />)
                                </FactItem>
                                <FactItem term="Normalized title">{current.normalizedTitle}</FactItem>
                                <FactItem term="Content hash" mono>
                                    <span title={current.contentHash}>{current.shortContentHash}</span>
                                </FactItem>
                                <FactItem term="Role">{current.roleName ?? 'Unspecified'}</FactItem>
                                <FactItem term="Seniority">
                                    {current.seniorityNames.length > 0 ? current.seniorityNames.join(', ') : (current.seniorityName ?? 'Unspecified')}
                                </FactItem>
                                <FactItem term="Work mode">
                                    {current.workModes.length > 0 ? current.workModes.join(', ') : (current.workMode ?? 'Unspecified')}
                                    {current.officeFrequency !== null && <span> ({current.officeFrequency})</span>}
                                </FactItem>
                                <FactItem term="Locations">
                                    {current.locations.length === 0 ? 'None' : current.locations.join('; ')}
                                </FactItem>
                                <FactItem term="Languages">
                                    {current.languages.length === 0 ? 'None' : current.languages.join(', ')}
                                </FactItem>
                                <FactItem term="Versions">
                                    <span className="text-xs leading-5 text-muted-foreground">
                                        Adapter {current.adapterVersion}, Parser {current.parserVersion}, Normalizer{' '}
                                        {current.normalizerVersion}, Dict {current.dictionaryVersion}, Policy v
                                        {current.policyVersion}
                                    </span>
                                </FactItem>
                            </FactList>

                            {current.warnings.length > 0 && (
                                <Alert variant="warning">
                                    <TriangleAlert aria-hidden="true" />
                                    <AlertTitle>Gaps in this listing’s data</AlertTitle>
                                    <AlertDescription className="flex flex-col gap-3">
                                        <p className="text-xs leading-5 text-muted-foreground">
                                            What Sift could not read, or had to assume, when it saved this listing.
                                        </p>
                                        <ul className="flex flex-col gap-3 text-sm">
                                            {current.warnings.map((warning) => (
                                                <li key={`${warning.code}:${warning.title}`} className="flex flex-col gap-0.5">
                                                    <p className="font-medium text-foreground">{warning.title}</p>
                                                    {warning.details.length > 0 && (
                                                        <p className="text-foreground-secondary">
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
                                                    <p className="font-mono text-xs text-muted-foreground">{warning.code}</p>
                                                </li>
                                            ))}
                                        </ul>
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="flex flex-col gap-2">
                                <h3 className="text-base font-semibold text-foreground">Salary ranges</h3>
                                {current.salaryRanges.length === 0 ? (
                                    <p className="text-sm leading-6 text-muted-foreground">No salary ranges published on this snapshot.</p>
                                ) : (
                                    <DataTable
                                        embedded
                                        density="compact"
                                        label="Salary ranges table, scrollable"
                                        caption="Published or inferred salary ranges with contract, period, and tax basis context."
                                    >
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
                                                    <th scope="row" className="font-medium text-foreground">
                                                        {range.contractLabel ?? 'Unspecified contract'}
                                                    </th>
                                                    <td className="num text-[13px] text-foreground">{range.formatted}</td>
                                                    <td>{range.period}</td>
                                                    <td>{range.taxBasis}</td>
                                                    <td>{range.isExplicit ? 'Explicit' : 'Inferred (uncertain)'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </DataTable>
                                )}
                            </div>

                            <div className="flex flex-col gap-2">
                                <h3 className="text-base font-semibold text-foreground">Taxonomy terms</h3>
                                {Object.keys(current.termsByRelation).length === 0 ? (
                                    <p className="text-sm leading-6 text-muted-foreground">No taxonomy terms attached to this snapshot.</p>
                                ) : (
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        {Object.entries(current.termsByRelation).map(([relation, terms]) => (
                                            <div key={relation} className={cn('rounded-lg border border-border-subtle p-4', terms.length > 8 && 'sm:col-span-full')}>
                                                <h4 className="eyebrow">{relationLabels[relation] ?? relation}</h4>
                                                <ul className={cn('mt-2.5 grid gap-x-10 gap-y-1.5 text-xs leading-5', terms.length > 8 && 'sm:grid-cols-2')}>
                                                    {terms.map((term) => (
                                                        <li key={term.termId} className="flex items-center justify-between gap-2">
                                                            <span>
                                                                <span className="font-medium text-foreground">{term.displayName}</span>{' '}
                                                                <span className="text-muted-foreground">({term.requirement})</span>
                                                            </span>
                                                            <span className="num text-muted-foreground">{term.confidence}%</span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-col gap-2">
                                <h3 className="text-base font-semibold text-foreground">Plain-text description</h3>
                                {current.description === null ? (
                                    <p className="text-sm leading-6 text-muted-foreground">
                                        Description not stored (policy excludes description storage or adapter omitted it).
                                    </p>
                                ) : (
                                    <p className="max-h-96 max-w-[70ch] overflow-y-auto whitespace-pre-line rounded-lg bg-surface-subtle p-4 text-[0.9375rem] leading-7 text-foreground-secondary">
                                        {current.description}
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                </section>

                <section aria-labelledby="snapshot-history-heading" className="flex flex-col gap-4">
                    <SectionHeader
                        id="snapshot-history-heading"
                        title={`Snapshot history & change events (${listing.snapshots.length})`}
                    />

                    {listing.snapshots.length === 0 ? (
                        <EmptyState title="No snapshots recorded." />
                    ) : (
                        <ol className="divide-y divide-border rounded-xl border border-border bg-card">
                            {listing.snapshots.map((snapshot) => (
                                <li key={snapshot.id} className="flex flex-col gap-3 p-5">
                                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold text-foreground">
                                                Snapshot #{snapshot.snapshotNumber}
                                            </span>
                                            {snapshot.isCurrent && <StatusPill tone="primary">Current</StatusPill>}
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {snapshot.shortContentHash}
                                            </span>
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            Valid <LocalTime value={snapshot.validFrom} /> –{' '}
                                            {snapshot.validTo === null ? 'present' : <LocalTime value={snapshot.validTo} />}
                                        </span>
                                    </div>

                                    <p className="text-sm text-foreground-secondary">{snapshot.title}</p>
                                    <p className="text-xs leading-5 text-muted-foreground">
                                        Adapter {snapshot.adapterVersion} · Parser {snapshot.parserVersion} · Normalizer{' '}
                                        {snapshot.normalizerVersion} · Dict {snapshot.dictionaryVersion} · Hash{' '}
                                        {snapshot.hashVersion} · Policy v{snapshot.policyVersion}
                                    </p>

                                    {snapshot.changes.length > 0 && (
                                        <div className="flex flex-col gap-2 border-t border-border-subtle pt-3">
                                            <h3 className="eyebrow">Changes detected</h3>
                                            <ul className="flex flex-col gap-2 text-xs leading-5">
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

                <section aria-labelledby="observations-heading" className="flex flex-col gap-4">
                    <SectionHeader id="observations-heading" title="Recent observations (latest 100)" />

                    {listing.observations.length === 0 ? (
                        <EmptyState title="No observations recorded." />
                    ) : (
                        <DataTable
                            density="compact"
                            label="Observations table, scrollable"
                            caption="Newest checks first, capped at the 100 most recent observations."
                        >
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
                            <tbody>
                                {listing.observations.map((obs) => (
                                    <tr key={obs.id}>
                                        <th scope="row" className="whitespace-nowrap">
                                            <LocalTime value={obs.observedAt} />
                                        </th>
                                        <td>{obs.kind}</td>
                                        <td>
                                            <ObservationResultBadge result={obs.result} />
                                        </td>
                                        <td className="num text-[13px]">{obs.httpStatus ?? '—'}</td>
                                        <td className="font-mono text-xs">{obs.runId}</td>
                                        <td className="font-mono text-xs">{obs.shortContentHash ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </DataTable>
                    )}
                </section>

                <section aria-labelledby="status-events-heading" className="flex flex-col gap-4">
                    <SectionHeader
                        id="status-events-heading"
                        title={`Lifecycle status history (${listing.statusEvents.length})`}
                    />

                    {listing.statusEvents.length === 0 ? (
                        <EmptyState title="No lifecycle transitions recorded." />
                    ) : (
                        <DataTable
                            density="compact"
                            label="Status events table, scrollable"
                            caption="Append-only listing lifecycle status transitions."
                        >
                            <thead>
                                <tr>
                                    <th scope="col">Occurred at</th>
                                    <th scope="col">Transition</th>
                                    <th scope="col">Reason</th>
                                    <th scope="col">Run ID</th>
                                </tr>
                            </thead>
                            <tbody>
                                {listing.statusEvents.map((event) => (
                                    <tr key={event.id}>
                                        <th scope="row" className="whitespace-nowrap">
                                            <LocalTime value={event.occurredAt} />
                                        </th>
                                        <td>
                                            {event.fromStatus ?? 'created'} → {event.toStatus}
                                        </td>
                                        <td className="font-mono text-xs">{event.reasonCode}</td>
                                        <td className="font-mono text-xs">{event.runId ?? '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </DataTable>
                    )}
                </section>
            </SectionedPage>
        </>
    );
}
