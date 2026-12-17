import { Head, Link, router } from '@inertiajs/react';
import { ArrowUp, ChevronRight, CircleMinus, Download, ListFilter, Rss, SearchX } from 'lucide-react';
import { type FormEvent, useEffect, useId, useState } from 'react';
import EmptyState from '@/components/EmptyState';
import AppliedMarker from '@/components/AppliedMarker';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import FeedQuickActions from '@/components/FeedQuickActions';
import LocalTime from '@/components/LocalTime';
import { cn } from '@/lib/utils';
import PageHeader from '@/components/PageHeader';
import type { FeedFilters, FeedIndexPageProps, FeedOption, FeedRow } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

const inputClasses = `mt-1 w-full field`;
const labelClasses = 'block text-xs font-medium uppercase tracking-wide text-muted-foreground';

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

function CheckGroup({ legend, name, options, selected }: { legend: string; name: string; options: FeedOption[]; selected: string[] }) {
    if (options.length === 0) {
        return null;
    }

    return (
        <fieldset>
            <legend className={labelClasses}>{legend}</legend>
            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                {options.map((option) => (
                    <label key={option.value} className="inline-flex items-center gap-1.5 text-sm">
                        <input
                            type="checkbox"
                            name={name}
                            value={option.value}
                            defaultChecked={selected.includes(option.value)}
                            className="size-4 rounded accent-primary"
                        />
                        {option.label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function Select({ label, name, value, options, emptyLabel }: { label: string; name: string; value: string; options: FeedOption[]; emptyLabel: string }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className={labelClasses}>
                {label}
            </label>
            <select id={id} name={name} defaultValue={value} className={inputClasses}>
                <option value="">{emptyLabel}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

/** The score tile's tint: strong matches stand out, weak ones recede. The number is always shown. */
function scoreTone(score: number): string {
    if (score >= 80) {
        return 'bg-success/12 text-success ring-success/25';
    }

    if (score >= 50) {
        return 'bg-primary/12 text-primary ring-primary/25';
    }

    return 'bg-muted text-muted-foreground ring-border';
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
                'rounded-xl border bg-card p-5 transition-colors outline-none hover:border-primary/25 focus-visible:ring-2 focus-visible:ring-ring',
                selected && 'border-primary/40 bg-primary/5',
            )}
        >
            <div className="flex items-start gap-4">
                <input
                    type="checkbox"
                    checked={selected}
                    onChange={onToggle}
                    aria-label={`Select ${item.title}`}
                    className="mt-1 size-4 shrink-0 rounded accent-primary"
                />
                <div className={cn('flex w-14 shrink-0 flex-col items-center rounded-lg py-1.5 ring-1 ring-inset', scoreTone(item.score))}>
                    <span className="text-xl font-semibold leading-tight tabular-nums">{item.score}</span>
                    <span className="text-[10px] uppercase tracking-wide opacity-80">score</span>
                </div>

                <div className="min-w-0 flex-1">
                    <h2 className="text-base font-semibold">
                        <Link href={item.urls.show} className="rounded-sm text-foreground transition-colors hover:text-primary">
                            {item.title}
                        </Link>
                    </h2>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {item.urls.employer !== null && item.employerName !== null ? (
                            <Link href={item.urls.employer} className="rounded-sm transition-colors hover:text-primary hover:underline">
                                {item.employerName}
                                <span className="sr-only">: show only this employer</span>
                            </Link>
                        ) : (
                            (item.employerName ?? 'Employer unknown')
                        )}
                        {item.isNew && (
                            <span className="ml-2 rounded-full border border-success/30 bg-success/10 px-2 py-0.5 text-xs font-medium text-success">
                                New
                            </span>
                        )}
                        {item.isChanged && !item.isNew && (
                            <span className="ml-2 rounded-full border border-warning/30 bg-warning/10 px-2 py-0.5 text-xs font-medium text-warning">
                                Changed
                            </span>
                        )}
                        {item.block !== null && (
                            <span className="ml-2">
                                <BlockedBadge />
                            </span>
                        )}
                        {item.isClosed && (
                            <span className="ml-2 rounded-full border border-input bg-muted px-2 py-0.5 text-xs font-medium text-foreground/90">
                                <CircleMinus className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />No longer listed
                            </span>
                        )}
                        {item.sourceCount > 1 && (
                            <span className="ml-2 rounded-full border border-primary/30 bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                {item.sourceCount} sources
                                <span className="sr-only"> ({item.sources.join(', ')})</span>
                            </span>
                        )}
                        {item.workflowStatus !== 'new' && (
                            <span className="ml-2 rounded-full border border-info/30 bg-info/10 px-2 py-0.5 text-xs font-medium capitalize text-info">
                                {item.workflowStatus}
                            </span>
                        )}
                    </p>

                    <p className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-sm text-foreground/90">
                        <span>{item.workModes.length > 0 ? item.workModes.join(' or ') : (item.workMode ?? 'Work mode unspecified')}</span>
                        {item.seniority !== null && <span>{item.seniority}</span>}
                        {item.salary !== null ? <span className="font-medium">{item.salary}</span> : <span className="text-muted-foreground">Salary not published</span>}
                    </p>

                    {item.technologies.length > 0 && (
                        <ul className="mt-2 flex flex-wrap gap-1.5" aria-label="Technologies">
                            {item.technologies.map((technology) => (
                                <li key={technology} className="rounded border border-border bg-muted/40 px-1.5 py-0.5 text-xs text-foreground/90">
                                    {technology}
                                </li>
                            ))}
                        </ul>
                    )}

                    <p className="mt-2 text-xs text-muted-foreground">
                        {item.sourceCount === 1 ? 'Listed on' : `Listed on ${item.sourceCount} sources:`} {item.sources.join(', ')} · matched by{' '}
                        {item.presetName} · {item.publishedAt !== null ? 'published ' : 'first seen '}
                        <LocalTime value={item.publishedAt ?? item.firstSeenAt} />
                        {item.materialChangeAt !== null && (
                            <>
                                {' '}
                                · changed <LocalTime value={item.materialChangeAt} />
                            </>
                        )}
                    </p>

                    {item.applied !== null && <AppliedMarker on={item.applied.on} via={item.applied.via} />}

                    <FeedQuickActions item={item} today={today} onDone={onActed} />

                    {item.employerId !== null && (
                        <div className="mt-2">
                            <BlockCompanyControl employerId={item.employerId} employerName={item.employerName} block={item.block} />
                        </div>
                    )}
                </div>
            </div>
        </li>
    );
}

export default function FeedIndex({ filters, options, items, today, paging, urls }: FeedIndexPageProps) {
    const filtered = hasActiveFilters(filters);
    const searchId = useId();
    const scoreId = useId();
    const [picked, setPicked] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const chosen = picked.filter((id) => items.some((item) => item.clusterId === id));
    const allChosen = items.length > 0 && chosen.length === items.length;
    const [acted, setActed] = useState<{ clusterId: string; position: number } | null>(null);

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

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const query: Record<string, string | string[]> = {};

        for (const name of ['preset', 'source', 'salary', 'q', 'min_score', 'employer']) {
            const value = String(form.get(name) ?? '').trim();

            if (value !== '') {
                query[name] = value;
            }
        }

        for (const name of ['status', 'work_mode', 'seniority', 'technology', 'city', 'contract']) {
            const values = form.getAll(name).map(String);

            if (values.length > 0) {
                query[name] = values;
            }
        }

        for (const name of ['closed', 'show_blocked', 'new', 'changed']) {
            if (form.get(name) === '1') {
                query[name] = '1';
            }
        }

        router.get(urls.feed, query, { preserveScroll: false });
    };

    return (
        <>
            <Head title="Feed" />
            <PageHeader
                title="Feed"
                icon={Rss}
                description={
                    <>
                        One entry per vacancy, even when several sources list it. Best match first; open an entry to see where it
                        is listed and why it matched.
                        {filters.status.length === 0 &&
                            ' Dismissed and archived vacancies are hidden; tick them under Status to see and restore them.'}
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

            <form
                key={JSON.stringify(filters)}
                onSubmit={apply}
                aria-label="Feed filters"
                className="flex flex-col gap-4 rounded-xl border bg-card p-5"
            >
                <div className="grid gap-4 md:grid-cols-4">
                    <div className="md:col-span-2">
                        <label htmlFor={searchId} className={labelClasses}>
                            Search title or employer
                        </label>
                        <input id={searchId} name="q" type="search" maxLength={100} defaultValue={filters.q} className={inputClasses} />
                    </div>
                    <Select label="Preset" name="preset" value={filters.preset} options={options.presets} emptyLabel="Any preset" />
                    <div>
                        <label htmlFor={scoreId} className={labelClasses}>
                            Minimum score
                        </label>
                        <input
                            id={scoreId}
                            name="min_score"
                            type="number"
                            min={0}
                            max={100}
                            defaultValue={filters.minScore}
                            className={inputClasses}
                        />
                    </div>
                    <Select label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="Any source" />
                    <Select label="Salary" name="salary" value={filters.salary} options={options.salaryPresence} emptyLabel="Any" />
                </div>

                <CheckGroup legend="Work mode" name="work_mode" options={options.workModes} selected={filters.workMode} />
                <CheckGroup legend="Seniority" name="seniority" options={options.seniorities} selected={filters.seniority} />
                <CheckGroup legend="Technology (all of)" name="technology" options={options.technologies} selected={filters.technology} />
                <CheckGroup legend="City (any of)" name="city" options={options.cities} selected={filters.city} />
                <CheckGroup legend="Contract (any of)" name="contract" options={options.contractTypes} selected={filters.contract} />
                <CheckGroup legend="Status" name="status" options={options.statuses} selected={filters.status} />

                {filters.employer !== '' && (
                    <p className="flex flex-wrap items-center gap-2 text-sm">
                        <input type="hidden" name="employer" value={filters.employer} />
                        Only {filters.employerName ?? 'one employer'}
                        <Link href={urls.withoutEmployer} className="link">
                            Show every employer
                        </Link>
                    </p>
                )}

                <label className="inline-flex items-center gap-1.5 text-sm">
                    <input type="checkbox" name="new" value="1" defaultChecked={filters.onlyNew} className="size-4 rounded accent-primary" />
                    Only new since your last visit
                </label>

                <label className="inline-flex items-center gap-1.5 text-sm">
                    <input type="checkbox" name="changed" value="1" defaultChecked={filters.onlyChanged} className="size-4 rounded accent-primary" />
                    Only changed since your last visit
                </label>

                <label className="inline-flex items-center gap-1.5 text-sm">
                    <input type="checkbox" name="closed" value="1" defaultChecked={filters.closed} className="size-4 rounded accent-primary" />
                    Include vacancies that are no longer listed
                </label>

                <label className="inline-flex items-center gap-1.5 text-sm">
                    <input
                        type="checkbox"
                        name="show_blocked"
                        value="1"
                        defaultChecked={filters.showBlocked}
                        className="size-4 rounded accent-primary"
                    />
                    Show blocked companies
                </label>

                <div className="flex flex-wrap gap-3">
                    <button type="submit" className={buttonVariants()}>
                        <ListFilter aria-hidden="true" />
                        Apply filters
                    </button>
                    {filtered && (
                        <Link href={urls.feed} className={buttonVariants({ variant: 'outline' })}>
                            Clear filters
                        </Link>
                    )}
                </div>
            </form>

            {items.length === 0 ? (
                filtered ? (
                    <EmptyState className="mt-6" icon={SearchX} title="No vacancies match these filters.">
                        Loosen a filter or clear them all.
                    </EmptyState>
                ) : (
                    <EmptyState className="mt-6" icon={Rss} title="Your feed is empty.">
                        A vacancy appears here when an active preset selects it. Check that a preset has an active version, and
                        preview it against the stored listings.
                    </EmptyState>
                )
            ) : (
                <>
                    <div role="group" aria-label="Bulk actions" className="sticky top-16 z-10 mt-6 flex flex-wrap items-center gap-3 rounded-xl border bg-card/90 px-4 py-2 backdrop-blur-md">
                        <label className="inline-flex items-center gap-1.5 text-sm">
                            <input
                                type="checkbox"
                                checked={allChosen}
                                onChange={() => setPicked(allChosen ? [] : items.map((item) => item.clusterId))}
                                className="size-4 rounded accent-primary"
                            />
                            Select all on this page
                        </label>
                        <span role="status" className="text-sm text-muted-foreground">
                            {chosen.length} selected
                        </span>
                        <button type="button" disabled={chosen.length === 0 || busy} onClick={() => act('seen')} className={buttonVariants({ variant: 'outline' })}>
                            Mark as seen
                        </button>
                        <button type="button" disabled={chosen.length === 0 || busy} onClick={() => act('dismiss')} className={buttonVariants({ variant: 'outline' })}>
                            Dismiss
                        </button>
                    </div>
                    <ul className="mt-3 flex flex-col gap-3" aria-label="Vacancies">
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
                </>
            )}

            {(paging.firstUrl !== null || paging.nextUrl !== null) && (
                <nav aria-label="Feed pages" className="mt-6 flex items-center justify-between gap-3">
                    {paging.firstUrl !== null ? (
                        <Link href={paging.firstUrl} className={buttonVariants({ variant: 'outline' })}>
                            <ArrowUp aria-hidden="true" />
                            Back to the top
                        </Link>
                    ) : (
                        <span />
                    )}
                    {paging.nextUrl !== null && (
                        <Link href={paging.nextUrl} className={buttonVariants({ variant: 'outline' })}>
                            Next
                            <ChevronRight aria-hidden="true" />
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
