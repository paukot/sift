import { Head, Link, router, usePage } from '@inertiajs/react';
import BlockedBadge from '@/components/BlockedBadge';
import SortableHeader from '@/components/SortableHeader';
import EmptyState from '@/components/EmptyState';
import { BriefcaseBusiness, ChevronLeft, ChevronRight, ExternalLink, ListFilter, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import LocalTime from '@/components/LocalTime';
import { cn } from '@/lib/utils';
import PageHeader from '@/components/PageHeader';
import ScoreTile from '@/components/ScoreTile';
import { LifecycleBadge } from '@/components/StatusBadges';
import type { ListingSummaryRow, ListingsIndexPageProps } from '@/contracts/pages';
import { Button, buttonVariants } from '@/components/ui/button';

function SalarySummaryList({ listing }: { listing: ListingSummaryRow }) {
    if (listing.salaries.length === 0) {
        return <span className="text-muted-foreground">Not published</span>;
    }

    return (
        <ul className="flex flex-col gap-1 text-xs">
            {listing.salaries.map((salary) => (
                <li key={salary.id} className="flex flex-col">
                    <span className="font-medium text-foreground">
                        {salary.contractLabel !== null ? `${salary.contractLabel}: ` : ''}
                        {salary.formatted}
                    </span>
                    <span className="text-muted-foreground">{salary.isExplicit ? 'Explicitly stated' : 'Inferred'}</span>
                </li>
            ))}
        </ul>
    );
}

function ListingTableRow({ listing }: { listing: ListingSummaryRow }) {
    const siteName = listing.showSourceName ? listing.sourceName : 'source site';

    return (
        <tr>
            <th scope="row">
                <div className="flex items-start gap-3">
                    <div className="min-w-0">
                        <div className="flex items-center gap-1.5">
                            <Link href={listing.urls.show} className="link">
                                {listing.title}
                            </Link>
                            {listing.canonicalUrl !== null && (
                                <a
                                    href={listing.canonicalUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label={`Open ${listing.title} on ${siteName}`}
                                    title={`Open on ${siteName}`}
                                    className={cn(buttonVariants({ variant: 'ghost', size: 'icon-xs' }), 'size-5 shrink-0')}
                                >
                                    <ExternalLink aria-hidden="true" />
                                </a>
                            )}
                        </div>
                        {listing.employerName !== null && (
                            <div className="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground">
                                <span>{listing.employerName}</span>
                                {listing.block !== null && <BlockedBadge />}
                            </div>
                        )}
                        <div className="mt-0.5 font-mono text-[11px] text-muted-foreground/80">{listing.externalId}</div>
                    </div>
                </div>
            </th>
            <td>
                <ScoreTile score={listing.score} size="sm" />
            </td>
            <td>
                {listing.urls.source !== null ? (
                    <Link href={listing.urls.source} className="text-sm link">
                        {listing.sourceName}
                    </Link>
                ) : (
                    <span>{listing.sourceName}</span>
                )}
                <div className="text-xs text-muted-foreground">{listing.sourceCode}</div>
            </td>
            <td>
                <LifecycleBadge status={listing.lifecycleStatus} />
                {listing.missingRunCount > 0 && (
                    <div className="mt-1 text-xs text-muted-foreground">{listing.missingRunCount} missing runs</div>
                )}
            </td>
            <td className="text-xs text-muted-foreground">
                <div>{listing.workMode ?? 'Work mode unspecified'}</div>
                {listing.seniorityName !== null && <div className="mt-0.5">{listing.seniorityName}</div>}
                {listing.locations.length > 0 && (
                    <div className="mt-0.5 text-muted-foreground">{listing.locations.join(', ')}</div>
                )}
            </td>
            <td>
                <SalarySummaryList listing={listing} />
            </td>
            <td className="text-xs text-muted-foreground">
                <LocalTime value={listing.publishedAt ?? listing.lastSeenAt} />
                {listing.publishedAt === null && <div className="mt-0.5">last seen</div>}
            </td>
            <td className="text-xs text-muted-foreground">
                <LocalTime value={listing.lastSeenAt} />
                <div className="mt-1 text-muted-foreground">
                    {listing.snapshotCount} {listing.snapshotCount === 1 ? 'snapshot' : 'snapshots'}
                </div>
            </td>
        </tr>
    );
}

export default function ListingsIndex({ filters, sort, listings, options }: ListingsIndexPageProps) {
    const { url, props } = usePage();
    const { auth, nav } = props;
    const timezone = auth.user?.timezone ?? 'UTC';

    const [formFilters, setFormFilters] = useState(filters);

    /** Filtering keeps the order chosen in the column headings. */
    const sortQuery = (): Record<string, string> => {
        const params = new URL(url, window.location.origin).searchParams;
        const query: Record<string, string> = {};

        for (const key of ['sort', 'dir']) {
            const value = params.get(key);

            if (value !== null) {
                query[key] = value;
            }
        }

        return query;
    };

    const submitFilters = (next: typeof formFilters) => {
        const query: Record<string, string> = {};

        for (const [key, value] of Object.entries(next)) {
            if (value.trim() !== '') {
                query[key] = value.trim();
            }
        }

        router.get(nav.listings, { ...query, ...sortQuery() }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        submitFilters(formFilters);
    };

    const handleReset = () => {
        const cleared = {
            source: '',
            status: '',
            q: '',
            work_mode: '',
            seniority: '',
            has_salary: '',
            show_blocked: '',
            min_score: '',
        };
        setFormFilters(cleared);
        router.get(nav.listings, sortQuery(), { preserveState: true, preserveScroll: true, replace: true });
    };

    const hasActiveFilters = Object.values(filters).some((value) => value !== '');

    return (
        <>
            <Head title="Listings" />
            <PageHeader
                title="Listings"
                icon={BriefcaseBusiness}
                description={`Every tracked listing; click a column heading to sort. Page ${listings.page}, up to ${listings.perPage} per page.`}
            />

            <form
                onSubmit={handleSubmit}
                aria-label="Filter listings"
                className="rounded-xl border bg-card p-5"
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label htmlFor="filter-q" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Title or employer
                        </label>
                        <input
                            id="filter-q"
                            name="q"
                            type="search"
                            value={formFilters.q}
                            onChange={(event) => setFormFilters({ ...formFilters, q: event.target.value })}
                            placeholder="e.g. PHP or Acme"
                            className="mt-1 w-full field"
                        />
                    </div>

                    <div>
                        <label htmlFor="filter-source" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Source
                        </label>
                        <select
                            id="filter-source"
                            name="source"
                            value={formFilters.source}
                            onChange={(event) => setFormFilters({ ...formFilters, source: event.target.value })}
                            className="mt-1 w-full field"
                        >
                            <option value="">All sources</option>
                            {options.sources.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="filter-status" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Lifecycle status
                        </label>
                        <select
                            id="filter-status"
                            name="status"
                            value={formFilters.status}
                            onChange={(event) => setFormFilters({ ...formFilters, status: event.target.value })}
                            className="mt-1 w-full field"
                        >
                            <option value="">All statuses</option>
                            {options.statuses.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="filter-work-mode" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Work mode
                        </label>
                        <select
                            id="filter-work-mode"
                            name="work_mode"
                            value={formFilters.work_mode}
                            onChange={(event) => setFormFilters({ ...formFilters, work_mode: event.target.value })}
                            className="mt-1 w-full field"
                        >
                            <option value="">Any work mode</option>
                            {options.workModes.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="filter-seniority" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Seniority
                        </label>
                        <select
                            id="filter-seniority"
                            name="seniority"
                            value={formFilters.seniority}
                            onChange={(event) => setFormFilters({ ...formFilters, seniority: event.target.value })}
                            className="mt-1 w-full field"
                        >
                            <option value="">Any seniority</option>
                            {options.seniorities.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="filter-min-score" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Minimum score
                        </label>
                        <input
                            id="filter-min-score"
                            name="min_score"
                            type="number"
                            inputMode="numeric"
                            min={1}
                            max={100}
                            value={formFilters.min_score}
                            onChange={(event) => setFormFilters({ ...formFilters, min_score: event.target.value })}
                            placeholder="e.g. 70"
                            className="mt-1 w-full field"
                        />
                    </div>

                    <div>
                        <label htmlFor="filter-salary" className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                            Salary disclosure
                        </label>
                        <select
                            id="filter-salary"
                            name="has_salary"
                            value={formFilters.has_salary}
                            onChange={(event) => setFormFilters({ ...formFilters, has_salary: event.target.value })}
                            className="mt-1 w-full field"
                        >
                            <option value="">All listings</option>
                            {options.salaryPresence.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                <label className="mt-4 flex w-fit items-center gap-1.5 text-sm">
                    <input
                        type="checkbox"
                        name="show_blocked"
                        checked={formFilters.show_blocked === '1'}
                        onChange={(event) => setFormFilters({ ...formFilters, show_blocked: event.target.checked ? '1' : '' })}
                        className="size-4 rounded accent-primary"
                    />
                    Show blocked companies
                </label>

                <div className="mt-4 flex flex-wrap items-center gap-3">
                    <Button type="submit">
                        <ListFilter aria-hidden="true" />
                        Apply filters
                    </Button>
                    {hasActiveFilters && (
                        <Button type="button" variant="ghost" onClick={handleReset}>
                            <X aria-hidden="true" />
                            Reset filters
                        </Button>
                    )}
                </div>
            </form>

            {listings.items.length === 0 ? (
                <EmptyState className="mt-6" title="No listings match the current filters." />
            ) : (
                <div
                    role="region"
                    aria-label="Listings table, scrollable"
                    tabIndex={0}
                    className="relative mt-6 overflow-x-auto rounded-xl border bg-card"
                >
                    <table className="data-table">
                        <caption>
                            Canonical tracked listings. Times are shown in {timezone}.
                        </caption>
                        <thead>
                            <tr>
                                <SortableHeader column="title" label="Title" sort={sort} />
                                <SortableHeader column="score" label="Score" sort={sort} firstDirection="desc" />
                                <SortableHeader column="source" label="Source" sort={sort} />
                                <SortableHeader column="status" label="Status" sort={sort} />
                                <th scope="col">Details</th>
                                <SortableHeader column="salary" label="Salary" sort={sort} />
                                <SortableHeader column="published" label="Published" sort={sort} />
                                <SortableHeader column="last_seen" label="Last seen" sort={sort} />
                            </tr>
                        </thead>
                        <tbody>
                            {listings.items.map((listing) => (
                                <ListingTableRow key={listing.id} listing={listing} />
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {(listings.previousUrl !== null || listings.nextUrl !== null) && (
                <nav aria-label="Listings pages" className="mt-4 flex gap-3">
                    {listings.previousUrl !== null && (
                        <Link href={listings.previousUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                            <ChevronLeft aria-hidden="true" />
                            Previous page
                        </Link>
                    )}
                    {listings.nextUrl !== null && (
                        <Link href={listings.nextUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                            Next page
                            <ChevronRight aria-hidden="true" />
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
