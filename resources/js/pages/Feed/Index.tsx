import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowDownWideNarrow,
    Banknote,
    ChevronDown,
    CircleMinus,
    Code2,
    Download,
    FileText,
    Globe,
    GraduationCap,
    Keyboard,
    Laptop,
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
import { type FormEvent, type MouseEvent, useEffect, useId, useRef, useState } from 'react';
import AppliedDialog from '@/components/AppliedDialog';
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
import ExpiryNote from '@/components/ExpiryNote';
import LocalTime from '@/components/LocalTime';
import OtherPostings from '@/components/OtherPostings';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import ReadingPane from '@/components/ReadingPane';
import ScoreTile from '@/components/ScoreTile';
import ShortcutHelp from '@/components/ShortcutHelp';
import { StatusPill, WorkflowStatusBadge } from '@/components/StatusBadges';
import TechChip from '@/components/TechChip';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { FeedFilters, FeedIndexPageProps, FeedQuickMove, FeedRow } from '@/contracts/pages';
import { useFeedShortcuts, useShortcutPreference } from '@/hooks/use-feed-shortcuts';
import { useMediaQuery } from '@/hooks/use-media-query';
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
        filters.expired ||
        filters.showBlocked ||
        filters.technology.length > 0 ||
        filters.city.length > 0 ||
        filters.contract.length > 0 ||
        filters.employer !== '' ||
        filters.onlyNew ||
        filters.onlyChanged
    );
}

const toggleClasses =
    'inline-flex h-9 items-center gap-1.5 rounded-lg border bg-background px-3 text-xs font-medium transition-colors hover:bg-surface-subtle';

const cardId = (clusterId: string) => `vacancy-${clusterId}`;

/** The most vacancies one bulk action accepts, as the server enforces it. */
const MAX_BULK_VACANCIES = 200;

/** Wide enough for the list and the reading pane side by side; the same width as Tailwind's `xl`. */
const PANE_QUERY = '(min-width: 80rem)';

const moveLabels: Record<FeedQuickMove, string> = {
    saved: 'Saved',
    shortlisted: 'Shortlisted',
    applied: 'Applied to',
    dismissed: 'Dismissed',
};

type FeedCardProps = {
    item: FeedRow;
    /** Ticked for a bulk action. */
    selected: boolean;
    /** The one job the reading pane and the keyboard act on. */
    isCurrent: boolean;
    busy: boolean;
    onToggle: () => void;
    onOpen: (event: MouseEvent) => void;
    onMove: (status: FeedQuickMove) => void;
};

function FeedCard({ item, selected, isCurrent, busy, onToggle, onOpen, onMove }: FeedCardProps) {
    return (
        <li
            id={cardId(item.clusterId)}
            tabIndex={-1}
            aria-label={item.title}
            aria-current={isCurrent ? 'true' : undefined}
            onClick={onOpen}
            className={cn(
                'group/row relative flex items-start gap-3 p-4 transition-colors outline-none hover:bg-surface-subtle/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset sm:gap-5 sm:p-5 xl:gap-3 xl:p-4',
                item.isApplied && 'before:absolute before:inset-y-0 before:left-0 before:w-0.5 before:bg-primary',
                selected && 'bg-surface-subtle',
                isCurrent && 'xl:bg-surface-subtle xl:ring-1 xl:ring-border xl:ring-inset',
            )}
        >
            <div className="flex shrink-0 flex-col items-center gap-3 sm:flex-row sm:items-start sm:gap-4 xl:gap-2">
                <Checkbox
                    checked={selected}
                    onCheckedChange={onToggle}
                    aria-label={`Select ${item.title}`}
                    className="mt-1 shrink-0"
                />
                {/* A fixed column, so titles line up whether or not the tile carries the "Applied" badge. */}
                <div className="flex w-20 justify-center">
                    <ScoreTile score={item.score} size="sm" applied={item.isApplied} />
                </div>
            </div>

            <div className="flex min-w-0 flex-1 flex-col gap-2.5">
                <div className="flex flex-col gap-1 lg:flex-row lg:items-start lg:justify-between lg:gap-6 xl:flex-col xl:gap-1">
                    <div className="flex min-w-0 flex-col gap-1">
                        <h2 className="text-base leading-snug font-semibold break-words">
                            <Link href={item.urls.show} data-opens-job="" onClick={onOpen} className="link-title font-semibold">
                                {item.title}
                            </Link>
                        </h2>
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm text-muted-foreground">
                            {item.urls.employer !== null && item.employerName !== null ? (
                                <Link href={item.urls.employer} className="link-title inline-flex min-h-6 items-center font-normal text-foreground-secondary">
                                    {item.employerName}
                                    <span className="sr-only">: show only this employer</span>
                                </Link>
                            ) : (
                                <span>{item.employerName ?? 'Employer unknown'}</span>
                            )}
                            {item.isNew && (
                                <StatusPill tone="success" icon={Sparkles}>
                                    New
                                </StatusPill>
                            )}
                            {item.isChanged && !item.isNew && (
                                <StatusPill tone="warning" icon={RefreshCw}>
                                    Changed
                                </StatusPill>
                            )}
                            {item.block !== null && <BlockedBadge />}
                            {item.isClosed && (
                                <StatusPill tone="neutral" icon={CircleMinus}>
                                    No longer listed
                                </StatusPill>
                            )}
                            <ExpiryNote openUntil={item.openUntil} isExpired={item.isExpired} />
                            {/* The tile already carries the "Applied" badge. */}
                            {item.workflowStatus !== 'new' && !(item.isApplied && item.workflowStatus === 'applied') && (
                                <WorkflowStatusBadge status={item.workflowStatus} />
                            )}
                        </div>
                    </div>

                    {item.salary !== null ? (
                        <span className="num shrink-0 text-sm leading-6 font-medium text-foreground">{item.salary}</span>
                    ) : (
                        <span className="shrink-0 text-xs leading-6 text-muted-foreground">Salary not published</span>
                    )}
                </div>

                <p className="text-sm leading-6 text-foreground-secondary">
                    {[
                        item.workModes.length > 0 ? item.workModes.join(' or ') : (item.workMode ?? 'Work mode unspecified'),
                        item.seniority,
                        `${item.sourceCount === 1 ? 'on' : `on ${item.sourceCount} sources:`} ${item.sources.join(', ')}`,
                    ]
                        .filter((fact) => fact !== null)
                        .join(' · ')}
                </p>

                {item.technologies.length > 0 && (
                    <ul className="flex flex-wrap gap-1.5 xl:hidden" aria-label="Technologies">
                        {item.technologies.map((technology) => (
                            <li key={technology}>
                                <TechChip>{technology}</TechChip>
                            </li>
                        ))}
                    </ul>
                )}

                <p className="text-xs leading-5 text-muted-foreground xl:hidden">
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
                {item.appliedToSibling !== null && <AppliedMarker on={item.appliedToSibling} via={null} sibling />}

                <OtherPostings title={item.title} postings={item.postings} />

                <FeedQuickActions
                    item={item}
                    busy={busy}
                    onMove={onMove}
                    className="xl:hidden"
                    trailing={
                        item.employerId !== null ? (
                            <BlockCompanyControl employerId={item.employerId} employerName={item.employerName} block={item.block} />
                        ) : undefined
                    }
                />
            </div>
        </li>
    );
}

export default function FeedIndex({ filters, options, items, today, pagination, urls, reading }: FeedIndexPageProps) {
    const { flash } = usePage().props;
    const hasPane = useMediaQuery(PANE_QUERY);
    const filtered = hasActiveFilters(filters);
    const moreFiltersId = useId();
    const [showsMore, setShowsMore] = useState(false);
    const foldedCount =
        [filters.preset, filters.minScore, filters.source, filters.salary].filter((value) => value !== '').length +
        [filters.workMode, filters.seniority, filters.technology, filters.city, filters.contract, filters.status].filter(
            (values) => values.length > 0,
        ).length;
    const [searchText, setSearchText] = useState(filters.q);
    const [filtering, setFiltering] = useState(false);
    const [picked, setPicked] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const chosen = picked.filter((id) => items.some((item) => item.clusterId === id));
    const allChosen = items.length > 0 && chosen.length === items.length;
    const [currentId, setCurrentId] = useState<string | null>(reading?.cluster.id ?? null);
    const [applying, setApplying] = useState<FeedRow | null>(null);
    const [lastMove, setLastMove] = useState<string | null>(null);
    const [showsHelp, setShowsHelp] = useState(false);
    const [shortcutsOn, setShortcutsOn] = useShortcutPreference();
    const opener = useRef<Element | null>(null);
    // Set by a move: the row to go to once the list without the moved one has arrived.
    const [upcoming, setUpcoming] = useState<{ clusterId: string | null; position: number } | null>(null);

    useEffect(() => {
        setSearchText(filters.q);
    }, [filters.q]);

    const open = (clusterId: string) => {
        setCurrentId(clusterId);

        if (!hasPane || reading?.cluster.id === clusterId) {
            return;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('open', clusterId);
        router.visit(url.pathname + url.search, { only: ['reading'], replace: true, preserveState: true, preserveScroll: true });
    };

    const goTo = (item: FeedRow | undefined) => {
        if (item === undefined) {
            return;
        }

        open(item.clusterId);
        const row = document.getElementById(cardId(item.clusterId));
        row?.focus({ preventScroll: true });
        row?.scrollIntoView({ block: 'nearest' });
    };

    // Beside an empty pane the first job opens by itself, so reading starts without a click.
    const firstId = items[0]?.clusterId;
    useEffect(() => {
        if (hasPane && reading === null && firstId !== undefined && !new URLSearchParams(window.location.search).has('open')) {
            open(firstId);
        }
    }, [hasPane, firstId]);

    useEffect(() => {
        if (upcoming !== null) {
            setUpcoming(null);
            goTo(items.find((item) => item.clusterId === upcoming.clusterId) ?? items[Math.min(upcoming.position, items.length - 1)]);
        }
    }, [upcoming]);

    /** The job after this one, which the list may still hold once this one has moved. */
    const advanceFrom = (item: FeedRow, status: FeedQuickMove) => {
        const position = items.findIndex((other) => other.clusterId === item.clusterId);
        setLastMove(`${moveLabels[status]} ${item.title}`);
        setUpcoming({ clusterId: items[position + 1]?.clusterId ?? null, position });
    };

    const move = (item: FeedRow, status: FeedQuickMove) => {
        if (busy || !item.moves.includes(status)) {
            return;
        }

        if (status === 'applied') {
            opener.current = document.activeElement;
            setApplying(item);

            return;
        }

        const wholeJob = status === 'dismissed' && item.postings.length > 0;

        router.post(
            wholeJob ? urls.bulk : item.urls.status,
            wholeJob ? { action: 'dismiss', clusters: [item.clusterId, ...item.postings.map((posting) => posting.clusterId)] } : { status },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => advanceFrom(item, status),
            },
        );
    };

    const undo = () => {
        if (busy || flash.undo === null) {
            return;
        }

        const [clusterId] = flash.undo.clusters;
        router.post(
            flash.undo.url,
            { clusters: flash.undo.clusters },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setLastMove(null);
                    setUpcoming({ clusterId, position: 0 });
                },
            },
        );
    };

    const closeApplying = () => {
        setApplying(null);

        if (opener.current instanceof HTMLElement) {
            opener.current.focus({ preventScroll: true });
        }
    };

    const position = items.findIndex((item) => item.clusterId === currentId);
    const current = items[position];

    useFeedShortcuts(shortcutsOn, {
        j: () => goTo(items[Math.min(position + 1, items.length - 1)]),
        k: () => goTo(items[Math.max(position - 1, 0)]),
        s: () => current !== undefined && move(current, 'saved'),
        l: () => current !== undefined && move(current, 'shortlisted'),
        a: () => current !== undefined && move(current, 'applied'),
        x: () => current !== undefined && move(current, 'dismissed'),
        z: undo,
        o: () => {
            if (current?.board != null) {
                window.open(current.board.url, '_blank', 'noopener,noreferrer');
            }
        },
        Enter: () => current !== undefined && router.visit(current.urls.show),
        '?': () => setShowsHelp(true),
    });

    /** A plain click on a row reads it in the pane; its links and buttons, and a click that opens a tab, keep their meaning. */
    const openFromClick = (item: FeedRow) => (event: MouseEvent) => {
        const target = event.target as HTMLElement;
        const isTitle = target.closest('[data-opens-job]') !== null;

        if (!hasPane || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (!isTitle && target.closest('a, button, label') !== null)) {
            return;
        }

        event.preventDefault();
        open(item.clusterId);
    };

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
        // Dismissing a job dismisses all its postings, or the next one would take the row's place.
        const siblings =
            action === 'dismiss'
                ? items.filter((item) => chosen.includes(item.clusterId)).flatMap((item) => item.postings.map((posting) => posting.clusterId))
                : [];

        router.post(
            urls.bulk,
            { action, clusters: [...chosen, ...siblings].slice(0, MAX_BULK_VACANCIES) },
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
                        One entry per job, {filters.sort === 'newest' ? 'newest' : 'best match'} first.
                        {filters.status.length === 0 && ' Dismissed and archived jobs are hidden; choose them under Status to bring one back.'}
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
                        <Button type="button" variant="outline" size="sm" onClick={() => setShowsHelp(true)}>
                            <Keyboard aria-hidden="true" />
                            Shortcuts
                        </Button>
                    </>
                }
            />

            <section aria-label="Feed filters" className="overflow-hidden rounded-xl border border-border bg-card">
                <div className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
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
                                toggleClasses,
                                filters.onlyNew ? 'border-primary text-foreground' : 'border-border text-foreground-secondary hover:text-foreground',
                            )}
                        >
                            <Sparkles className={cn('size-3.5', filters.onlyNew && 'text-primary')} aria-hidden="true" />
                            New
                        </button>
                        <button
                            type="button"
                            aria-pressed={filters.onlyChanged}
                            onClick={() => updateFilter({ onlyChanged: !filters.onlyChanged })}
                            className={cn(
                                toggleClasses,
                                filters.onlyChanged ? 'border-primary text-foreground' : 'border-border text-foreground-secondary hover:text-foreground',
                            )}
                        >
                            <RefreshCw className={cn('size-3.5', filters.onlyChanged && 'text-primary')} aria-hidden="true" />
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
                            expired={filters.expired}
                            showBlocked={filters.showBlocked}
                            onChange={(patch) => updateFilter(patch)}
                        />
                        <button
                            type="button"
                            aria-expanded={showsMore}
                            aria-controls={moreFiltersId}
                            onClick={() => setShowsMore(!showsMore)}
                            className={cn(
                                toggleClasses,
                                'lg:hidden',
                                foldedCount > 0 ? 'border-primary/60 text-foreground' : 'border-border text-foreground-secondary hover:text-foreground',
                            )}
                        >
                            <SlidersHorizontal className="size-3.5" aria-hidden="true" />
                            Filters
                            {foldedCount > 0 && <span className="num text-primary">({foldedCount})</span>}
                            <ChevronDown className={cn('size-3.5 text-muted-foreground transition-transform', showsMore && 'rotate-180')} aria-hidden="true" />
                        </button>
                        {filtering && (
                            <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground" role="status">
                                <LoaderCircle className="size-3.5 animate-spin text-primary" aria-hidden="true" />
                                Updating…
                            </span>
                        )}
                    </div>
                </div>

                <div id={moreFiltersId} className={cn('border-t border-border-subtle px-4 py-3', !showsMore && 'max-lg:hidden')}>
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
                <div className="grid items-start gap-6 xl:grid-cols-[26rem_minmax(0,1fr)]">
                    <div className="rounded-xl border border-border bg-card">
                        <div
                            role="group"
                            aria-label="Bulk actions"
                            data-sticky-bar="top"
                            className={cn(
                                'top-(--topbar-height) z-10 flex flex-wrap items-center justify-between gap-3 rounded-t-xl border-b border-border bg-background px-4 py-2.5 sm:sticky sm:px-5',
                                // On a phone the bar takes two lines, so it only stays in view while it has something to act on.
                                chosen.length > 0 && 'sticky',
                            )}
                        >
                            <div className="flex flex-wrap items-center gap-4">
                                <Label className="cursor-pointer font-normal text-foreground-secondary">
                                    <Checkbox
                                        checked={allChosen}
                                        onCheckedChange={() => setPicked(allChosen ? [] : items.map((item) => item.clusterId))}
                                    />
                                    <span>Select all on this page</span>
                                </Label>
                                <span role="status" className="num text-xs text-muted-foreground">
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
                        <ul className="divide-y divide-border-subtle overflow-hidden rounded-b-xl" aria-label="Vacancies">
                            {items.map((item) => (
                                <FeedCard
                                    key={item.clusterId}
                                    item={item}
                                    selected={chosen.includes(item.clusterId)}
                                    isCurrent={item.clusterId === currentId}
                                    busy={busy}
                                    onToggle={() => toggle(item.clusterId)}
                                    onOpen={openFromClick(item)}
                                    onMove={(status) => move(item, status)}
                                />
                            ))}
                        </ul>
                    </div>
                    <ReadingPane
                        reading={reading}
                        row={items.find((item) => item.clusterId === reading?.cluster.id)}
                        loading={currentId !== null && reading !== null && reading.cluster.id !== currentId}
                        busy={busy}
                        lastMove={lastMove}
                        onMove={move}
                        onUndo={undo}
                    />
                </div>
            )}

            <Pagination label="Feed pages" pagination={pagination} noun="vacancies" nextLabel="Next" />

            {applying !== null && (
                <AppliedDialog
                    key={applying.clusterId}
                    item={applying}
                    today={today}
                    onClose={closeApplying}
                    onApplied={() => advanceFrom(applying, 'applied')}
                />
            )}
            <ShortcutHelp open={showsHelp} enabled={shortcutsOn} onOpenChange={setShowsHelp} onEnabledChange={setShortcutsOn} />
        </>
    );
}
