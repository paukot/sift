import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import LocalTime from '@/components/LocalTime';
import { LifecycleBadge } from '@/components/StatusBadges';
import type { ListingSummaryRow, ListingsIndexPageProps } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary, focusRing } from '@/lib/ui';

function SalarySummaryList({ listing }: { listing: ListingSummaryRow }) {
    if (listing.salaries.length === 0) {
        return <span className="text-slate-500">Not published</span>;
    }

    return (
        <ul className="flex flex-col gap-1 text-xs">
            {listing.salaries.map((salary) => (
                <li key={salary.id} className="flex flex-col">
                    <span className="font-medium text-slate-900">
                        {salary.contractLabel !== null ? `${salary.contractLabel}: ` : ''}
                        {salary.formatted}
                    </span>
                    <span className="text-slate-600">{salary.isExplicit ? 'Explicitly stated' : 'Inferred'}</span>
                </li>
            ))}
        </ul>
    );
}

function ListingTableRow({ listing }: { listing: ListingSummaryRow }) {
    return (
        <tr className="align-top">
            <th scope="row" className="px-4 py-3 text-left font-normal">
                <Link href={listing.urls.show} className={`font-medium text-indigo-700 underline ${focusRing}`}>
                    {listing.title}
                </Link>
                {listing.employerName !== null && (
                    <div className="mt-0.5 text-xs text-slate-700">{listing.employerName}</div>
                )}
                <div className="mt-0.5 font-mono text-xs text-slate-500">{listing.externalId}</div>
            </th>
            <td className="px-4 py-3">
                {listing.urls.source !== null ? (
                    <Link href={listing.urls.source} className={`text-sm font-medium text-indigo-700 underline ${focusRing}`}>
                        {listing.sourceName}
                    </Link>
                ) : (
                    <span>{listing.sourceName}</span>
                )}
                <div className="text-xs text-slate-600">{listing.sourceCode}</div>
            </td>
            <td className="px-4 py-3">
                <LifecycleBadge status={listing.lifecycleStatus} />
                {listing.missingRunCount > 0 && (
                    <div className="mt-1 text-xs text-slate-600">{listing.missingRunCount} missing runs</div>
                )}
            </td>
            <td className="px-4 py-3 text-xs text-slate-700">
                <div>{listing.workMode ?? 'Work mode unspecified'}</div>
                {listing.seniorityName !== null && <div className="mt-0.5">{listing.seniorityName}</div>}
                {listing.locations.length > 0 && (
                    <div className="mt-0.5 text-slate-600">{listing.locations.join(', ')}</div>
                )}
            </td>
            <td className="px-4 py-3">
                <SalarySummaryList listing={listing} />
            </td>
            <td className="px-4 py-3 text-xs text-slate-700">
                <LocalTime value={listing.lastSeenAt} />
                <div className="mt-1 text-slate-600">
                    {listing.snapshotCount} {listing.snapshotCount === 1 ? 'snapshot' : 'snapshots'}
                </div>
            </td>
        </tr>
    );
}

export default function ListingsIndex({ filters, listings, options }: ListingsIndexPageProps) {
    const { auth, urls } = usePage().props;
    const timezone = auth.user?.timezone ?? 'UTC';

    const [formFilters, setFormFilters] = useState(filters);

    const submitFilters = (next: typeof formFilters) => {
        const query: Record<string, string> = {};

        for (const [key, value] of Object.entries(next)) {
            if (value.trim() !== '') {
                query[key] = value.trim();
            }
        }

        router.get(urls.listings, query, {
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
        };
        setFormFilters(cleared);
        router.get(urls.listings, {}, { preserveState: true, preserveScroll: true, replace: true });
    };

    const hasActiveFilters = Object.values(filters).some((value) => value !== '');

    return (
        <>
            <Head title="Listings" />
            <div className="flex flex-wrap items-baseline justify-between gap-4">
                <h1 className="text-2xl font-semibold">Listings</h1>
                <p className="text-sm text-slate-600">
                    Page {listings.page}, up to {listings.perPage} per page. Ordered by most recently seen.
                </p>
            </div>

            <form
                onSubmit={handleSubmit}
                aria-label="Filter listings"
                className="mt-6 rounded-lg border border-slate-200 bg-white p-4"
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label htmlFor="filter-q" className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                            Title or employer
                        </label>
                        <input
                            id="filter-q"
                            name="q"
                            type="search"
                            value={formFilters.q}
                            onChange={(event) => setFormFilters({ ...formFilters, q: event.target.value })}
                            placeholder="e.g. PHP or Acme"
                            className={`mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm ${focusRing}`}
                        />
                    </div>

                    <div>
                        <label htmlFor="filter-source" className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                            Source
                        </label>
                        <select
                            id="filter-source"
                            name="source"
                            value={formFilters.source}
                            onChange={(event) => setFormFilters({ ...formFilters, source: event.target.value })}
                            className={`mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm ${focusRing}`}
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
                        <label htmlFor="filter-status" className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                            Lifecycle status
                        </label>
                        <select
                            id="filter-status"
                            name="status"
                            value={formFilters.status}
                            onChange={(event) => setFormFilters({ ...formFilters, status: event.target.value })}
                            className={`mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm ${focusRing}`}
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
                        <label htmlFor="filter-work-mode" className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                            Work mode
                        </label>
                        <select
                            id="filter-work-mode"
                            name="work_mode"
                            value={formFilters.work_mode}
                            onChange={(event) => setFormFilters({ ...formFilters, work_mode: event.target.value })}
                            className={`mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm ${focusRing}`}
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
                        <label htmlFor="filter-seniority" className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                            Seniority
                        </label>
                        <select
                            id="filter-seniority"
                            name="seniority"
                            value={formFilters.seniority}
                            onChange={(event) => setFormFilters({ ...formFilters, seniority: event.target.value })}
                            className={`mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm ${focusRing}`}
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
                        <label htmlFor="filter-salary" className="block text-xs font-medium uppercase tracking-wide text-slate-700">
                            Salary disclosure
                        </label>
                        <select
                            id="filter-salary"
                            name="has_salary"
                            value={formFilters.has_salary}
                            onChange={(event) => setFormFilters({ ...formFilters, has_salary: event.target.value })}
                            className={`mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm ${focusRing}`}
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

                <div className="mt-4 flex flex-wrap items-center gap-3">
                    <button type="submit" className={buttonPrimary}>
                        Apply filters
                    </button>
                    {hasActiveFilters && (
                        <button type="button" onClick={handleReset} className={buttonSecondary}>
                            Reset filters
                        </button>
                    )}
                </div>
            </form>

            {listings.items.length === 0 ? (
                <p className="mt-6 rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                    No listings match the current filters.
                </p>
            ) : (
                <div
                    role="region"
                    aria-label="Listings table, scrollable"
                    tabIndex={0}
                    className={`mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white ${focusRing}`}
                >
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <caption className="px-4 py-3 text-left text-sm text-slate-700">
                            Canonical tracked listings ordered by last seen timestamp. Times are shown in {timezone}.
                        </caption>
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                            <tr>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Title & employer
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Source
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Details
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Salary
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Last seen
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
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
                        <Link href={listings.previousUrl} preserveScroll className={buttonSecondary}>
                            Previous page
                        </Link>
                    )}
                    {listings.nextUrl !== null && (
                        <Link href={listings.nextUrl} preserveScroll className={buttonSecondary}>
                            Next page
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
