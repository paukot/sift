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
import PageHeader from '@/components/PageHeader';
import SectionHeader from '@/components/SectionHeader';
import {
    countSaved,
    type FormValues,
    initialValues,
    isVisible,
    parseTerms,
    SettingFieldRow,
    SettingRow,
    SettingRows,
    SettingsFormFooter,
    TIMEZONE_LIST_ID,
    WindowSummaryBanner,
} from '@/components/SettingsField';
import { StatusPill } from '@/components/StatusBadges';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    badge?: string;
    dotTone?: 'success' | 'warning' | 'muted';
};

function errorFor(errors: Record<string, string | undefined>, field: string): string | undefined {
    return errors[field] ?? Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];
}

/** One group of the category rail: a heading and its categories, the current one marked by a green edge. */
function CategoryList({
    title,
    tabs,
    currentTab,
    onSelect,
}: {
    title: string;
    tabs: NavTab[];
    currentTab: string;
    onSelect: (tabId: string) => void;
}) {
    return (
        <div className="flex flex-col gap-1">
            <p className="eyebrow px-2.5 pb-1.5">{title}</p>
            {tabs.map((tab) => {
                const active = currentTab === tab.id;

                return (
                    <button
                        key={tab.id}
                        type="button"
                        aria-current={active ? 'page' : undefined}
                        onClick={() => onSelect(tab.id)}
                        className={cn(
                            'relative flex w-full items-center justify-between gap-2.5 rounded-md px-2.5 py-2 text-left text-sm font-medium transition-colors',
                            active
                                ? 'bg-surface-subtle text-foreground before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-primary'
                                : 'text-muted-foreground hover:bg-surface-subtle hover:text-foreground',
                        )}
                    >
                        <span className="flex min-w-0 items-center gap-2.5">
                            <tab.icon className={cn('size-4 shrink-0', active && 'text-primary')} aria-hidden="true" />
                            <span className="truncate">{tab.label}</span>
                        </span>
                        {tab.badge !== undefined && <span className="num text-xs font-normal text-muted-foreground">{tab.badge}</span>}
                        {tab.dotTone !== undefined && (
                            <span
                                className={cn(
                                    'size-1.5 shrink-0 rounded-full',
                                    tab.dotTone === 'success' ? 'bg-success' : tab.dotTone === 'warning' ? 'bg-warning' : 'bg-muted-foreground',
                                )}
                                aria-hidden="true"
                            />
                        )}
                    </button>
                );
            })}
        </div>
    );
}

function SettingsSection({
    title,
    description,
    actions,
    children,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-7">
            <SectionHeader id={headingId} title={title} description={description} actions={actions} />
            {children}
        </section>
    );
}

/** Settings that belong together inside a section, under a small heading. */
function SettingsSubSection({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-5">
            <div className="flex flex-col gap-1">
                <h3 className="eyebrow">{title}</h3>
                {description !== undefined && <p className="text-xs leading-5 text-muted-foreground">{description}</p>}
            </div>
            <SettingRows>{children}</SettingRows>
        </div>
    );
}

function TimezoneCard({ url, timezone, timezones }: { url: string; timezone: string; timezones: string[] }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm({ timezone });
    const inputId = useId();
    const helpId = useId();
    const errorId = useId();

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
        <SettingsSection
            title="Your timezone"
            description="Times across Sift are shown in your timezone. The collection window follows it while both stay in the same zone."
        >
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <SettingRows>
                    <SettingRow
                        label={<Label htmlFor={inputId}>Display timezone</Label>}
                        help="Type to search, for example Europe/Warsaw."
                        helpId={helpId}
                        error={errors.timezone}
                        errorId={errorId}
                    >
                        <div className="relative flex items-center">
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
                                aria-describedby={errors.timezone === undefined ? helpId : `${helpId} ${errorId}`}
                                className="pl-9"
                            />
                        </div>
                        {canUseBrowserTimezone && (
                            <Button type="button" variant="outline" size="sm" onClick={() => setData('timezone', browserTimezone)} className="w-fit">
                                Use browser timezone ({browserTimezone})
                            </Button>
                        )}
                    </SettingRow>
                </SettingRows>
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
        </SettingsSection>
    );
}

function RetentionCard({ url, settings }: { url: string; settings: SettingField[] }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(settings));
    const savedCount = countSaved(settings);

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    return (
        <SettingsSection
            title="Fetched pages"
            description="Control how long raw job board responses are retained on disk for parser debugging."
            actions={
                savedCount > 0 ? (
                    <StatusPill tone="primary">{savedCount} customized</StatusPill>
                ) : undefined
            }
        >
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <SettingRows>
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
                </SettingRows>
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
        </SettingsSection>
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
        <div>
            <nav aria-label="Related settings" className="divide-y divide-border overflow-hidden rounded-xl border border-border">
                {shortcuts.map((shortcut) => (
                    <Link
                        key={shortcut.href}
                        href={shortcut.href}
                        className="group flex items-center justify-between gap-4 px-4 py-4 -outline-offset-2 transition-colors hover:bg-surface-subtle sm:px-5"
                    >
                        <span className="flex min-w-0 items-start gap-3">
                            <shortcut.icon className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <span className="flex min-w-0 flex-col gap-1">
                                <span className="text-sm font-semibold text-foreground">{shortcut.title}</span>
                                <span className="text-xs leading-5 text-muted-foreground">{shortcut.description}</span>
                            </span>
                        </span>
                        <ArrowRight
                            className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 motion-reduce:transition-none"
                            aria-hidden="true"
                        />
                    </Link>
                ))}
            </nav>
        </div>
    );
}

function CollectionWindowCard({ url, settings }: { url: string; settings: SettingField[] }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(settings));
    const anyTimeFirst = (setting: SettingField): number => (setting.field === 'collection_window_any_time' ? 0 : 1);
    const visible = settings.filter((setting) => isVisible(setting, data)).sort((a, b) => anyTimeFirst(a) - anyTimeFirst(b));
    const anyTime = data.collection_window_any_time === true;
    const savedCount = countSaved(settings);

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    return (
        <SettingsSection
            title="Default collection window"
            description="Days and hours when Sift may contact job boards. Individual boards inherit this unless they use their own window."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <StatusPill tone={anyTime ? 'info' : 'primary'}>
                        {anyTime ? '24/7 polling' : 'Scheduled window'}
                    </StatusPill>
                    {savedCount > 0 && <StatusPill tone="primary">{savedCount} customized</StatusPill>}
                </div>
            }
        >
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <WindowSummaryBanner
                    anyTime={anyTime}
                    days={Array.isArray(data.collection_window_days) ? data.collection_window_days : []}
                    start={String(data.collection_window_start ?? '')}
                    end={String(data.collection_window_end ?? '')}
                    timezone={String(data.collection_window_timezone ?? '')}
                />
                <SettingRows>
                    {visible.map((setting) => (
                        <SettingFieldRow
                            key={setting.field}
                            setting={setting}
                            value={data[setting.field] ?? ''}
                            error={errorFor(errors, setting.field)}
                            onChange={(value) => setData(setting.field, value)}
                            onReset={() => router.put(url, { reset: [setting.field] }, { preserveScroll: true })}
                        />
                    ))}
                </SettingRows>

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
        </SettingsSection>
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

    const renderField = (setting: SettingField) => (
        <SettingFieldRow
            key={setting.field}
            setting={setting}
            value={data[setting.field] ?? ''}
            error={errorFor(errors, setting.field)}
            onChange={(value) => setData(setting.field, value)}
            onReset={() => router.put(url, { reset: [setting.field] }, { preserveScroll: true })}
        />
    );

    return (
        <SettingsSection
            title={board.name}
            description="Search terms, polling cadence, rate limits and optional board-specific schedule."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <StatusPill tone={hasOwnWindow ? 'info' : 'neutral'}>
                        {hasOwnWindow ? 'Custom window' : 'Default window'}
                    </StatusPill>
                    {savedCount > 0 && <StatusPill tone="primary">{savedCount} customized</StatusPill>}
                </div>
            }
        >
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <div className="section-stack">
                    {scopeSettings.length > 0 && (
                        <SettingsSubSection title="Search scope">{scopeSettings.map(renderField)}</SettingsSubSection>
                    )}

                    {rateSettings.length > 0 && (
                        <SettingsSubSection
                            title="Schedule & rate limits"
                            description="Rate changes publish a new board policy version enforced from the next run."
                        >
                            {rateSettings.map(renderField)}
                        </SettingsSubSection>
                    )}

                    {windowSettings.length > 0 && (
                        <SettingsSubSection title="Collection window">
                            {ownToggle !== undefined && renderField(ownToggle)}
                            {hasOwnWindow && windowSubFields.length > 0 && (
                                <div className="py-5">
                                    <WindowSummaryBanner
                                        anyTime={windowAnyTime ? data[windowAnyTime.field] === true : false}
                                        days={windowDays && Array.isArray(data[windowDays.field]) ? (data[windowDays.field] as number[]) : []}
                                        start={windowStart ? String(data[windowStart.field] ?? '') : ''}
                                        end={windowEnd ? String(data[windowEnd.field] ?? '') : ''}
                                        timezone={windowTimezone ? String(data[windowTimezone.field] ?? '') : ''}
                                    />
                                </div>
                            )}
                            {hasOwnWindow && windowSubFields.map(renderField)}
                        </SettingsSubSection>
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
        </SettingsSection>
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
        <div className="flex flex-col gap-8">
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
                                'flex flex-col items-start gap-1 rounded-lg border px-3.5 py-3 text-left transition-colors',
                                active ? 'border-primary' : 'border-border hover:bg-surface-subtle',
                            )}
                        >
                            <span className="flex w-full items-center justify-between gap-2">
                                <span className="truncate text-sm font-semibold text-foreground">{board.name}</span>
                                {summary.savedCount > 0 && (
                                    <span
                                        role="img"
                                        title={`${summary.savedCount} customized settings`}
                                        className="size-1.5 shrink-0 rounded-full bg-primary"
                                        aria-label={`${summary.savedCount} customized`}
                                    />
                                )}
                            </span>
                            <span className="text-xs leading-5 text-muted-foreground">
                                <span className="num">{summary.termCount}</span> {summary.termCount === 1 ? 'term' : 'terms'}
                                {summary.interval !== null && (
                                    <>
                                        , <span className="num">{summary.interval}</span> min
                                    </>
                                )}
                            </span>
                            {summary.ownWindow && <span className="text-xs leading-5 text-foreground-secondary">Own window</span>}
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
        <SettingsSection
            title={group.title}
            description={group.description}
            actions={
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
        >
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <div className="section-stack">
                    {providerSettings.length > 0 && (
                        <SettingsSubSection title="Provider & model">{providerSettings.map(renderField)}</SettingsSubSection>
                    )}

                    {limitSettings.length > 0 && (
                        <SettingsSubSection title="Daily limits">{limitSettings.map(renderField)}</SettingsSubSection>
                    )}

                    {priceSettings.length > 0 && (
                        <SettingsSubSection
                            title="Token pricing"
                            description="Used to estimate daily USD spend and enforce the cost cap above."
                        >
                            {priceSettings.map(renderField)}
                        </SettingsSubSection>
                    )}

                    {otherSettings.length > 0 && <SettingRows>{otherSettings.map(renderField)}</SettingRows>}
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
        </SettingsSection>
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
        <div className="flex flex-col gap-3 rounded-xl border border-border p-4 sm:p-5">
            <div className="flex flex-col gap-3">
                <div className="flex min-w-0 flex-col gap-1">
                    <span className="text-sm font-medium text-foreground">Bot invite link preview</span>
                    <span className="text-xs leading-5 text-muted-foreground">
                        Once saved, every user sees this invite card on{' '}
                        <Link href={notificationsUrl} className="link">
                            Notifications
                        </Link>
                        . In Discord Developer Portal → Installation, enable User Install and/or Guild Install.
                    </span>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <a
                        href={installUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={buttonVariants({ variant: 'outline', size: 'sm' })}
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
            <div className="num overflow-x-auto rounded-md border border-border px-3 py-2 text-xs text-foreground-secondary select-all">
                {installUrl}
            </div>
        </div>
    );
}

function DiscordSettingsCard({ group, testUrl }: { group: SettingsGroup; testUrl: string }) {
    const { nav } = usePage().props;
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(group.settings));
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
        <SettingsSection
            title={group.title}
            description={group.description}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <StatusPill tone={isTestMode ? 'warning' : 'success'}>
                        {isTestMode ? 'Test mode' : 'Live delivery'}
                    </StatusPill>
                    <Link href={nav.notifications} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        Manage channels
                    </Link>
                </div>
            }
        >
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <SettingRows>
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
                </SettingRows>

                {hasValidApplicationId && (
                    <DiscordInvitePreview applicationId={applicationId} notificationsUrl={nav.notifications} />
                )}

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
        </SettingsSection>
    );
}

function GenericGroupCard({ group }: { group: SettingsGroup }) {
    const { data, setData, put, processing, errors, isDirty, reset, clearErrors } = useForm<FormValues>(initialValues(group.settings));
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
        <SettingsSection title={group.title} description={group.description}>
            <form onSubmit={save} noValidate className="flex flex-col gap-6">
                <SettingRows>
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
                </SettingRows>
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
        </SettingsSection>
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
                badge: anyTime ? '24/7' : undefined,
            });
        }

        if (boardSections.length > 0) {
            items.push({
                id: 'boards',
                label: 'Job boards',
                icon: Layers,
                group: 'workspace',
                badge: String(boardSections.length),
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
            <nav aria-label="Settings categories" className="flex gap-6 overflow-x-auto border-b border-border [scrollbar-width:none] lg:hidden">
                {tabs.map((tab) => {
                    const active = currentTab === tab.id;

                    return (
                        <button
                            key={tab.id}
                            type="button"
                            aria-current={active ? 'page' : undefined}
                            onClick={() => selectTab(tab.id)}
                            className={cn(
                                'inline-flex shrink-0 items-center gap-2 border-b-2 pt-1 pb-2.5 text-sm font-medium -outline-offset-2 transition-colors',
                                active ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.label}
                            {tab.badge !== undefined && <span className="num text-xs text-muted-foreground">{tab.badge}</span>}
                        </button>
                    );
                })}
            </nav>

            <div className="lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-10">
                {/* Desktop sticky category rail */}
                <aside className="hidden lg:sticky lg:top-[calc(var(--topbar-height)+1.5rem)] lg:flex lg:flex-col lg:gap-6">
                    <nav aria-label="Settings navigation" className="flex flex-col gap-6">
                        <CategoryList title="Workspace" tabs={workspaceTabs} currentTab={currentTab} onSelect={selectTab} />
                        {integrationTabs.length > 0 && (
                            <CategoryList title="Integrations" tabs={integrationTabs} currentTab={currentTab} onSelect={selectTab} />
                        )}
                    </nav>

                    <div>
                        <p className="eyebrow px-2.5 pb-1.5">Shortcuts</p>
                        <div className="flex flex-col gap-1">
                            {shortcuts.map((shortcut) => (
                                <Link
                                    key={shortcut.href}
                                    href={shortcut.href}
                                    className="group flex items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-sm text-muted-foreground transition-colors hover:bg-surface-subtle hover:text-foreground"
                                >
                                    <span className="flex min-w-0 items-center gap-2.5">
                                        <shortcut.icon className="size-4 shrink-0" aria-hidden="true" />
                                        <span className="truncate">{shortcut.label}</span>
                                    </span>
                                    <ChevronRight
                                        className="size-3.5 shrink-0"
                                        aria-hidden="true"
                                    />
                                </Link>
                            ))}
                        </div>
                    </div>
                </aside>

                {/* Active category content */}
                <div className="section-stack min-w-0">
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
