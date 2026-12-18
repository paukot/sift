import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDownWideNarrow,
    Banknote,
    Briefcase,
    CircleMinus,
    Code2,
    Download,
    FileText,
    Globe,
    GraduationCap,
    Laptop,
    Layers,
    LoaderCircle,
    MapPin,
    RefreshCw,
    Rss,
    Search,
    SearchX,
    SlidersHorizontal,
    Sparkles,
    Tag,
    X,
} from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import AppliedMarker from '@/components/AppliedMarker';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import EmptyState from '@/components/EmptyState';
import {
    ActiveFilterChips,
    buildFeedQuery,
    MultiSelectFilter,
    ScoreFilterPopover,
    SingleSelectFilter,
    VisibilityFilterPopover,
} from '@/components/FeedFilterControls';
import FeedQuickActions from '@/components/FeedQuickActions';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import ScoreTile from '@/components/ScoreTile';
import { StatusPill, WorkflowStatusBadge } from '@/components/StatusBadges';
import TechChip from '@/components/TechChip';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { FeedFilters, FeedIndexPageProps, FeedRow } from '@/contracts/pages';
import { cn } from '@/lib/utils';

function hasActiveFilters(filters: FeedFilters): boolean {
    return (
        filters.preset !== '' ||
        filters.minScore !== '' ||
        filters.status.length > 0 ||
        filters.source !== '' ||
        filters.workMode.length > 0 ||
        filters.seniority.length > 0 ||
        filters.salary !== '' ||
        filters.q !== '' ||
        filters.closed ||
        filters.showBlocked ||
        filters.technology.length > 0 ||
        filters.city.length > 0 ||
        filters.contract.length > 0 ||
        filters.employer !== '' ||
        filters.onlyNew ||
        filters.onlyChanged
    );
}

const cardId = (clusterId: string) => `vacancy-${clusterId}`;

type FeedCardProps = { item: FeedRow; today: string; selected: boolean; onToggle: () => void; onActed: () => void };

function FeedCard({ item, today, selected, onToggle, onActed }: FeedCardProps) {
    return (
        <li
            id={cardId(item.clusterId)}
            tabIndex={-1}
            aria-label={item.title}
            className={cn(
                'rounded-xl border border-border bg-card p-5 shadow-xs transition-colors outline-none hover:border-primary/40 focus-visible:ring-2 focus-visible:ring-ring',
                selected && 'border-primary/50 bg-primary/5',
            )}
        >
            <div className="flex items-start gap-4">
                <Checkbox
                    checked={selected}
                    onCheckedChange={onToggle}
                    aria-label={`Select ${item.title}`}
                    className="mt-1 shrink-0"
                />
                <ScoreTile score={item.score} size="sm" applied={item.isApplied} />

                <div className="flex min-w-0 flex-1 flex-col gap-2.5">
                    <div className="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                        <div className="flex min-w-0 flex-col gap-0.5">
                            <h2 className="text-base font-semibold leading-snug">
                                <Link href={item.urls.show} className="rounded-xs text-foreground transition-colors hover:text-primary">
                                    {item.title}
                                </Link>
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {item.urls.employer !== null && item.employerName !== null ? (
                                    <Link href={item.urls.employer} className="link font-normal text-foreground-secondary hover:text-primary">
                                        {item.employerName}
                                        <span className="sr-only">: show only this employer</span>
                                    </Link>
                                ) : (
                                    (item.employerName ?? 'Employer unknown')
                                )}
                            </p>
                        </div>

                        {item.salary !== null ? (
                            <span className="inline-flex w-fit shrink-0 items-center rounded-lg border border-border-subtle bg-surface-subtle/80 px-2.5 py-1 text-xs font-semibold text-foreground tabular-nums">
                                {item.salary}
                            </span>
                        ) : (
                            <span className="shrink-0 text-xs text-muted-foreground">Salary not published</span>
                        )}
                    </div>

                    {(item.isNew ||
                        (item.isChanged && !item.isNew) ||
                        item.block !== null ||
                        item.isClosed ||
                        item.sourceCount > 1 ||
                        item.workflowStatus !== 'new') && (
                        <div className="flex flex-wrap items-center gap-1.5">
                            {item.isNew && (
                                <StatusPill tone="success" icon={Sparkles}>
                                    New
                                </StatusPill>
                            )}
                            {item.isChanged && !item.isNew && <StatusPill tone="warning">Changed</StatusPill>}
                            {item.block !== null && <BlockedBadge />}
                            {item.isClosed && (
                                <StatusPill tone="neutral" icon={CircleMinus}>
                                    No longer listed
                                </StatusPill>
                            )}
                            {item.sourceCount > 1 && (
                                <StatusPill tone="primary" icon={Layers}>
                                    {item.sourceCount} sources
                                    <span className="sr-only"> ({item.sources.join(', ')})</span>
                                </StatusPill>
                            )}
                            {item.workflowStatus !== 'new' && <WorkflowStatusBadge status={item.workflowStatus} />}
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs leading-5 text-foreground-secondary">
                        <span className="inline-flex items-center gap-1.5">
                            <Laptop className="size-3.5 text-muted-foreground" aria-hidden="true" />
                            {item.workModes.length > 0 ? item.workModes.join(' or ') : (item.workMode ?? 'Work mode unspecified')}
                        </span>
                        {item.seniority !== null && (
                            <>
                                <span aria-hidden="true" className="text-border">
                                    ·
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Briefcase className="size-3.5 text-muted-foreground" aria-hidden="true" />
                                    {item.seniority}
                                </span>
                            </>
                        )}
                        <span aria-hidden="true" className="text-border">
                            ·
                        </span>
                        <span className="text-muted-foreground">
                            {item.sourceCount === 1 ? 'Listed on' : `Listed on ${item.sourceCount} sources:`} {item.sources.join(', ')}
                        </span>
                    </div>

                    {item.technologies.length > 0 && (
                        <ul className="flex flex-wrap gap-1.5" aria-label="Technologies">
                            {item.technologies.map((technology) => (
                                <li key={technology}>
                                    <TechChip>{technology}</TechChip>
                                </li>
                            ))}
                        </ul>
                    )}

                    <p className="text-xs leading-5 text-muted-foreground">
                        Matched by <span className="font-medium text-foreground-secondary">{item.presetName}</span> ·{' '}
                        {item.publishedAt !== null ? 'published ' : 'first seen '}
                        <LocalTime value={item.publishedAt ?? item.firstSeenAt} />
                        {item.materialChangeAt !== null && (
                            <>
                                {' '}
                                · changed <LocalTime value={item.materialChangeAt} />
                            </>
                        )}
                    </p>

                    {item.applied !== null && <AppliedMarker on={item.applied.on} via={item.applied.via} />}

                    <FeedQuickActions
                        item={item}
                        today={today}
                        onDone={onActed}
                        trailing={
                            item.employerId !== null ? (
                                <BlockCompanyControl employerId={item.employerId} employerName={item.employerName} block={item.block} />
                            ) : undefined
                        }
                    />
                </div>
            </div>
        </li>
    );
}

export default function FeedIndex({ filters, options, items, today, pagination, urls }: FeedIndexPageProps) {
    const filtered = hasActiveFilters(filters);
    const [searchText, setSearchText] = useState(filters.q);
    const [filtering, setFiltering] = useState(false);
    const [picked, setPicked] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const chosen = picked.filter((id) => items.some((item) => item.clusterId === id));
    const allChosen = items.length > 0 && chosen.length === items.length;
    const [acted, setActed] = useState<{ clusterId: string; position: number } | null>(null);

    useEffect(() => {
        setSearchText(filters.q);
    }, [filters.q]);

    // After a quick action focus goes back to the card, or to the one that took its place when the action hid it.
    useEffect(() => {
        if (acted === null) {
            return;
        }

        const next = items.find((item) => item.clusterId === acted.clusterId) ?? items[Math.min(acted.position, items.length - 1)];

        if (next !== undefined) {
            document.getElementById(cardId(next.clusterId))?.focus({ preventScroll: true });
        }

        setActed(null);
    }, [acted, items]);

    const navigate = (nextFilters: FeedFilters) => {
        router.get(urls.feed, { ...buildFeedQuery(nextFilters), per_page: String(pagination.perPage) }, {
            preserveScroll: true,
            onStart: () => setFiltering(true),
            onFinish: () => setFiltering(false),
        });
    };

    const updateFilter = (patch: Partial<FeedFilters>) => {
        navigate({
            ...filters,
            q: searchText.trim(),
            ...patch,
        });
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        updateFilter({ q: searchText.trim() });
    };

    const clearSearch = () => {
        setSearchText('');

        if (filters.q !== '') {
            navigate({ ...filters, q: '' });
        }
    };

    const toggle = (clusterId: string) => {
        setPicked(chosen.includes(clusterId) ? chosen.filter((id) => id !== clusterId) : [...chosen, clusterId]);
    };

    const act = (action: 'seen' | 'dismiss') => {
        router.post(
            urls.bulk,
            { action, clusters: chosen },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setPicked([]),
            },
        );
    };

    return (
        <>
            <Head title="Feed" />
            <PageHeader
                title="Feed"
                icon={Rss}
                description={
                    <>
                        One entry per vacancy, even when several sources list it. {filters.sort === 'newest' ? 'Newest first' : 'Best match first'}; open an entry to see where it
                        is listed and why it matched.
                        {filters.status.length === 0 &&
                            ' Dismissed and archived vacancies are hidden; select them under Status to view or restore.'}
                    </>
                }
                actions={
                    <>
                        <span className="sr-only">Download these results:</span>
                        <a href={urls.exportCsv} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                            <Download aria-hidden="true" />
                            CSV
                        </a>
                        <a href={urls.exportJson} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                            <Download aria-hidden="true" />
                            JSON
                        </a>
                    </>
                }
            />

            <section aria-label="Feed filters" className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                <div className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-5 sm:py-4">
                    <form onSubmit={submitSearch} className="relative flex min-w-0 flex-1 items-center">
                        <Search className="pointer-events-none absolute left-3 size-4 text-muted-foreground" aria-hidden="true" />
                        <Input
                            type="search"
                            aria-label="Search title or employer"
                            maxLength={100}
                            value={searchText}
                            onChange={(event) => setSearchText(event.target.value)}
                            placeholder="Search job title or employer…"
                            className="pr-24 pl-9"
                        />
                        <div className="absolute right-1.5 flex items-center gap-1">
                            {(searchText !== '' || filters.q !== '') && (
                                <button
                                    type="button"
                                    onClick={clearSearch}
                                    aria-label="Clear search"
                                    className="rounded-md p-1 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                >
                                    <X className="size-3.5" aria-hidden="true" />
                                </button>
                            )}
                            {searchText.trim() !== filters.q && (
                                <Button type="submit" size="xs" variant="secondary">
                                    Search
                                </Button>
                            )}
                        </div>
                    </form>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            aria-pressed={filters.onlyNew}
                            onClick={() => updateFilter({ onlyNew: !filters.onlyNew })}
                            className={cn(
                                'inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition-colors',
                                filters.onlyNew
                                    ? 'border-success/45 bg-success/12 text-success'
                                    : 'border-border bg-surface-subtle/60 text-foreground-secondary hover:border-ring/50 hover:text-foreground',
                            )}
                        >
                            <Sparkles className="size-3.5" aria-hidden="true" />
                            New
                        </button>
                        <button
                            type="button"
                            aria-pressed={filters.onlyChanged}
                            onClick={() => updateFilter({ onlyChanged: !filters.onlyChanged })}
                            className={cn(
                                'inline-flex h-9 items-center gap-1.5 rounded-lg border px-3 text-xs font-medium transition-colors',
                                filters.onlyChanged
                                    ? 'border-warning/45 bg-warning/12 text-warning'
                                    : 'border-border bg-surface-subtle/60 text-foreground-secondary hover:border-ring/50 hover:text-foreground',
                            )}
                        >
                            <RefreshCw className="size-3.5" aria-hidden="true" />
                            Changed
                        </button>
                        <SingleSelectFilter
                            label="Sort"
                            icon={ArrowDownWideNarrow}
                            options={options.sorts.filter((sort) => sort.value !== 'score')}
                            value={filters.sort === 'score' ? '' : filters.sort}
                            emptyLabel="Best match"
                            onChange={(sort) => updateFilter({ sort: sort === '' ? 'score' : sort })}
                        />
                        <VisibilityFilterPopover
                            closed={filters.closed}
                            showBlocked={filters.showBlocked}
                            onChange={(patch) => updateFilter(patch)}
                        />
                    </div>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border-subtle bg-surface-subtle/35 px-4 py-3 sm:px-5">
                    <div className="flex flex-wrap items-center gap-2">
                        {options.presets.length > 0 && (
                            <SingleSelectFilter
                                label="Preset"
                                icon={SlidersHorizontal}
                                options={options.presets}
                                value={filters.preset}
                                emptyLabel="Any preset"
                                onChange={(preset) => updateFilter({ preset })}
                            />
                        )}

                        <ScoreFilterPopover value={filters.minScore} onChange={(minScore) => updateFilter({ minScore })} />

                        <MultiSelectFilter
                            label="Work mode"
                            icon={Laptop}
                            options={options.workModes}
                            selected={filters.workMode}
                            matchHint="Matches any selected work mode"
                            onChange={(workMode) => updateFilter({ workMode })}
                        />

                        {options.seniorities.length > 0 && (
                            <MultiSelectFilter
                                label="Seniority"
                                icon={GraduationCap}
                                options={options.seniorities}
                                selected={filters.seniority}
                                matchHint="Matches any selected level"
                                onChange={(seniority) => updateFilter({ seniority })}
                            />
                        )}

                        {options.technologies.length > 0 && (
                            <MultiSelectFilter
                                label="Technology"
                                icon={Code2}
                                options={options.technologies}
                                selected={filters.technology}
                                searchable
                                searchPlaceholder="Search stack…"
                                matchHint="Vacancy must include all selected"
                                onChange={(technology) => updateFilter({ technology })}
                            />
                        )}

                        {options.cities.length > 0 && (
                            <MultiSelectFilter
                                label="City"
                                icon={MapPin}
                                options={options.cities}
                                selected={filters.city}
                                searchable
                                searchPlaceholder="Search city…"
                                matchHint="Matches any selected city"
                                onChange={(city) => updateFilter({ city })}
                            />
                        )}

                        {options.contractTypes.length > 0 && (
                            <MultiSelectFilter
                                label="Contract"
                                icon={FileText}
                                options={options.contractTypes}
                                selected={filters.contract}
                                matchHint="Matches any selected contract"
                                onChange={(contract) => updateFilter({ contract })}
                            />
                        )}

                        {options.sources.length > 0 && (
                            <SingleSelectFilter
                                label="Source"
                                icon={Globe}
                                options={options.sources}
                                value={filters.source}
                                emptyLabel="Any source"
                                onChange={(source) => updateFilter({ source })}
                            />
                        )}

                        <SingleSelectFilter
                            label="Salary"
                            icon={Banknote}
                            options={options.salaryPresence}
                            value={filters.salary}
                            emptyLabel="Any salary"
                            onChange={(salary) => updateFilter({ salary })}
                        />

                        {options.statuses.length > 0 && (
                            <MultiSelectFilter
                                label="Status"
                                icon={Tag}
                                options={options.statuses}
                                selected={filters.status}
                                matchHint="Dismissed & archived stay hidden unless selected"
                                onChange={(status) => updateFilter({ status })}
                            />
                        )}
                    </div>

                    {filtering && (
                        <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground" role="status">
                            <LoaderCircle className="size-3.5 animate-spin text-primary" aria-hidden="true" />
                            Updating…
                        </span>
                    )}
                </div>

                {filtered && (
                    <ActiveFilterChips
                        filters={filters}
                        options={options}
                        clearAllUrl={urls.feed}
                        onUpdate={updateFilter}
                    />
                )}
            </section>

            {items.length === 0 ? (
                filtered ? (
                    <EmptyState icon={SearchX} title="No vacancies match these filters.">
                        Loosen a filter or clear them all.
                    </EmptyState>
                ) : (
                    <EmptyState icon={Rss} title="Your feed is empty.">
                        A vacancy appears here when an active preset selects it. Check that a preset has an active version, and
                        preview it against the stored listings.
                    </EmptyState>
                )
            ) : (
                <div className="flex flex-col gap-3">
                    <div
                        role="group"
                        aria-label="Bulk actions"
                        className="sticky top-[calc(var(--topbar-height)+0.75rem)] z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-popover/95 px-4 py-2.5 shadow-lg backdrop-blur-md"
                    >
                        <div className="flex flex-wrap items-center gap-4">
                            <Label className="cursor-pointer font-normal text-foreground-secondary">
                                <Checkbox
                                    checked={allChosen}
                                    onCheckedChange={() => setPicked(allChosen ? [] : items.map((item) => item.clusterId))}
                                />
                                <span>Select all on this page</span>
                            </Label>
                            <span role="status" className="text-sm font-medium text-muted-foreground tabular-nums">
                                {chosen.length > 0 ? `${chosen.length} selected` : `${items.length} shown`}
                            </span>
                            {chosen.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setPicked([])}
                                    className="text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                                >
                                    Clear selection
                                </button>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="button" variant="outline" size="sm" disabled={chosen.length === 0 || busy} onClick={() => act('seen')}>
                                Mark as seen
                            </Button>
                            <Button type="button" variant="outline" size="sm" disabled={chosen.length === 0 || busy} onClick={() => act('dismiss')}>
                                Dismiss
                            </Button>
                        </div>
                    </div>
                    <ul className="flex flex-col gap-3" aria-label="Vacancies">
                        {items.map((item, position) => (
                            <FeedCard
                                key={item.clusterId}
                                item={item}
                                today={today}
                                selected={chosen.includes(item.clusterId)}
                                onToggle={() => toggle(item.clusterId)}
                                onActed={() => setActed({ clusterId: item.clusterId, position })}
                            />
                        ))}
                    </ul>
                </div>
            )}

            <Pagination label="Feed pages" pagination={pagination} noun="vacancies" nextLabel="Next" />
        </>
    );
}
