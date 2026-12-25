import { Link } from '@inertiajs/react';
import { Check, ChevronDown, Gauge, type LucideIcon, Search, SlidersHorizontal, X } from 'lucide-react';
import { type FormEvent, useMemo, useRef, useState } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Switch } from '@/components/ui/switch';
import type { FeedFilters, FeedIndexPageProps, FeedOption } from '@/contracts/pages';
import { cn } from '@/lib/utils';

export function buildFeedQuery(filters: FeedFilters): Record<string, string | string[]> {
    const query: Record<string, string | string[]> = {};

    const scalars: [string, string][] = [
        ['preset', filters.preset],
        ['source', filters.source],
        ['salary', filters.salary],
        ['q', filters.q],
        ['min_score', filters.minScore],
        ['employer', filters.employer],
    ];

    for (const [key, raw] of scalars) {
        const value = raw.trim();

        if (value !== '') {
            query[key] = value;
        }
    }

    const lists: [string, string[]][] = [
        ['status', filters.status],
        ['work_mode', filters.workMode],
        ['seniority', filters.seniority],
        ['technology', filters.technology],
        ['city', filters.city],
        ['contract', filters.contract],
    ];

    for (const [key, values] of lists) {
        if (values.length > 0) {
            query[key] = values;
        }
    }

    if (filters.closed) {
        query.closed = '1';
    }

    if (filters.expired) {
        query.expired = '1';
    }

    if (filters.showBlocked) {
        query.show_blocked = '1';
    }

    if (filters.onlyNew) {
        query.new = '1';
    }

    if (filters.onlyChanged) {
        query.changed = '1';
    }

    if (filters.sort !== 'score') {
        query.sort = filters.sort;
    }

    return query;
}

function sameSelection(left: string[], right: string[]): boolean {
    if (left.length !== right.length) {
        return false;
    }

    const rightSet = new Set(right);

    return left.every((item) => rightSet.has(item));
}

function triggerClasses(active: boolean): string {
    return cn(
        'inline-flex h-9 max-w-full items-center gap-1.5 rounded-lg border bg-background px-3 text-xs font-medium transition-colors outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50',
        active
            ? 'border-primary/60 text-foreground hover:border-primary'
            : 'border-border text-foreground-secondary hover:bg-surface-subtle hover:text-foreground',
    );
}

type MultiSelectFilterProps = {
    label: string;
    icon: LucideIcon;
    options: FeedOption[];
    selected: string[];
    onChange: (next: string[]) => void;
    searchable?: boolean;
    searchPlaceholder?: string;
    matchHint?: string;
};

export function MultiSelectFilter({
    label,
    icon: Icon,
    options,
    selected,
    onChange,
    searchable,
    searchPlaceholder = 'Filter options…',
    matchHint,
}: MultiSelectFilterProps) {
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<string[]>(selected);
    const [search, setSearch] = useState('');
    const skipAutoCommit = useRef(false);

    const showSearch = searchable ?? options.length > 6;
    const labelMap = useMemo(() => new Map(options.map((option) => [option.value, option.label])), [options]);

    const filteredOptions = useMemo(() => {
        const needle = search.trim().toLowerCase();

        if (needle === '') {
            return options;
        }

        return options.filter(
            (option) => option.label.toLowerCase().includes(needle) || option.value.toLowerCase().includes(needle),
        );
    }, [options, search]);

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            skipAutoCommit.current = false;
            setDraft(selected);
            setSearch('');
            setOpen(true);

            return;
        }

        setOpen(false);
        setSearch('');

        if (skipAutoCommit.current) {
            skipAutoCommit.current = false;

            return;
        }

        if (!sameSelection(draft, selected)) {
            onChange(draft);
        }
    };

    const toggleOption = (value: string) => {
        setDraft((current) => (current.includes(value) ? current.filter((item) => item !== value) : [...current, value]));
    };

    const applyAndClose = () => {
        skipAutoCommit.current = true;
        setOpen(false);
        setSearch('');

        if (!sameSelection(draft, selected)) {
            onChange(draft);
        }
    };

    const clearAndClose = () => {
        skipAutoCommit.current = true;
        setDraft([]);
        setOpen(false);
        setSearch('');

        if (selected.length > 0) {
            onChange([]);
        }
    };

    const activeLabels = selected.map((value) => labelMap.get(value) ?? value);

    return (
        <Popover open={open} onOpenChange={handleOpenChange}>
            <PopoverTrigger asChild>
                <button type="button" className={triggerClasses(selected.length > 0)} aria-expanded={open}>
                    <Icon className={cn('size-3.5 shrink-0', selected.length > 0 ? 'text-primary' : 'text-muted-foreground')} aria-hidden="true" />
                    <span className="shrink-0">{label}</span>
                    {selected.length > 0 && (
                        <>
                            <span aria-hidden="true" className="mx-0.5 h-3.5 w-px bg-border" />
                            {activeLabels.length <= 2 ? (
                                <span className="truncate font-semibold text-foreground">{activeLabels.join(', ')}</span>
                            ) : (
                                <span className="inline-flex items-center num text-xs leading-none font-medium text-primary">
                                    {selected.length}
                                </span>
                            )}
                        </>
                    )}
                    <ChevronDown className={cn('ml-0.5 size-3.5 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} aria-hidden="true" />
                </button>
            </PopoverTrigger>
            <PopoverContent className="w-72 overflow-hidden">
                {showSearch && (
                    <div className="relative flex items-center border-b border-border-subtle px-2.5 py-2">
                        <Search className="pointer-events-none size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <input
                            type="text"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={searchPlaceholder}
                            aria-label={`Search ${label}`}
                            className="h-6 min-w-0 flex-1 bg-transparent px-2 text-xs text-foreground outline-none placeholder:text-muted-foreground"
                            autoFocus
                        />
                        {search !== '' && (
                            <button
                                type="button"
                                onClick={() => setSearch('')}
                                aria-label="Clear option search"
                                className="rounded-sm p-0.5 text-muted-foreground hover:text-foreground"
                            >
                                <X className="size-3.5" aria-hidden="true" />
                            </button>
                        )}
                    </div>
                )}

                {matchHint !== undefined && (
                    <div className="border-b border-border-subtle px-3 py-1.5 text-xs text-muted-foreground">
                        {matchHint}
                    </div>
                )}

                <div className="max-h-60 overflow-y-auto p-1" role="listbox" aria-multiselectable="true" aria-label={label}>
                    {filteredOptions.length === 0 ? (
                        <p className="px-2.5 py-4 text-center text-xs text-muted-foreground">No matching options</p>
                    ) : (
                        filteredOptions.map((option) => {
                            const checked = draft.includes(option.value);

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    role="option"
                                    aria-selected={checked}
                                    onClick={() => toggleOption(option.value)}
                                    className={cn(
                                        'flex w-full items-center gap-2.5 rounded-md px-2.5 py-1.5 text-left text-xs transition-colors',
                                        checked
                                            ? 'font-medium text-foreground'
                                            : 'text-foreground-secondary hover:bg-accent hover:text-foreground',
                                    )}
                                >
                                    <span
                                        className={cn(
                                            'flex size-4 shrink-0 items-center justify-center rounded-[4px] border transition-colors',
                                            checked ? 'border-primary bg-primary text-primary-foreground' : 'border-muted-foreground bg-input-bg',
                                        )}
                                        aria-hidden="true"
                                    >
                                        {checked && <Check className="size-3 stroke-[2.5]" />}
                                    </span>
                                    <span className="min-w-0 flex-1 truncate">{option.label}</span>
                                </button>
                            );
                        })
                    )}
                </div>

                <div className="flex items-center justify-between gap-2 border-t border-border-subtle px-2.5 py-2">
                    <button
                        type="button"
                        disabled={draft.length === 0}
                        onClick={clearAndClose}
                        className="rounded-md px-2 py-1 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:pointer-events-none disabled:opacity-40"
                    >
                        Clear
                    </button>
                    <div className="flex items-center gap-2">
                        {draft.length > 0 && (
                            <span className="text-xs text-muted-foreground tabular-nums">{draft.length} selected</span>
                        )}
                        <Button type="button" size="xs" onClick={applyAndClose}>
                            Apply
                        </Button>
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    );
}

type SingleSelectFilterProps = {
    label: string;
    icon: LucideIcon;
    options: FeedOption[];
    value: string;
    emptyLabel: string;
    onChange: (next: string) => void;
    searchable?: boolean;
};

export function SingleSelectFilter({
    label,
    icon: Icon,
    options,
    value,
    emptyLabel,
    onChange,
    searchable,
}: SingleSelectFilterProps) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');

    const showSearch = searchable ?? options.length > 6;
    const selectedOption = options.find((option) => option.value === value);

    const filteredOptions = useMemo(() => {
        const needle = search.trim().toLowerCase();

        if (needle === '') {
            return options;
        }

        return options.filter(
            (option) => option.label.toLowerCase().includes(needle) || option.value.toLowerCase().includes(needle),
        );
    }, [options, search]);

    const pick = (next: string) => {
        setOpen(false);
        setSearch('');

        if (next !== value) {
            onChange(next);
        }
    };

    return (
        <Popover
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);
                if (!nextOpen) {
                    setSearch('');
                }
            }}
        >
            <PopoverTrigger asChild>
                <button type="button" className={triggerClasses(value !== '')} aria-expanded={open}>
                    <Icon className={cn('size-3.5 shrink-0', value !== '' ? 'text-primary' : 'text-muted-foreground')} aria-hidden="true" />
                    <span className="shrink-0">{label}</span>
                    {selectedOption !== undefined && (
                        <>
                            <span aria-hidden="true" className="mx-0.5 h-3.5 w-px bg-border" />
                            <span className="max-w-36 truncate font-semibold text-foreground">{selectedOption.label}</span>
                        </>
                    )}
                    <ChevronDown className={cn('ml-0.5 size-3.5 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} aria-hidden="true" />
                </button>
            </PopoverTrigger>
            <PopoverContent className="w-64 overflow-hidden">
                {showSearch && (
                    <div className="relative flex items-center border-b border-border-subtle px-2.5 py-2">
                        <Search className="pointer-events-none size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                        <input
                            type="text"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={`Search ${label.toLowerCase()}…`}
                            aria-label={`Search ${label}`}
                            className="h-6 min-w-0 flex-1 bg-transparent px-2 text-xs text-foreground outline-none placeholder:text-muted-foreground"
                            autoFocus
                        />
                    </div>
                )}

                <div className="max-h-60 overflow-y-auto p-1" role="listbox" aria-label={label}>
                    <button
                        type="button"
                        role="option"
                        aria-selected={value === ''}
                        onClick={() => pick('')}
                        className={cn(
                            'flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-xs transition-colors',
                            value === '' ? 'font-medium text-foreground' : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                        )}
                    >
                        <span>{emptyLabel}</span>
                        {value === '' && <Check className="size-3.5 shrink-0 text-primary" aria-hidden="true" />}
                    </button>

                    {filteredOptions.map((option) => {
                        const active = option.value === value;

                        return (
                            <button
                                key={option.value}
                                type="button"
                                role="option"
                                aria-selected={active}
                                onClick={() => pick(option.value)}
                                className={cn(
                                    'flex w-full items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-left text-xs transition-colors',
                                    active
                                        ? 'font-medium text-foreground'
                                        : 'text-foreground-secondary hover:bg-accent hover:text-foreground',
                                )}
                            >
                                <span className="truncate">{option.label}</span>
                                {active && <Check className="size-3.5 shrink-0 text-primary" aria-hidden="true" />}
                            </button>
                        );
                    })}

                    {filteredOptions.length === 0 && (
                        <p className="px-2.5 py-3 text-center text-xs text-muted-foreground">No matching options</p>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}

const SCORE_PRESETS = ['', '50', '65', '75', '85'];

export function ScoreFilterPopover({ value, onChange }: { value: string; onChange: (next: string) => void }) {
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState(value);

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            setDraft(value);
        }

        setOpen(nextOpen);
    };

    const commit = (next: string) => {
        setOpen(false);
        const trimmed = next.trim();

        if (trimmed !== value) {
            onChange(trimmed);
        }
    };

    const submitCustom = (event: FormEvent) => {
        event.preventDefault();
        commit(draft);
    };

    return (
        <Popover open={open} onOpenChange={handleOpenChange}>
            <PopoverTrigger asChild>
                <button type="button" className={triggerClasses(value !== '')} aria-expanded={open}>
                    <Gauge className={cn('size-3.5 shrink-0', value !== '' ? 'text-primary' : 'text-muted-foreground')} aria-hidden="true" />
                    <span>Min score</span>
                    {value !== '' && (
                        <>
                            <span aria-hidden="true" className="mx-0.5 h-3.5 w-px bg-border" />
                            <span className="num font-medium text-foreground">&ge; {value}</span>
                        </>
                    )}
                    <ChevronDown className={cn('ml-0.5 size-3.5 shrink-0 text-muted-foreground transition-transform', open && 'rotate-180')} aria-hidden="true" />
                </button>
            </PopoverTrigger>
            <PopoverContent className="w-64 p-3">
                <div className="flex flex-col gap-3">
                    <div className="flex flex-col gap-1.5">
                        <span className="eyebrow">Quick thresholds</span>
                        <div className="grid grid-cols-5 gap-1.5">
                            {SCORE_PRESETS.map((preset) => {
                                const active = value === preset;

                                return (
                                    <button
                                        key={preset || 'any'}
                                        type="button"
                                        onClick={() => commit(preset)}
                                        className={cn(
                                            'rounded-md border px-1.5 py-1 text-xs font-medium tabular-nums transition-colors',
                                            active
                                                ? 'border-primary text-foreground'
                                                : 'border-border text-foreground-secondary hover:bg-accent hover:text-foreground',
                                        )}
                                    >
                                        {preset === '' ? 'Any' : `${preset}+`}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <form onSubmit={submitCustom} className="flex items-center gap-2 border-t border-border-subtle pt-2.5">
                        <input
                            type="number"
                            min={0}
                            max={100}
                            value={draft}
                            onChange={(event) => setDraft(event.target.value)}
                            placeholder="Custom 0–100"
                            aria-label="Custom minimum score"
                            className="h-8 min-w-0 flex-1 rounded-lg border border-input bg-input-bg px-2.5 text-xs text-foreground tabular-nums outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50"
                        />
                        <Button type="submit" size="xs">
                            Apply
                        </Button>
                    </form>
                </div>
            </PopoverContent>
        </Popover>
    );
}

export function VisibilityFilterPopover({
    closed,
    expired,
    showBlocked,
    onChange,
}: {
    closed: boolean;
    expired: boolean;
    showBlocked: boolean;
    onChange: (patch: { closed?: boolean; expired?: boolean; showBlocked?: boolean }) => void;
}) {
    const count = (closed ? 1 : 0) + (expired ? 1 : 0) + (showBlocked ? 1 : 0);

    return (
        <Popover>
            <PopoverTrigger asChild>
                <button type="button" className={triggerClasses(count > 0)}>
                    <SlidersHorizontal className={cn('size-3.5 shrink-0', count > 0 ? 'text-primary' : 'text-muted-foreground')} aria-hidden="true" />
                    <span>Display</span>
                    {count > 0 && (
                        <span className="inline-flex items-center num text-xs leading-none font-medium text-primary">
                            {count}
                        </span>
                    )}
                </button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-72 p-3">
                <div className="flex flex-col gap-3">
                    <span className="eyebrow">Visibility options</span>
                    <div className="flex items-start justify-between gap-3">
                        <Label htmlFor="feed-opt-closed" className="flex cursor-pointer flex-col items-start gap-0.5 font-normal">
                            <span className="text-xs font-medium text-foreground">Include closed vacancies</span>
                            <span className="text-xs leading-4 text-muted-foreground">Show vacancies no longer listed on boards.</span>
                        </Label>
                        <Switch
                            id="feed-opt-closed"
                            checked={closed}
                            onCheckedChange={(checked) => onChange({ closed: checked })}
                        />
                    </div>
                    <div className="flex items-start justify-between gap-3 border-t border-border-subtle pt-3">
                        <Label htmlFor="feed-opt-expired" className="flex cursor-pointer flex-col items-start gap-0.5 font-normal">
                            <span className="text-xs font-medium text-foreground">Include expired vacancies</span>
                            <span className="text-xs leading-4 text-muted-foreground">Show vacancies past the closing date their boards state.</span>
                        </Label>
                        <Switch
                            id="feed-opt-expired"
                            checked={expired}
                            onCheckedChange={(checked) => onChange({ expired: checked })}
                        />
                    </div>
                    <div className="flex items-start justify-between gap-3 border-t border-border-subtle pt-3">
                        <Label htmlFor="feed-opt-blocked" className="flex cursor-pointer flex-col items-start gap-0.5 font-normal">
                            <span className="text-xs font-medium text-foreground">Show blocked companies</span>
                            <span className="text-xs leading-4 text-muted-foreground">Include offers from employers you blocked.</span>
                        </Label>
                        <Switch
                            id="feed-opt-blocked"
                            checked={showBlocked}
                            onCheckedChange={(checked) => onChange({ showBlocked: checked })}
                        />
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    );
}

type ChipSpec = {
    key: string;
    label: string;
    value: string;
    onRemove: () => void;
};

export function ActiveFilterChips({
    filters,
    options,
    clearAllUrl,
    onUpdate,
}: {
    filters: FeedFilters;
    options: FeedIndexPageProps['options'];
    clearAllUrl: string;
    onUpdate: (patch: Partial<FeedFilters>) => void;
}) {
    const labelOf = (list: FeedOption[], value: string): string => list.find((item) => item.value === value)?.label ?? value;
    const chips: ChipSpec[] = [];

    if (filters.q !== '') {
        chips.push({ key: 'q', label: 'Search', value: `“${filters.q}”`, onRemove: () => onUpdate({ q: '' }) });
    }

    if (filters.employer !== '') {
        chips.push({
            key: 'employer',
            label: 'Employer',
            value: filters.employerName ?? 'Selected employer',
            onRemove: () => onUpdate({ employer: '', employerName: null }),
        });
    }

    if (filters.preset !== '') {
        chips.push({
            key: 'preset',
            label: 'Preset',
            value: labelOf(options.presets, filters.preset),
            onRemove: () => onUpdate({ preset: '' }),
        });
    }

    if (filters.minScore !== '') {
        chips.push({
            key: 'min_score',
            label: 'Min score',
            value: `≥ ${filters.minScore}`,
            onRemove: () => onUpdate({ minScore: '' }),
        });
    }

    if (filters.source !== '') {
        chips.push({
            key: 'source',
            label: 'Source',
            value: labelOf(options.sources, filters.source),
            onRemove: () => onUpdate({ source: '' }),
        });
    }

    if (filters.salary !== '') {
        chips.push({
            key: 'salary',
            label: 'Salary',
            value: labelOf(options.salaryPresence, filters.salary),
            onRemove: () => onUpdate({ salary: '' }),
        });
    }

    for (const value of filters.workMode) {
        chips.push({
            key: `work_mode:${value}`,
            label: 'Work mode',
            value: labelOf(options.workModes, value),
            onRemove: () => onUpdate({ workMode: filters.workMode.filter((item) => item !== value) }),
        });
    }

    for (const value of filters.seniority) {
        chips.push({
            key: `seniority:${value}`,
            label: 'Seniority',
            value: labelOf(options.seniorities, value),
            onRemove: () => onUpdate({ seniority: filters.seniority.filter((item) => item !== value) }),
        });
    }

    for (const value of filters.technology) {
        chips.push({
            key: `technology:${value}`,
            label: 'Tech',
            value: labelOf(options.technologies, value),
            onRemove: () => onUpdate({ technology: filters.technology.filter((item) => item !== value) }),
        });
    }

    for (const value of filters.city) {
        chips.push({
            key: `city:${value}`,
            label: 'City',
            value: labelOf(options.cities, value),
            onRemove: () => onUpdate({ city: filters.city.filter((item) => item !== value) }),
        });
    }

    for (const value of filters.contract) {
        chips.push({
            key: `contract:${value}`,
            label: 'Contract',
            value: labelOf(options.contractTypes, value),
            onRemove: () => onUpdate({ contract: filters.contract.filter((item) => item !== value) }),
        });
    }

    for (const value of filters.status) {
        chips.push({
            key: `status:${value}`,
            label: 'Status',
            value: labelOf(options.statuses, value),
            onRemove: () => onUpdate({ status: filters.status.filter((item) => item !== value) }),
        });
    }

    if (filters.onlyNew) {
        chips.push({
            key: 'new',
            label: 'Since last visit',
            value: 'Only new',
            onRemove: () => onUpdate({ onlyNew: false }),
        });
    }

    if (filters.onlyChanged) {
        chips.push({
            key: 'changed',
            label: 'Since last visit',
            value: 'Only changed',
            onRemove: () => onUpdate({ onlyChanged: false }),
        });
    }

    if (filters.closed) {
        chips.push({
            key: 'closed',
            label: 'Display',
            value: 'Include closed',
            onRemove: () => onUpdate({ closed: false }),
        });
    }

    if (filters.expired) {
        chips.push({
            key: 'expired',
            label: 'Display',
            value: 'Include expired',
            onRemove: () => onUpdate({ expired: false }),
        });
    }

    if (filters.showBlocked) {
        chips.push({
            key: 'show_blocked',
            label: 'Display',
            value: 'Show blocked',
            onRemove: () => onUpdate({ showBlocked: false }),
        });
    }

    if (chips.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border-subtle px-4 py-2.5 sm:px-5">
            <div className="flex flex-wrap items-center gap-1.5">
                <span className="mr-1 text-xs font-medium text-muted-foreground">Active:</span>
                {chips.map((chip) => (
                    <span
                        key={chip.key}
                        className="inline-flex items-center gap-1 max-w-full rounded-full border border-border py-1 pr-1.5 pl-3 text-xs text-foreground"
                    >
                        <span className="text-muted-foreground">{chip.label}:</span>
                        <span className="min-w-0 truncate font-medium text-foreground">{chip.value}</span>
                        <button
                            type="button"
                            onClick={chip.onRemove}
                            aria-label={`Remove ${chip.label}: ${chip.value}`}
                            className="shrink-0 rounded-full p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                        >
                            <X className="size-3" aria-hidden="true" />
                        </button>
                    </span>
                ))}
            </div>
            <Link href={clearAllUrl} className={buttonVariants({ variant: 'ghost', size: 'xs' })}>
                Clear all
            </Link>
        </div>
    );
}
