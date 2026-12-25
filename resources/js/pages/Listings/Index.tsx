import { Head, Link, router, usePage } from '@inertiajs/react';
import { BriefcaseBusiness, ExternalLink, ListFilter, SlidersHorizontal, X } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import BlockedBadge from '@/components/BlockedBadge';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import ScoreTile from '@/components/ScoreTile';
import SortableHeader from '@/components/SortableHeader';
import { LifecycleBadge } from '@/components/StatusBadges';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { ListingSummaryRow, ListingsIndexPageProps } from '@/contracts/pages';
import { cn } from '@/lib/utils';

function SalarySummaryList({ listing }: { listing: ListingSummaryRow }) {
    if (listing.salaries.length === 0) {
        return <span className="text-muted-foreground">Not published</span>;
    }

    return (
        <ul className="flex min-w-32 flex-col gap-1.5 text-xs leading-5">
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
                <div className="flex min-w-48 flex-col gap-1">
                    <div className="flex items-center gap-1.5">
                        <Link href={listing.urls.show} className="link-title">
                            {listing.title}
                        </Link>
                        {listing.canonicalUrl !== null && (
                            <a
                                href={listing.canonicalUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label={`Open ${listing.title} on ${siteName}`}
                                title={`Open on ${siteName}`}
                                className={cn(buttonVariants({ variant: 'ghost', size: 'icon-xs' }), 'size-6 shrink-0')}
                            >
                                <ExternalLink aria-hidden="true" />
                            </a>
                        )}
                    </div>
                    {listing.employerName !== null && (
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs leading-5 text-muted-foreground">
                            <span>{listing.employerName}</span>
                            {listing.block !== null && <BlockedBadge />}
                        </div>
                    )}
                    <div className="font-mono text-xs leading-5 text-muted-foreground">{listing.externalId}</div>
                </div>
            </th>
            <td>
                <ScoreTile score={listing.score} size="sm" applied={listing.isApplied} />
            </td>
            <td>
                {listing.urls.source !== null ? (
                    <Link href={listing.urls.source} className="link-title font-normal">
                        {listing.sourceName}
                    </Link>
                ) : (
                    <span className="text-foreground">{listing.sourceName}</span>
                )}
                <div className="mt-0.5 font-mono text-xs text-muted-foreground">{listing.sourceCode}</div>
            </td>
            <td>
                <div className="flex flex-col gap-1">
                    <LifecycleBadge status={listing.lifecycleStatus} />
                    {listing.missingRunCount > 0 && (
                        <div className="text-xs leading-5 text-muted-foreground">{listing.missingRunCount} missing runs</div>
                    )}
                </div>
            </td>
            <td className="text-xs leading-5 text-muted-foreground">
                <div className="text-foreground-secondary">{listing.workMode ?? 'Work mode unspecified'}</div>
                {listing.seniorityName !== null && <div className="mt-0.5">{listing.seniorityName}</div>}
                {listing.locations.length > 0 && <div className="mt-0.5">{listing.locations.join(', ')}</div>}
            </td>
            <td>
                <SalarySummaryList listing={listing} />
            </td>
            <td className="text-xs leading-5 text-muted-foreground">
                <LocalTime value={listing.publishedAt ?? listing.lastSeenAt} />
                {listing.publishedAt === null && <div className="mt-0.5">last seen</div>}
            </td>
            <td className="text-xs leading-5 text-muted-foreground">
                <LocalTime value={listing.lastSeenAt} />
                <div className="mt-0.5">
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
    const moreFiltersId = useId();
    const [showsMore, setShowsMore] = useState(false);

    /** Filtering keeps the order chosen in the column headings and the rows per page. */
    const sortQuery = (): Record<string, string> => {
        const params = new URL(url, window.location.origin).searchParams;
        const query: Record<string, string> = {};

        for (const key of ['sort', 'dir']) {
            const value = params.get(key);

            if (value !== null) {
                query[key] = value;
            }
        }

        query.per_page = String(listings.pagination.perPage);

        return query;
    };

    const submitFilters = (next: typeof formFilters) => {
        const query: Record<string, string> = {};

        for (const [key, value] of Object.entries(next)) {
            if (value.trim() !== '') {
                query[key] = value.trim();
            }
        }

        router.get(
            nav.listings,
            { ...query, ...sortQuery() },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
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

    const foldedCount = Object.entries(filters).filter(([key, value]) => key !== 'q' && key !== 'show_blocked' && value !== '').length;
    const hasActiveFilters = Object.values(filters).some((value) => value !== '');

    return (
        <>
            <Head title="Listings" />
            <PageHeader
                title="Listings"
                icon={BriefcaseBusiness}
                description={`Every tracked listing; click a column heading to sort. Up to ${listings.pagination.perPage} per page.`}
            />

            <form
                onSubmit={handleSubmit}
                aria-label="Filter listings"
                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:p-5"
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="flex items-end gap-2 max-lg:col-span-full">
                        <div className="min-w-0 flex-1">
                            <FormField label="Title or employer" htmlFor="filter-q">
                                <Input
                                    id="filter-q"
                                    name="q"
                                    type="search"
                                    value={formFilters.q}
                                    onChange={(event) => setFormFilters({ ...formFilters, q: event.target.value })}
                                    placeholder="e.g. PHP or Acme"
                                />
                            </FormField>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            aria-expanded={showsMore}
                            aria-controls={moreFiltersId}
                            onClick={() => setShowsMore(!showsMore)}
                            className="lg:hidden"
                        >
                            <SlidersHorizontal aria-hidden="true" />
                            Filters
                            {foldedCount > 0 && <span className="num text-primary">({foldedCount})</span>}
                        </Button>
                    </div>

                    {/* One grid with the search field from lg up; folded away behind the button below it. */}
                    <div id={moreFiltersId} className={cn('lg:contents', showsMore ? 'contents' : 'max-lg:hidden')}>
                        <FormField label="Source" htmlFor="filter-source">
                            <NativeSelect
                                id="filter-source"
                                name="source"
                                className="w-full"
                                value={formFilters.source}
                                onChange={(event) => setFormFilters({ ...formFilters, source: event.target.value })}
                            >
                                <NativeSelectOption value="">All sources</NativeSelectOption>
                                {options.sources.map((option) => (
                                    <NativeSelectOption key={option.value} value={option.value}>
                                        {option.label}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>

                        <FormField label="Lifecycle status" htmlFor="filter-status">
                            <NativeSelect
                                id="filter-status"
                                name="status"
                                className="w-full"
                                value={formFilters.status}
                                onChange={(event) => setFormFilters({ ...formFilters, status: event.target.value })}
                            >
                                <NativeSelectOption value="">All statuses</NativeSelectOption>
                                {options.statuses.map((option) => (
                                    <NativeSelectOption key={option.value} value={option.value}>
                                        {option.label}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>

                        <FormField label="Work mode" htmlFor="filter-work-mode">
                            <NativeSelect
                                id="filter-work-mode"
                                name="work_mode"
                                className="w-full"
                                value={formFilters.work_mode}
                                onChange={(event) => setFormFilters({ ...formFilters, work_mode: event.target.value })}
                            >
                                <NativeSelectOption value="">Any work mode</NativeSelectOption>
                                {options.workModes.map((option) => (
                                    <NativeSelectOption key={option.value} value={option.value}>
                                        {option.label}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>

                        <FormField label="Seniority" htmlFor="filter-seniority">
                            <NativeSelect
                                id="filter-seniority"
                                name="seniority"
                                className="w-full"
                                value={formFilters.seniority}
                                onChange={(event) => setFormFilters({ ...formFilters, seniority: event.target.value })}
                            >
                                <NativeSelectOption value="">Any seniority</NativeSelectOption>
                                {options.seniorities.map((option) => (
                                    <NativeSelectOption key={option.value} value={option.value}>
                                        {option.label}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>

                        <FormField label="Minimum score" htmlFor="filter-min-score">
                            <Input
                                id="filter-min-score"
                                name="min_score"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                max={100}
                                value={formFilters.min_score}
                                onChange={(event) => setFormFilters({ ...formFilters, min_score: event.target.value })}
                                placeholder="e.g. 70"
                            />
                        </FormField>

                        <FormField label="Salary disclosure" htmlFor="filter-salary">
                            <NativeSelect
                                id="filter-salary"
                                name="has_salary"
                                className="w-full"
                                value={formFilters.has_salary}
                                onChange={(event) => setFormFilters({ ...formFilters, has_salary: event.target.value })}
                            >
                                <NativeSelectOption value="">All listings</NativeSelectOption>
                                {options.salaryPresence.map((option) => (
                                    <NativeSelectOption key={option.value} value={option.value}>
                                        {option.label}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-4 border-t border-border-subtle pt-4">
                    <Label htmlFor="filter-show-blocked" className="cursor-pointer font-normal text-foreground-secondary">
                        <Checkbox
                            id="filter-show-blocked"
                            name="show_blocked"
                            value="1"
                            checked={formFilters.show_blocked === '1'}
                            onCheckedChange={(checked) => setFormFilters({ ...formFilters, show_blocked: checked === true ? '1' : '' })}
                        />
                        <span>Show blocked companies</span>
                    </Label>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {hasActiveFilters && (
                            <Button type="button" variant="outline" onClick={handleReset}>
                                <X aria-hidden="true" />
                                Reset filters
                            </Button>
                        )}
                        <Button type="submit">
                            <ListFilter aria-hidden="true" />
                            Apply filters
                        </Button>
                    </div>
                </div>
            </form>

            {listings.items.length === 0 ? (
                <EmptyState title="No listings match the current filters." />
            ) : (
                <DataTable density="compact" label="Listings table, scrollable" caption={`Canonical tracked listings. Times are shown in ${timezone}.`}>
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
                </DataTable>
            )}

            <Pagination label="Listings pages" pagination={listings.pagination} noun="listings" preserveScroll />
        </>
    );
}
