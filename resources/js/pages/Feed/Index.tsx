import { Head, Link, router } from '@inertiajs/react';
import { ChevronDown, CircleMinus, Download, Layers, ListFilter, Rss, SearchX, SlidersHorizontal, Sparkles } from 'lucide-react';
import { type FormEvent, useEffect, useId, useState } from 'react';
import AppliedMarker from '@/components/AppliedMarker';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import BlockedBadge from '@/components/BlockedBadge';
import EmptyState from '@/components/EmptyState';
import FeedQuickActions from '@/components/FeedQuickActions';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PaginationBar from '@/components/PaginationBar';
import ScoreTile from '@/components/ScoreTile';
import { StatusPill, WorkflowStatusBadge } from '@/components/StatusBadges';
import TechChip from '@/components/TechChip';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { FeedFilters, FeedIndexPageProps, FeedOption, FeedRow } from '@/contracts/pages';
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

function countAdvancedFilters(filters: FeedFilters): number {
    return (
        filters.workMode.length +
        filters.seniority.length +
        filters.technology.length +
        filters.city.length +
        filters.contract.length +
        filters.status.length +
        (filters.onlyNew ? 1 : 0) +
        (filters.onlyChanged ? 1 : 0) +
        (filters.closed ? 1 : 0) +
        (filters.showBlocked ? 1 : 0)
    );
}

function CheckGroup({ legend, name, options, selected }: { legend: string; name: string; options: FeedOption[]; selected: string[] }) {
    if (options.length === 0) {
        return null;
    }

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="text-sm font-medium text-foreground">{legend}</legend>
            <div className="flex flex-wrap gap-x-5 gap-y-2.5">
                {options.map((option) => {
                    const id = `${name}-${option.value}`;

                    return (
                        <Label key={option.value} htmlFor={id} className="cursor-pointer font-normal text-foreground-secondary">
                            <Checkbox id={id} name={name} value={option.value} defaultChecked={selected.includes(option.value)} />
                            <span>{option.label}</span>
                        </Label>
                    );
                })}
            </div>
        </fieldset>
    );
}

function SelectField({
    label,
    name,
    value,
    options,
    emptyLabel,
}: {
    label: string;
    name: string;
    value: string;
    options: FeedOption[];
    emptyLabel: string;
}) {
    const id = useId();

    return (
        <FormField label={label} htmlFor={id}>
            <NativeSelect id={id} name={name} defaultValue={value} className="w-full">
                <NativeSelectOption value="">{emptyLabel}</NativeSelectOption>
                {options.map((option) => (
                    <NativeSelectOption key={option.value} value={option.value}>
                        {option.label}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </FormField>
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
                <ScoreTile score={item.score} size="sm" />

                <div className="flex min-w-0 flex-1 flex-col gap-2.5">
                    <div className="flex flex-col gap-1">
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

                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm leading-6 text-foreground-secondary">
                        <span>{item.workModes.length > 0 ? item.workModes.join(' or ') : (item.workMode ?? 'Work mode unspecified')}</span>
                        {item.seniority !== null && (
                            <>
                                <span aria-hidden="true" className="text-border">
                                    ·
                                </span>
                                <span>{item.seniority}</span>
                            </>
                        )}
                        <span aria-hidden="true" className="text-border">
                            ·
                        </span>
                        {item.salary !== null ? (
                            <span className="font-medium text-foreground">{item.salary}</span>
                        ) : (
                            <span className="text-muted-foreground">Salary not published</span>
                        )}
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

export default function FeedIndex({ filters, options, items, today, paging, urls }: FeedIndexPageProps) {
    const filtered = hasActiveFilters(filters);
    const advancedCount = countAdvancedFilters(filters);
    const searchId = useId();
    const scoreId = useId();
    const newId = useId();
    const changedId = useId();
    const closedId = useId();
    const showBlockedId = useId();
    const [advancedOpen, setAdvancedOpen] = useState(() => advancedCount > 0);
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
                className="flex flex-col gap-5 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6"
            >
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-6">
                    <FormField label="Search title or employer" htmlFor={searchId} className="sm:col-span-2">
                        <Input id={searchId} name="q" type="search" maxLength={100} defaultValue={filters.q} placeholder="Keyword or company…" />
                    </FormField>
                    <SelectField label="Preset" name="preset" value={filters.preset} options={options.presets} emptyLabel="Any preset" />
                    <FormField label="Minimum score" htmlFor={scoreId}>
                        <Input
                            id={scoreId}
                            name="min_score"
                            type="number"
                            min={0}
                            max={100}
                            defaultValue={filters.minScore}
                            placeholder="0–100"
                        />
                    </FormField>
                    <SelectField label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="Any source" />
                    <SelectField label="Salary" name="salary" value={filters.salary} options={options.salaryPresence} emptyLabel="Any" />
                </div>

                {filters.employer !== '' && (
                    <div className="flex flex-wrap items-center gap-2 rounded-lg border border-border-subtle bg-surface-subtle px-3.5 py-2 text-sm">
                        <input type="hidden" name="employer" value={filters.employer} />
                        <span className="text-foreground-secondary">Filtering by employer:</span>
                        <span className="font-medium text-foreground">{filters.employerName ?? 'One employer'}</span>
                        <Link href={urls.withoutEmployer} className="link ml-auto text-xs">
                            Show every employer
                        </Link>
                    </div>
                )}

                <Collapsible open={advancedOpen} onOpenChange={setAdvancedOpen} className="flex flex-col gap-4 border-t border-border-subtle pt-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <CollapsibleTrigger asChild>
                            <Button type="button" variant="outline" size="sm">
                                <SlidersHorizontal aria-hidden="true" />
                                More filters
                                {advancedCount > 0 && (
                                    <Badge variant="secondary" className="ml-1 bg-primary/15 px-1.5 text-primary">
                                        {advancedCount}
                                    </Badge>
                                )}
                                <ChevronDown
                                    className={cn('ml-0.5 size-3.5 transition-transform', advancedOpen && 'rotate-180')}
                                    aria-hidden="true"
                                />
                            </Button>
                        </CollapsibleTrigger>

                        <div className="flex flex-wrap items-center gap-2.5">
                            {filtered && (
                                <Link href={urls.feed} className={buttonVariants({ variant: 'outline' })}>
                                    Clear filters
                                </Link>
                            )}
                            <Button type="submit">
                                <ListFilter aria-hidden="true" />
                                Apply filters
                            </Button>
                        </div>
                    </div>

                    <CollapsibleContent forceMount className="flex flex-col gap-5 pt-2 data-[state=closed]:hidden">
                        <div className="grid gap-5 lg:grid-cols-2">
                            <CheckGroup legend="Work mode" name="work_mode" options={options.workModes} selected={filters.workMode} />
                            <CheckGroup legend="Seniority" name="seniority" options={options.seniorities} selected={filters.seniority} />
                            <CheckGroup legend="Technology (all of)" name="technology" options={options.technologies} selected={filters.technology} />
                            <CheckGroup legend="City (any of)" name="city" options={options.cities} selected={filters.city} />
                            <CheckGroup legend="Contract (any of)" name="contract" options={options.contractTypes} selected={filters.contract} />
                            <CheckGroup legend="Status" name="status" options={options.statuses} selected={filters.status} />
                        </div>

                        <div className="flex flex-wrap gap-x-6 gap-y-3 border-t border-border-subtle pt-4">
                            <Label htmlFor={newId} className="cursor-pointer font-normal text-foreground-secondary">
                                <Checkbox id={newId} name="new" value="1" defaultChecked={filters.onlyNew} />
                                <span>Only new since your last visit</span>
                            </Label>
                            <Label htmlFor={changedId} className="cursor-pointer font-normal text-foreground-secondary">
                                <Checkbox id={changedId} name="changed" value="1" defaultChecked={filters.onlyChanged} />
                                <span>Only changed since your last visit</span>
                            </Label>
                            <Label htmlFor={closedId} className="cursor-pointer font-normal text-foreground-secondary">
                                <Checkbox id={closedId} name="closed" value="1" defaultChecked={filters.closed} />
                                <span>Include vacancies that are no longer listed</span>
                            </Label>
                            <Label htmlFor={showBlockedId} className="cursor-pointer font-normal text-foreground-secondary">
                                <Checkbox id={showBlockedId} name="show_blocked" value="1" defaultChecked={filters.showBlocked} />
                                <span>Show blocked companies</span>
                            </Label>
                        </div>
                    </CollapsibleContent>
                </Collapsible>
            </form>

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
                                {chosen.length} selected
                            </span>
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

            <PaginationBar label="Feed pages" firstUrl={paging.firstUrl} nextUrl={paging.nextUrl} nextLabel="Next" />
        </>
    );
}
