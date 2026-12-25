import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowRight,
    Ban,
    Bot,
    Check,
    ChevronRight,
    Clock,
    Copy,
    Database,
    ExternalLink,
    Gauge,
    Globe,
    Layers,
    type LucideIcon,
    MessageSquare,
    Search,
    Send,
    Settings,
    SlidersHorizontal,
    Sparkles,
    Users,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useId, useMemo, useState } from 'react';
import FormField from '@/components/FormField';
import PageHeader from '@/components/PageHeader';
import {
    countSaved,
    type FormValues,
    initialValues,
    isVisible,
    parseTerms,
    SettingFieldRow,
    SettingsFormFooter,
    TIMEZONE_LIST_ID,
    WindowSummaryBanner,
} from '@/components/SettingsField';
import { StatusPill } from '@/components/StatusBadges';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { SettingField, SettingsGroup, SettingsPageProps } from '@/contracts/pages';
import { cn } from '@/lib/utils';

type BoardSection = {
    name: string;
    settings: SettingField[];
};

type NavTab = {
    id: string;
    label: string;
    icon: LucideIcon;
    group: 'workspace' | 'integrations';
    badge?: ReactNode;
    dotTone?: 'success' | 'warning' | 'muted';
};

function errorFor(errors: Record<string, string | undefined>, field: string): string | undefined {
    return errors[field] ?? Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];
}

function CardTitleBar({
    icon: Icon,
    title,
    description,
    headingId,
    right,
}: {
    icon: LucideIcon;
    title: string;
    description?: string;
    headingId: string;
    right?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-border-subtle px-5 py-4 sm:px-6 sm:py-5">
            <div className="flex min-w-0 items-start gap-3.5">
                <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg border border-primary/25 bg-primary/10 text-primary">
                    <Icon className="size-4" aria-hidden="true" />
                </span>
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 id={headingId} className="text-base font-semibold tracking-tight text-foreground sm:text-lg">
                        {title}
                    </h2>
                    {description !== undefined && <p className="text-sm leading-6 text-muted-foreground">{description}</p>}
                </div>
            </div>
            {right !== undefined && <div className="flex shrink-0 flex-wrap items-center gap-2">{right}</div>}
        </div>
    );
}

function SubSectionHeader({ icon: Icon, title, description }: { icon?: LucideIcon; title: string; description?: string }) {
    return (
        <div className="flex flex-col gap-0.5">
            <h3 className="flex items-center gap-2 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                {Icon !== undefined && <Icon className="size-3.5 text-primary" aria-hidden="true" />}
                {title}
            </h3>
            {description !== undefined && <p className="text-xs leading-5 text-muted-foreground">{description}</p>}
        </div>
    );
}

function TimezoneCard({ url, timezone, timezones }: { url: string; timezone: string; timezones: string[] }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm({ timezone });
    const headingId = useId();
    const inputId = useId();

    const browserTimezone = useMemo(() => {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone;
        } catch {
            return null;
        }
    }, []);

    const canUseBrowserTimezone =
        browserTimezone !== null && timezones.includes(browserTimezone) && data.timezone !== browserTimezone;

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar
                icon={Globe}
                title="Your timezone"
                description="Times across Sift are shown in your timezone. The collection window follows it while both stay in the same zone."
                headingId={headingId}
            />
            <form onSubmit={save} noValidate>
                <div className="flex flex-col gap-4 p-5 sm:p-6">
                    <FormField
                        label="Display timezone"
                        htmlFor={inputId}
                        hint="Type to search, for example Europe/Warsaw."
                        error={errors.timezone}
                    >
                        <div className="flex flex-col gap-2.5 sm:flex-row sm:items-center">
                            <div className="relative flex w-full items-center sm:max-w-sm">
                                <Globe className="pointer-events-none absolute left-3 size-4 text-muted-foreground" aria-hidden="true" />
                                <Input
                                    id={inputId}
                                    type="text"
                                    list={TIMEZONE_LIST_ID}
                                    spellCheck={false}
                                    autoComplete="off"
                                    value={data.timezone}
                                    onChange={(event) => setData('timezone', event.target.value)}
                                    aria-invalid={errors.timezone !== undefined}
                                    className="pl-9"
                                />
                            </div>
                            {canUseBrowserTimezone && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setData('timezone', browserTimezone)}
                                    className="w-fit shrink-0"
                                >
                                    Use browser timezone ({browserTimezone})
                                </Button>
                            )}
                        </div>
                    </FormField>
                </div>
                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel="Save your timezone"
                    left={
                        isDirty ? undefined : (
                            <p className="text-xs leading-5 text-muted-foreground">Applied immediately across Feed, Listings and Analytics.</p>
                        )
                    }
                />
            </form>
        </section>
    );
}

function RetentionCard({ url, settings }: { url: string; settings: SettingField[] }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(settings));
    const headingId = useId();
    const savedCount = countSaved(settings);

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar
                icon={Database}
                title="Fetched pages"
                description="Control how long raw job board responses are retained on disk for parser debugging."
                headingId={headingId}
                right={
                    savedCount > 0 ? (
                        <StatusPill tone="primary">{savedCount} customized</StatusPill>
                    ) : undefined
                }
            />
            <form onSubmit={save} noValidate>
                <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    {settings
                        .filter((setting) => isVisible(setting, data))
                        .map((setting) => (
                            <SettingFieldRow
                                key={setting.field}
                                setting={setting}
                                value={data[setting.field] ?? ''}
                                error={errorFor(errors, setting.field)}
                                onChange={(value) => setData(setting.field, value)}
                                onReset={() => router.put(url, { reset: [setting.field] }, { preserveScroll: true })}
                            />
                        ))}
                </div>
                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel="Save fetched pages"
                />
            </form>
        </section>
    );
}

function ShortcutCards({ presetsUrl }: { presetsUrl: string }) {
    const { nav } = usePage().props;

    const shortcuts = [
        {
            title: 'Blocked companies',
            description: 'Hidden from the Feed, Listings and Dashboard, and never alerted.',
            href: nav.blockedCompanies,
            icon: Ban,
        },
        {
            title: 'Matching presets',
            description: 'Configure roles, skills, salary targets and alert thresholds.',
            href: presetsUrl,
            icon: SlidersHorizontal,
        },
    ];

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {shortcuts.map((shortcut) => (
                <Link
                    key={shortcut.href}
                    href={shortcut.href}
                    className="group flex items-start justify-between gap-4 rounded-xl border border-border bg-card p-5 shadow-xs transition-colors hover:border-primary/45 hover:bg-surface-subtle/60"
                >
                    <div className="flex min-w-0 items-start gap-3.5">
                        <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg border border-border-subtle bg-surface-subtle text-muted-foreground transition-colors group-hover:border-primary/25 group-hover:bg-primary/10 group-hover:text-primary">
                            <shortcut.icon className="size-4" aria-hidden="true" />
                        </span>
                        <div className="flex min-w-0 flex-col gap-1">
                            <span className="text-sm font-semibold text-foreground">{shortcut.title}</span>
                            <span className="text-xs leading-5 text-muted-foreground">{shortcut.description}</span>
                        </div>
                    </div>
                    <ArrowRight
                        className="mt-1 size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:text-primary"
                        aria-hidden="true"
                    />
                </Link>
            ))}
        </div>
    );
}

function CollectionWindowCard({ url, settings }: { url: string; settings: SettingField[] }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(settings));
    const headingId = useId();
    const visible = settings.filter((setting) => isVisible(setting, data));
    const anyTimeSetting = visible.find((setting) => setting.field === 'collection_window_any_time');
    const detailSettings = visible.filter((setting) => setting.field !== 'collection_window_any_time');
    const anyTime = data.collection_window_any_time === true;
    const savedCount = countSaved(settings);

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar
                icon={Clock}
                title="Default collection window"
                description="Days and hours when Sift may contact job boards. Individual boards inherit this unless they use their own window."
                headingId={headingId}
                right={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusPill tone={anyTime ? 'info' : 'primary'}>
                            {anyTime ? '24/7 polling' : 'Scheduled window'}
                        </StatusPill>
                        {savedCount > 0 && <StatusPill tone="primary">{savedCount} customized</StatusPill>}
                    </div>
                }
            />
            <form onSubmit={save} noValidate>
                <div className="flex flex-col gap-5 p-5 sm:p-6">
                    <WindowSummaryBanner
                        anyTime={anyTime}
                        days={Array.isArray(data.collection_window_days) ? data.collection_window_days : []}
                        start={String(data.collection_window_start ?? '')}
                        end={String(data.collection_window_end ?? '')}
                        timezone={String(data.collection_window_timezone ?? '')}
                    />

                    {anyTimeSetting !== undefined && (
                        <SettingFieldRow
                            setting={anyTimeSetting}
                            value={data[anyTimeSetting.field] ?? false}
                            error={errorFor(errors, anyTimeSetting.field)}
                            onChange={(value) => setData(anyTimeSetting.field, value)}
                            onReset={() => router.put(url, { reset: [anyTimeSetting.field] }, { preserveScroll: true })}
                        />
                    )}

                    {detailSettings.length > 0 && (
                        <div className="grid grid-cols-1 gap-5 rounded-xl border border-border-subtle bg-surface-subtle/40 p-4 sm:grid-cols-2 sm:p-5">
                            {detailSettings.map((setting) => (
                                <SettingFieldRow
                                    key={setting.field}
                                    setting={setting}
                                    value={data[setting.field] ?? ''}
                                    error={errorFor(errors, setting.field)}
                                    onChange={(value) => setData(setting.field, value)}
                                    onReset={() => router.put(url, { reset: [setting.field] }, { preserveScroll: true })}
                                    className={setting.type === 'timezone' ? 'sm:col-span-2' : undefined}
                                />
                            ))}
                        </div>
                    )}
                </div>
                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel="Save collection window"
                />
            </form>
        </section>
    );
}

function boardOverview(board: BoardSection): { termCount: number; interval: string | null; ownWindow: boolean; savedCount: number } {
    const termsField = board.settings.find((setting) => setting.type === 'terms');
    const intervalField = board.settings.find((setting) => setting.field.endsWith('_interval'));
    const ownWindowField = board.settings.find((setting) => setting.field.endsWith('_window_own'));

    return {
        termCount: termsField ? parseTerms(String(termsField.value ?? '')).length : 0,
        interval: intervalField && intervalField.value !== null ? String(intervalField.value) : null,
        ownWindow: ownWindowField?.value === true,
        savedCount: countSaved(board.settings),
    };
}

function BoardSettingsCard({ board, url }: { board: BoardSection; url: string }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(board.settings));
    const headingId = useId();
    const visible = board.settings.filter((setting) => isVisible(setting, data));
    const savedCount = countSaved(board.settings);

    const isWindowField = (field: string): boolean => field.includes('_window_');
    const isRateOrScheduleField = (field: string): boolean =>
        field.endsWith('_interval') || field.endsWith('_requests_per_minute') || field.endsWith('_max_concurrency');

    const scopeSettings = visible.filter((setting) => !isWindowField(setting.field) && !isRateOrScheduleField(setting.field));
    const rateSettings = visible.filter((setting) => isRateOrScheduleField(setting.field));
    const windowSettings = visible.filter((setting) => isWindowField(setting.field));

    const ownToggle = windowSettings.find((setting) => setting.field.endsWith('_window_own'));
    const windowAnyTime = windowSettings.find((setting) => setting.field.endsWith('_window_any_time'));
    const windowDays = windowSettings.find((setting) => setting.type === 'weekdays');
    const windowStart = windowSettings.find((setting) => setting.field.endsWith('_window_start'));
    const windowEnd = windowSettings.find((setting) => setting.field.endsWith('_window_end'));
    const windowTimezone = windowSettings.find((setting) => setting.type === 'timezone');
    const windowSubFields = windowSettings.filter((setting) => !setting.field.endsWith('_window_own'));
    const hasOwnWindow = ownToggle ? data[ownToggle.field] === true : false;

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    const renderField = (setting: SettingField, className?: string) => (
        <SettingFieldRow
            key={setting.field}
            setting={setting}
            value={data[setting.field] ?? ''}
            error={errorFor(errors, setting.field)}
            onChange={(value) => setData(setting.field, value)}
            onReset={() => router.put(url, { reset: [setting.field] }, { preserveScroll: true })}
            className={className}
        />
    );

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar
                icon={Layers}
                title={board.name}
                description="Search terms, polling cadence, rate limits and optional board-specific schedule."
                headingId={headingId}
                right={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusPill tone={hasOwnWindow ? 'info' : 'neutral'}>
                            {hasOwnWindow ? 'Custom window' : 'Default window'}
                        </StatusPill>
                        {savedCount > 0 && <StatusPill tone="primary">{savedCount} customized</StatusPill>}
                    </div>
                }
            />

            <form onSubmit={save} noValidate>
                <div className="flex flex-col divide-y divide-border-subtle">
                    {scopeSettings.length > 0 && (
                        <div className="flex flex-col gap-4 p-5 sm:p-6">
                            <SubSectionHeader icon={Search} title="Search scope" />
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                {scopeSettings.map((setting) => renderField(setting))}
                            </div>
                        </div>
                    )}

                    {rateSettings.length > 0 && (
                        <div className="flex flex-col gap-4 p-5 sm:p-6">
                            <SubSectionHeader
                                icon={Gauge}
                                title="Schedule & rate limits"
                                description="Rate changes publish a new board policy version enforced from the next run."
                            />
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-3">
                                {rateSettings.map((setting) => renderField(setting))}
                            </div>
                        </div>
                    )}

                    {windowSettings.length > 0 && (
                        <div className="flex flex-col gap-4 p-5 sm:p-6">
                            <SubSectionHeader icon={Clock} title="Collection window" />
                            <div className="flex flex-col gap-4">
                                {ownToggle !== undefined && renderField(ownToggle)}

                                {hasOwnWindow && windowSubFields.length > 0 && (
                                    <div className="flex flex-col gap-5 rounded-xl border border-border-subtle bg-surface-subtle/40 p-4 sm:p-5">
                                        <WindowSummaryBanner
                                            anyTime={windowAnyTime ? data[windowAnyTime.field] === true : false}
                                            days={windowDays && Array.isArray(data[windowDays.field]) ? (data[windowDays.field] as number[]) : []}
                                            start={windowStart ? String(data[windowStart.field] ?? '') : ''}
                                            end={windowEnd ? String(data[windowEnd.field] ?? '') : ''}
                                            timezone={windowTimezone ? String(data[windowTimezone.field] ?? '') : ''}
                                        />
                                        <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                            {windowSubFields.map((setting) =>
                                                renderField(setting, setting.type === 'timezone' ? 'sm:col-span-2' : undefined),
                                            )}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                </div>

                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel={`Save ${board.name}`}
                />
            </form>
        </section>
    );
}

function BoardsPanel({
    boards,
    collectionUrl,
    selectedBoard,
    onSelectBoard,
}: {
    boards: BoardSection[];
    collectionUrl: string;
    selectedBoard: string;
    onSelectBoard: (name: string) => void;
}) {
    const { nav } = usePage().props;
    const activeBoard = boards.find((board) => board.name === selectedBoard) ?? boards[0];

    if (activeBoard === undefined) {
        return null;
    }

    return (
        <div className="flex flex-col gap-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground">
                    Choose a board to adjust its search terms, polling cadence and rate limits.
                </p>
                <Link href={nav.sources} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                    <Activity aria-hidden="true" />
                    Sources health
                </Link>
            </div>

            <div role="tablist" aria-label="Job boards" className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-5">
                {boards.map((board) => {
                    const active = board.name === activeBoard.name;
                    const summary = boardOverview(board);

                    return (
                        <button
                            key={board.name}
                            type="button"
                            role="tab"
                            aria-selected={active}
                            onClick={() => onSelectBoard(board.name)}
                            className={cn(
                                'flex flex-col items-start gap-1.5 rounded-xl border p-3.5 text-left transition-all',
                                active
                                    ? 'border-primary/60 bg-primary/10 text-foreground shadow-xs'
                                    : 'border-border bg-card text-foreground-secondary hover:border-ring/50 hover:bg-surface-subtle/60 hover:text-foreground',
                            )}
                        >
                            <div className="flex w-full items-center justify-between gap-2">
                                <span className="truncate text-sm font-semibold text-foreground">{board.name}</span>
                                {summary.savedCount > 0 && (
                                    <span
                                        title={`${summary.savedCount} customized settings`}
                                        className="size-2 shrink-0 rounded-full bg-primary"
                                        aria-label={`${summary.savedCount} customized`}
                                    />
                                )}
                            </div>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {summary.termCount} {summary.termCount === 1 ? 'term' : 'terms'}
                                {summary.interval !== null ? ` · ${summary.interval}m` : ''}
                            </span>
                            {summary.ownWindow && (
                                <span className="rounded-md border border-border px-1.5 py-0.5 text-[11px] font-medium text-foreground-secondary">
                                    Own window
                                </span>
                            )}
                        </button>
                    );
                })}
            </div>

            <BoardSettingsCard
                key={`${activeBoard.name}:${JSON.stringify(activeBoard.settings)}`}
                board={activeBoard}
                url={collectionUrl}
            />
        </div>
    );
}

function AiSettingsCard({ group }: { group: SettingsGroup }) {
    const { nav } = usePage().props;
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(group.settings));
    const headingId = useId();
    const visible = group.settings.filter((setting) => isVisible(setting, data));
    const apiKeySetting = group.settings.find((setting) => setting.field === 'gemini_api_key');

    const providerSettings = visible.filter((setting) => setting.section === null);
    const limitSettings = visible.filter((setting) => setting.section === 'Daily limits');
    const priceSettings = visible.filter((setting) => setting.section === 'Prices');
    const otherSettings = visible.filter(
        (setting) => setting.section !== null && setting.section !== 'Daily limits' && setting.section !== 'Prices',
    );

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(group.url, {
            preserveScroll: true,
            onSuccess: () =>
                setData((current) => ({
                    ...current,
                    ...Object.fromEntries(group.settings.filter((setting) => setting.type === 'secret').map((setting) => [setting.field, ''])),
                })),
        });
    };

    const renderField = (setting: SettingField) => (
        <SettingFieldRow
            key={setting.field}
            setting={setting}
            value={data[setting.field] ?? ''}
            error={errorFor(errors, setting.field)}
            onChange={(value) => setData(setting.field, value)}
            onReset={() => router.put(group.url, { reset: [setting.field] }, { preserveScroll: true })}
        />
    );

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar
                icon={Sparkles}
                title={group.title}
                description={group.description}
                headingId={headingId}
                right={
                    <div className="flex flex-wrap items-center gap-2">
                        {apiKeySetting !== undefined && (
                            <StatusPill tone={apiKeySetting.isSet ? 'success' : 'warning'}>
                                {apiKeySetting.isSet ? 'API key set' : 'No API key'}
                            </StatusPill>
                        )}
                        <Link href={nav.summaries} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                            <Sparkles aria-hidden="true" />
                            Open AI summaries
                        </Link>
                    </div>
                }
            />

            <form onSubmit={save} noValidate>
                <div className="flex flex-col divide-y divide-border-subtle">
                    {providerSettings.length > 0 && (
                        <div className="flex flex-col gap-4 p-5 sm:p-6">
                            <SubSectionHeader title="Provider & model" />
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                {providerSettings.map(renderField)}
                            </div>
                        </div>
                    )}

                    {limitSettings.length > 0 && (
                        <div className="flex flex-col gap-4 p-5 sm:p-6">
                            <SubSectionHeader title="Daily limits" />
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-3">
                                {limitSettings.map(renderField)}
                            </div>
                        </div>
                    )}

                    {priceSettings.length > 0 && (
                        <div className="flex flex-col gap-4 p-5 sm:p-6">
                            <SubSectionHeader
                                title="Token pricing"
                                description="Used to estimate daily USD spend and enforce the cost cap above."
                            />
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                {priceSettings.map(renderField)}
                            </div>
                        </div>
                    )}

                    {otherSettings.length > 0 && (
                        <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                            {otherSettings.map(renderField)}
                        </div>
                    )}
                </div>

                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel={`Save ${group.title}`}
                />
            </form>
        </section>
    );
}

/** The result arrives as a flash message at the top of the page, so the visit scrolls back up to it. */
function DiscordTest({ url, unsaved }: { url: string; unsaved: boolean }) {
    const { nav } = usePage().props;
    const [sending, setSending] = useState(false);
    const hintId = useId();

    return (
        <div className="flex flex-wrap items-center gap-3">
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={sending || unsaved}
                aria-describedby={hintId}
                onClick={() => router.post(url, {}, { onStart: () => setSending(true), onFinish: () => setSending(false) })}
            >
                <Send aria-hidden="true" />
                Send test message
            </Button>
            <p id={hintId} className="text-xs leading-5 text-muted-foreground">
                {unsaved ? (
                    'Save your changes first.'
                ) : (
                    <>
                        Goes to every channel on{' '}
                        <Link href={nav.notifications} className="link">
                            Notifications
                        </Link>
                        .
                    </>
                )}
            </p>
        </div>
    );
}

const DISCORD_APPLICATION_ID_RE = /^[0-9]{17,22}$/;

function DiscordInvitePreview({ applicationId, notificationsUrl }: { applicationId: string; notificationsUrl: string }) {
    const [copied, setCopied] = useState(false);
    const installUrl = `https://discord.com/oauth2/authorize?client_id=${applicationId}`;
    const serverUrl = `https://discord.com/oauth2/authorize?client_id=${applicationId}&permissions=0&scope=bot`;

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(installUrl);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            // Clipboard access may be restricted in non-secure contexts.
        }
    };

    return (
        <div className="flex flex-col gap-3 rounded-xl border border-primary/25 bg-primary/8 p-4 sm:col-span-2">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 items-start gap-3">
                    <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg border border-primary/30 bg-primary/12 text-primary">
                        <Bot className="size-4" aria-hidden="true" />
                    </span>
                    <div className="flex min-w-0 flex-col gap-0.5">
                        <span className="text-sm font-medium text-foreground">Bot invite link preview</span>
                        <span className="text-xs leading-5 text-muted-foreground">
                            Once saved, every user sees this invite card on{' '}
                            <Link href={notificationsUrl} className="link">
                                Notifications
                            </Link>
                            . In Discord Developer Portal → Installation, enable User Install and/or Guild Install.
                        </span>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <a
                        href={installUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={buttonVariants({ variant: 'default', size: 'sm' })}
                    >
                        <ExternalLink aria-hidden="true" />
                        Open in Discord
                    </a>
                    <a
                        href={serverUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={buttonVariants({ variant: 'outline', size: 'sm' })}
                    >
                        <ExternalLink aria-hidden="true" />
                        Server-only link
                    </a>
                    <Button type="button" variant="outline" size="sm" onClick={copy}>
                        {copied ? <Check className="text-success" aria-hidden="true" /> : <Copy aria-hidden="true" />}
                        {copied ? 'Copied' : 'Copy link'}
                    </Button>
                </div>
            </div>
            <div className="overflow-x-auto rounded-lg border border-border-subtle bg-card/80 px-3 py-2 font-mono text-xs text-foreground-secondary select-all">
                {installUrl}
            </div>
        </div>
    );
}

function DiscordSettingsCard({ group, testUrl }: { group: SettingsGroup; testUrl: string }) {
    const { nav } = usePage().props;
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(group.settings));
    const headingId = useId();
    const visible = group.settings.filter((setting) => isVisible(setting, data));
    const isTestMode = data.discord_test_mode === true;
    const applicationId = String(data.discord_application_id ?? '').trim();
    const hasValidApplicationId = DISCORD_APPLICATION_ID_RE.test(applicationId);

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(group.url, {
            preserveScroll: true,
            onSuccess: () =>
                setData((current) => ({
                    ...current,
                    ...Object.fromEntries(group.settings.filter((setting) => setting.type === 'secret').map((setting) => [setting.field, ''])),
                })),
        });
    };

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar
                icon={MessageSquare}
                title={group.title}
                description={group.description}
                headingId={headingId}
                right={
                    <div className="flex flex-wrap items-center gap-2">
                        <StatusPill tone={isTestMode ? 'warning' : 'success'}>
                            {isTestMode ? 'Test mode' : 'Live delivery'}
                        </StatusPill>
                        <Link href={nav.notifications} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                            Manage channels
                        </Link>
                    </div>
                }
            />

            <form onSubmit={save} noValidate>
                <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    {visible.map((setting) => (
                        <SettingFieldRow
                            key={setting.field}
                            setting={setting}
                            value={data[setting.field] ?? ''}
                            error={errorFor(errors, setting.field)}
                            onChange={(value) => setData(setting.field, value)}
                            onReset={() => router.put(group.url, { reset: [setting.field] }, { preserveScroll: true })}
                        />
                    ))}

                    {hasValidApplicationId && (
                        <DiscordInvitePreview applicationId={applicationId} notificationsUrl={nav.notifications} />
                    )}
                </div>

                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel={`Save ${group.title}`}
                    left={<DiscordTest url={testUrl} unsaved={isDirty} />}
                />
            </form>
        </section>
    );
}

function GenericGroupCard({ group }: { group: SettingsGroup }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(group.settings));
    const headingId = useId();
    const visible = group.settings.filter((setting) => isVisible(setting, data));

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(group.url, {
            preserveScroll: true,
            onSuccess: () =>
                setData((current) => ({
                    ...current,
                    ...Object.fromEntries(group.settings.filter((setting) => setting.type === 'secret').map((setting) => [setting.field, ''])),
                })),
        });
    };

    return (
        <section aria-labelledby={headingId} className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <CardTitleBar icon={Settings} title={group.title} description={group.description} headingId={headingId} />
            <form onSubmit={save} noValidate>
                <div className="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 sm:p-6">
                    {visible.map((setting) => (
                        <SettingFieldRow
                            key={setting.field}
                            setting={setting}
                            value={data[setting.field] ?? ''}
                            error={errorFor(errors, setting.field)}
                            onChange={(value) => setData(setting.field, value)}
                            onReset={() => router.put(group.url, { reset: [setting.field] }, { preserveScroll: true })}
                        />
                    ))}
                </div>
                <SettingsFormFooter
                    isDirty={isDirty}
                    processing={processing}
                    onDiscard={() => {
                        reset();
                        clearErrors();
                    }}
                    saveAriaLabel={`Save ${group.title}`}
                />
            </form>
        </section>
    );
}

export default function SettingsIndex({ groups, discordTestUrl, presetsUrl, timezoneUrl, timezones }: SettingsPageProps) {
    const { auth, nav } = usePage().props;
    const ownTimezone = auth.user?.timezone ?? 'UTC';

    const collectionGroup = groups.find((group) => group.key === 'collection');
    const aiGroup = groups.find((group) => group.key === 'ai');
    const discordGroup = groups.find((group) => group.key === 'discord');
    const extraGroups = groups.filter((group) => !['collection', 'ai', 'discord'].includes(group.key));

    const { scheduleSettings, retentionSettings, boardSections } = useMemo(() => {
        const schedule: SettingField[] = [];
        const retention: SettingField[] = [];
        const boardsMap = new Map<string, SettingField[]>();

        for (const setting of collectionGroup?.settings ?? []) {
            if (setting.section === 'Collection window') {
                schedule.push(setting);
            } else if (setting.section === 'Fetched pages' || setting.section === null) {
                retention.push(setting);
            } else {
                boardsMap.set(setting.section, [...(boardsMap.get(setting.section) ?? []), setting]);
            }
        }

        return {
            scheduleSettings: schedule,
            retentionSettings: retention,
            boardSections: [...boardsMap.entries()].map(([name, settings]) => ({ name, settings })),
        };
    }, [collectionGroup]);

    const tabs = useMemo<NavTab[]>(() => {
        const items: NavTab[] = [
            { id: 'general', label: 'General', icon: Globe, group: 'workspace' },
        ];

        if (scheduleSettings.length > 0) {
            const anyTime = scheduleSettings.find((setting) => setting.field === 'collection_window_any_time')?.value === true;
            items.push({
                id: 'schedule',
                label: 'Schedule',
                icon: Clock,
                group: 'workspace',
                badge: anyTime ? (
                    <span className="rounded-md border border-border px-1.5 py-0.5 text-[11px] font-medium text-foreground-secondary">24/7</span>
                ) : undefined,
            });
        }

        if (boardSections.length > 0) {
            items.push({
                id: 'boards',
                label: 'Job boards',
                icon: Layers,
                group: 'workspace',
                badge: (
                    <span className="rounded-full bg-muted px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-muted-foreground">
                        {boardSections.length}
                    </span>
                ),
            });
        }

        if (aiGroup !== undefined) {
            const hasKey = aiGroup.settings.find((setting) => setting.field === 'gemini_api_key')?.isSet === true;
            items.push({
                id: 'ai',
                label: 'AI summaries',
                icon: Sparkles,
                group: 'integrations',
                dotTone: hasKey ? 'success' : 'muted',
            });
        }

        if (discordGroup !== undefined) {
            const testMode = discordGroup.settings.find((setting) => setting.field === 'discord_test_mode')?.value === true;
            items.push({
                id: 'discord',
                label: 'Discord',
                icon: MessageSquare,
                group: 'integrations',
                dotTone: testMode ? 'warning' : 'success',
            });
        }

        for (const extra of extraGroups) {
            items.push({
                id: extra.key,
                label: extra.title,
                icon: Settings,
                group: 'integrations',
            });
        }

        return items;
    }, [scheduleSettings, boardSections.length, aiGroup, discordGroup, extraGroups]);

    const validTabIds = useMemo(() => new Set(tabs.map((tab) => tab.id)), [tabs]);

    const [activeTab, setActiveTab] = useState<string>(() => {
        if (typeof window === 'undefined') {
            return 'general';
        }

        const hash = window.location.hash.slice(1);

        return validTabIds.has(hash) ? hash : 'general';
    });

    const [selectedBoard, setSelectedBoard] = useState<string>(() => boardSections[0]?.name ?? '');

    useEffect(() => {
        const onHashChange = () => {
            const hash = window.location.hash.slice(1);

            if (validTabIds.has(hash)) {
                setActiveTab(hash);
            }
        };

        window.addEventListener('hashchange', onHashChange);

        return () => window.removeEventListener('hashchange', onHashChange);
    }, [validTabIds]);

    const selectTab = (tabId: string) => {
        setActiveTab(tabId);

        if (typeof window !== 'undefined') {
            window.history.replaceState(null, '', `#${tabId}`);
        }
    };

    const currentTab = validTabIds.has(activeTab) ? activeTab : 'general';
    const workspaceTabs = tabs.filter((tab) => tab.group === 'workspace');
    const integrationTabs = tabs.filter((tab) => tab.group === 'integrations');

    const shortcuts = [
        { label: 'Blocked companies', href: nav.blockedCompanies, icon: Ban },
        { label: 'People', href: nav.people, icon: Users },
        { label: 'Matching presets', href: presetsUrl, icon: SlidersHorizontal },
    ];

    const dotClass = (tone: NavTab['dotTone']) =>
        tone === 'success' ? 'bg-success' : tone === 'warning' ? 'bg-warning' : 'bg-muted-foreground/50';

    return (
        <>
            <Head title="Settings" />
            <PageHeader
                title="Settings"
                icon={Settings}
                description="A value saved here replaces the one from .env. Database, application key and backup settings stay in .env."
                actions={
                    <Link href={presetsUrl} className={buttonVariants({ variant: 'outline' })}>
                        <SlidersHorizontal aria-hidden="true" />
                        Edit matching presets
                    </Link>
                }
            />

            <datalist id={TIMEZONE_LIST_ID}>
                {timezones.map((timezone) => (
                    <option key={timezone} value={timezone} />
                ))}
            </datalist>

            {/* Mobile & tablet category strip */}
            <nav aria-label="Settings categories" className="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1 lg:hidden">
                {tabs.map((tab) => {
                    const active = currentTab === tab.id;

                    return (
                        <button
                            key={tab.id}
                            type="button"
                            aria-current={active ? 'page' : undefined}
                            onClick={() => selectTab(tab.id)}
                            className={cn(
                                'inline-flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition-colors',
                                active
                                    ? 'border-primary/40 bg-primary/12 text-foreground shadow-xs'
                                    : 'border-border bg-card text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <tab.icon className={cn('size-4', active ? 'text-primary' : 'text-muted-foreground')} aria-hidden="true" />
                            <span>{tab.label}</span>
                            {tab.badge}
                        </button>
                    );
                })}
            </nav>

            <div className="lg:grid lg:grid-cols-[232px_minmax(0,1fr)] lg:items-start lg:gap-8">
                {/* Desktop sticky category rail */}
                <aside className="hidden lg:sticky lg:top-[calc(var(--topbar-height)+1.5rem)] lg:flex lg:flex-col lg:gap-5">
                    <nav aria-label="Settings navigation" className="flex flex-col gap-5">
                        <div className="flex flex-col gap-1">
                            <p className="eyebrow px-2.5 pb-1">Workspace</p>
                            {workspaceTabs.map((tab) => {
                                const active = currentTab === tab.id;

                                return (
                                    <button
                                        key={tab.id}
                                        type="button"
                                        aria-current={active ? 'page' : undefined}
                                        onClick={() => selectTab(tab.id)}
                                        className={cn(
                                            'flex w-full items-center justify-between gap-2.5 rounded-lg px-2.5 py-2 text-left text-sm font-medium transition-colors',
                                            active
                                                ? 'bg-primary/12 text-foreground ring-1 ring-primary/25 ring-inset'
                                                : 'text-muted-foreground hover:bg-surface-subtle hover:text-foreground',
                                        )}
                                    >
                                        <span className="flex min-w-0 items-center gap-2.5">
                                            <tab.icon
                                                className={cn('size-4 shrink-0', active ? 'text-primary' : 'text-muted-foreground')}
                                                aria-hidden="true"
                                            />
                                            <span className="truncate">{tab.label}</span>
                                        </span>
                                        {tab.badge}
                                    </button>
                                );
                            })}
                        </div>

                        {integrationTabs.length > 0 && (
                            <div className="flex flex-col gap-1">
                                <p className="eyebrow px-2.5 pb-1">Integrations</p>
                                {integrationTabs.map((tab) => {
                                    const active = currentTab === tab.id;

                                    return (
                                        <button
                                            key={tab.id}
                                            type="button"
                                            aria-current={active ? 'page' : undefined}
                                            onClick={() => selectTab(tab.id)}
                                            className={cn(
                                                'flex w-full items-center justify-between gap-2.5 rounded-lg px-2.5 py-2 text-left text-sm font-medium transition-colors',
                                                active
                                                    ? 'bg-primary/12 text-foreground ring-1 ring-primary/25 ring-inset'
                                                    : 'text-muted-foreground hover:bg-surface-subtle hover:text-foreground',
                                            )}
                                        >
                                            <span className="flex min-w-0 items-center gap-2.5">
                                                <tab.icon
                                                    className={cn('size-4 shrink-0', active ? 'text-primary' : 'text-muted-foreground')}
                                                    aria-hidden="true"
                                                />
                                                <span className="truncate">{tab.label}</span>
                                            </span>
                                            {tab.dotTone !== undefined && (
                                                <span className={cn('size-2 shrink-0 rounded-full', dotClass(tab.dotTone))} aria-hidden="true" />
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </nav>

                    <div className="border-t border-border-subtle pt-4">
                        <p className="eyebrow px-2.5 pb-1.5">Shortcuts</p>
                        <div className="flex flex-col gap-1">
                            {shortcuts.map((shortcut) => (
                                <Link
                                    key={shortcut.href}
                                    href={shortcut.href}
                                    className="group flex items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-surface-subtle hover:text-foreground"
                                >
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <shortcut.icon className="size-4 shrink-0" aria-hidden="true" />
                                        <span className="truncate">{shortcut.label}</span>
                                    </span>
                                    <ChevronRight
                                        className="size-3.5 shrink-0 opacity-60 transition-transform group-hover:translate-x-0.5 group-hover:opacity-100"
                                        aria-hidden="true"
                                    />
                                </Link>
                            ))}
                        </div>
                    </div>
                </aside>

                {/* Active category content */}
                <div className="flex min-w-0 flex-col gap-6">
                    {currentTab === 'general' && (
                        <>
                            {/* Remount when the saved timezone changes, so the form starts again from it. */}
                            <TimezoneCard key={ownTimezone} url={timezoneUrl} timezone={ownTimezone} timezones={timezones} />
                            {collectionGroup !== undefined && retentionSettings.length > 0 && (
                                <RetentionCard
                                    key={`retention:${JSON.stringify(retentionSettings)}`}
                                    url={collectionGroup.url}
                                    settings={retentionSettings}
                                />
                            )}
                            <ShortcutCards presetsUrl={presetsUrl} />
                        </>
                    )}

                    {currentTab === 'schedule' && collectionGroup !== undefined && scheduleSettings.length > 0 && (
                        <CollectionWindowCard
                            key={`schedule:${JSON.stringify(scheduleSettings)}`}
                            url={collectionGroup.url}
                            settings={scheduleSettings}
                        />
                    )}

                    {currentTab === 'boards' && collectionGroup !== undefined && boardSections.length > 0 && (
                        <BoardsPanel
                            boards={boardSections}
                            collectionUrl={collectionGroup.url}
                            selectedBoard={selectedBoard}
                            onSelectBoard={setSelectedBoard}
                        />
                    )}

                    {currentTab === 'ai' && aiGroup !== undefined && (
                        <AiSettingsCard key={`${aiGroup.key}:${JSON.stringify(aiGroup.settings)}`} group={aiGroup} />
                    )}

                    {currentTab === 'discord' && discordGroup !== undefined && (
                        <DiscordSettingsCard
                            key={`${discordGroup.key}:${JSON.stringify(discordGroup.settings)}`}
                            group={discordGroup}
                            testUrl={discordTestUrl}
                        />
                    )}

                    {extraGroups.map(
                        (group) =>
                            currentTab === group.key && (
                                <GenericGroupCard key={`${group.key}:${JSON.stringify(group.settings)}`} group={group} />
                            ),
                    )}
                </div>
            </div>
        </>
    );
}
