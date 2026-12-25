import { Clock, Eye, EyeOff, Globe, LoaderCircle, RotateCcw, Save } from 'lucide-react';
import { type ReactNode, useId, useState } from 'react';
import { StatusPill } from '@/components/StatusBadges';
import TagInput from '@/components/TagInput';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import type { SettingField } from '@/contracts/pages';
import { cn } from '@/lib/utils';

/** The id of the one datalist of IANA timezones shared by every timezone input on Settings. */
export const TIMEZONE_LIST_ID = 'settings-timezones';

export type FieldValue = string | boolean | number[];

export type FormValues = Record<string, FieldValue>;

const WEEKDAYS: { day: number; short: string; long: string }[] = [
    { day: 1, short: 'Mon', long: 'Monday' },
    { day: 2, short: 'Tue', long: 'Tuesday' },
    { day: 3, short: 'Wed', long: 'Wednesday' },
    { day: 4, short: 'Thu', long: 'Thursday' },
    { day: 5, short: 'Fri', long: 'Friday' },
    { day: 6, short: 'Sat', long: 'Saturday' },
    { day: 7, short: 'Sun', long: 'Sunday' },
];

export function initialValues(settings: SettingField[]): FormValues {
    return Object.fromEntries(
        settings.map((setting) => {
            if (setting.type === 'toggle') {
                return [setting.field, setting.value === true];
            }

            if (setting.type === 'weekdays') {
                return [setting.field, Array.isArray(setting.value) ? setting.value : []];
            }

            return [setting.field, setting.type === 'secret' || setting.value === null ? '' : String(setting.value)];
        }),
    );
}

/** A field shows only while every toggle it depends on has the value it needs, as currently typed. */
export function isVisible(setting: SettingField, data: FormValues): boolean {
    return Object.entries(setting.visibleWhen).every(([field, expected]) => (data[field] === true) === expected);
}

export function parseTerms(raw: string): string[] {
    return raw
        .split(',')
        .map((part) => part.trim())
        .filter((part) => part !== '');
}

export function countSaved(settings: SettingField[]): number {
    return settings.filter((setting) => setting.origin === 'saved').length;
}

export function formatWeekdaysSummary(days: number[]): string {
    const sorted = [...new Set(days)].sort((a, b) => a - b);

    if (sorted.length === 0) {
        return 'No days selected';
    }

    if (sorted.length === 7) {
        return 'Every day';
    }

    if (sorted.length === 5 && sorted.every((day, index) => day === index + 1)) {
        return 'Mon–Fri';
    }

    if (sorted.length === 2 && sorted[0] === 6 && sorted[1] === 7) {
        return 'Sat–Sun';
    }

    return sorted
        .map((day) => WEEKDAYS.find((entry) => entry.day === day)?.short)
        .filter((label): label is string => label !== undefined)
        .join(', ');
}

export function formatIntervalHint(raw: string): string | null {
    const minutes = Number(raw);

    if (!Number.isFinite(minutes) || !Number.isInteger(minutes) || minutes < 60) {
        return null;
    }

    if (minutes === 1440) {
        return 'Once a day';
    }

    if (minutes === 10080) {
        return 'Once a week';
    }

    const hours = Math.floor(minutes / 60);
    const remainder = minutes % 60;

    if (remainder === 0) {
        return hours === 1 ? 'Every hour' : `Every ${hours} hours`;
    }

    return `Every ${hours}h ${remainder}m`;
}

function integerUnit(field: string): string | null {
    if (field.endsWith('_retention_days')) {
        return 'days';
    }

    if (field.endsWith('_interval')) {
        return 'min';
    }

    if (field.endsWith('_requests_per_minute')) {
        return 'req/min';
    }

    if (field.endsWith('_max_concurrency')) {
        return 'parallel';
    }

    if (field.endsWith('_max_fetches') || field.endsWith('_pages')) {
        return 'pages';
    }

    return null;
}

type OriginIndicatorProps = {
    origin: SettingField['origin'];
    originId: string;
    label: string;
    onReset: () => void;
    className?: string;
};

export function OriginIndicator({ origin, originId, label, onReset, className }: OriginIndicatorProps) {
    return (
        <span className={cn('inline-flex shrink-0 items-center gap-1.5 text-xs', className)}>
            {origin === 'saved' && (
                <>
                    <span
                        id={originId}
                        className="inline-flex items-center gap-1.5 rounded-full bg-primary/12 px-2 py-0.5 text-[11px] font-medium text-primary ring-1 ring-primary/25 ring-inset"
                    >
                        <span className="size-1.5 rounded-full bg-primary" aria-hidden="true" />
                        Saved
                    </span>
                    <button
                        type="button"
                        onClick={onReset}
                        className="inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        aria-label={`Reset ${label}`}
                    >
                        <RotateCcw className="size-3" aria-hidden="true" />
                        Reset
                    </button>
                </>
            )}
            {origin === 'env' && (
                <span
                    id={originId}
                    title="Loaded from .env"
                    className="rounded-md border border-border-subtle bg-surface-subtle px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground"
                >
                    .env
                </span>
            )}
            {origin === 'default' && (
                <span id={originId} className="text-[11px] text-muted-foreground/80">
                    Default
                </span>
            )}
        </span>
    );
}

type WeekdayPickerProps = {
    label: string;
    value: number[];
    onChange: (days: number[]) => void;
    describedBy: string;
    origin: SettingField['origin'];
    originId: string;
    onReset: () => void;
};

export function WeekdayPicker({ label, value, onChange, describedBy, origin, originId, onReset }: WeekdayPickerProps) {
    const toggle = (day: number, checked: boolean): void =>
        onChange(checked ? [...value.filter((other) => other !== day), day].sort((a, b) => a - b) : value.filter((other) => other !== day));

    const isWeekdays = value.length === 5 && [1, 2, 3, 4, 5].every((day, index) => value[index] === day);
    const isEveryDay = value.length === 7;

    return (
        <fieldset aria-describedby={describedBy} className="flex flex-col gap-2.5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <legend className="text-sm font-medium text-foreground">{label}</legend>
                <div className="flex flex-wrap items-center gap-2">
                    <div className="inline-flex items-center gap-1 rounded-lg border border-border-subtle bg-surface-subtle p-0.5">
                        <button
                            type="button"
                            onClick={() => onChange([1, 2, 3, 4, 5])}
                            className={cn(
                                'rounded-md px-2 py-0.5 text-[11px] font-medium transition-colors',
                                isWeekdays ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            Weekdays
                        </button>
                        <button
                            type="button"
                            onClick={() => onChange([1, 2, 3, 4, 5, 6, 7])}
                            className={cn(
                                'rounded-md px-2 py-0.5 text-[11px] font-medium transition-colors',
                                isEveryDay ? 'bg-card text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            Every day
                        </button>
                    </div>
                    <OriginIndicator origin={origin} originId={originId} label={label} onReset={onReset} />
                </div>
            </div>
            <div className="grid grid-cols-7 gap-1.5 sm:flex sm:flex-wrap sm:gap-2">
                {WEEKDAYS.map(({ day, short, long }) => {
                    const active = value.includes(day);

                    return (
                        <label
                            key={day}
                            className={cn(
                                'inline-flex h-9 cursor-pointer items-center justify-center rounded-lg border px-2 text-xs transition-all select-none has-focus-visible:ring-2 has-focus-visible:ring-ring sm:min-w-12 sm:px-3 sm:text-sm',
                                active
                                    ? 'border-primary/50 bg-primary/15 font-medium text-primary shadow-xs'
                                    : 'border-input bg-input-bg font-normal text-foreground-secondary hover:border-ring/60 hover:text-foreground',
                            )}
                        >
                            <input
                                type="checkbox"
                                className="sr-only"
                                checked={active}
                                onChange={(event) => toggle(day, event.target.checked)}
                                aria-label={long}
                            />
                            <span aria-hidden="true">{short}</span>
                        </label>
                    );
                })}
            </div>
        </fieldset>
    );
}

export function WindowSummaryBanner({
    anyTime,
    days,
    start,
    end,
    timezone,
}: {
    anyTime: boolean;
    days: number[];
    start: string;
    end: string;
    timezone: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs leading-5',
                anyTime
                    ? 'border-border bg-surface-subtle text-foreground'
                    : 'border-border-subtle bg-surface-subtle/70 text-foreground-secondary',
            )}
        >
            <Clock className={cn('size-4 shrink-0', anyTime ? 'text-muted-foreground' : 'text-primary')} aria-hidden="true" />
            {anyTime ? (
                <span>
                    <strong className="font-medium text-foreground">Active 24/7</strong> — boards are polled whenever a run is due.
                </span>
            ) : (
                <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5 tabular-nums">
                    <span className="font-medium text-foreground">{formatWeekdaysSummary(days)}</span>
                    <span aria-hidden="true" className="text-muted-foreground">
                        ·
                    </span>
                    <span>
                        {start || '—'} – {end || '—'}
                    </span>
                    <span aria-hidden="true" className="text-muted-foreground">
                        ·
                    </span>
                    <span className="font-mono text-[11px] text-muted-foreground">{timezone || 'UTC'}</span>
                </span>
            )}
        </div>
    );
}

type SettingFieldRowProps = {
    setting: SettingField;
    value: FieldValue;
    error: string | undefined;
    onChange: (value: FieldValue) => void;
    onReset: () => void;
    className?: string;
};

export function SettingFieldRow({ setting, value, error, onChange, onReset, className }: SettingFieldRowProps) {
    const id = useId();
    const [revealed, setRevealed] = useState(false);

    const originId = `${id}-origin`;
    const helpId = `${id}-help`;
    const errorId = `${id}-error`;

    const describedBy = [setting.help === null ? null : helpId, originId, error === undefined ? null : errorId]
        .filter((part) => part !== null)
        .join(' ');

    const shared = { id, 'aria-describedby': describedBy, 'aria-invalid': error !== undefined };

    if (setting.type === 'toggle') {
        const isTestModeActive = setting.field === 'discord_test_mode' && value === true;

        return (
            <div className={cn('flex flex-col gap-1.5 sm:col-span-2', className)}>
                <div
                    className={cn(
                        'flex items-start justify-between gap-4 rounded-xl border px-4 py-3.5 transition-colors',
                        isTestModeActive
                            ? 'border-warning/35 bg-warning/8'
                            : 'border-border-subtle bg-surface-subtle/60 hover:border-border',
                    )}
                >
                    <div className="flex min-w-0 flex-col gap-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <Label htmlFor={id} className="cursor-pointer font-medium text-foreground">
                                {setting.label}
                            </Label>
                            <OriginIndicator origin={setting.origin} originId={originId} label={setting.label} onReset={onReset} />
                        </div>
                        {setting.help !== null && (
                            <p id={helpId} className="text-xs leading-5 text-muted-foreground">
                                {setting.help}
                            </p>
                        )}
                    </div>
                    <Switch {...shared} className="mt-0.5 shrink-0" checked={value === true} onCheckedChange={(checked) => onChange(checked)} />
                </div>
                {error !== undefined && (
                    <p id={errorId} className="text-xs leading-5 font-medium text-destructive" role="alert">
                        {error}
                    </p>
                )}
            </div>
        );
    }

    if (setting.type === 'weekdays') {
        return (
            <div className={cn('flex flex-col gap-1.5 sm:col-span-2', className)}>
                <WeekdayPicker
                    label={setting.label}
                    value={Array.isArray(value) ? value : []}
                    onChange={onChange}
                    describedBy={describedBy}
                    origin={setting.origin}
                    originId={originId}
                    onReset={onReset}
                />
                {setting.help !== null && (
                    <p id={helpId} className="text-xs leading-5 text-muted-foreground">
                        {setting.help}
                    </p>
                )}
                {error !== undefined && (
                    <p id={errorId} className="text-xs leading-5 font-medium text-destructive" role="alert">
                        {error}
                    </p>
                )}
            </div>
        );
    }

    if (setting.type === 'terms') {
        const terms = parseTerms(String(value));

        return (
            <div className={cn('flex flex-col gap-1.5 sm:col-span-2', className)}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <Label htmlFor={id}>{setting.label}</Label>
                        <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium tabular-nums text-muted-foreground">
                            {terms.length}
                        </span>
                    </div>
                    <OriginIndicator origin={setting.origin} originId={originId} label={setting.label} onReset={onReset} />
                </div>
                <TagInput
                    id={id}
                    values={terms}
                    onChange={(next) => onChange(next.join(', '))}
                    splitOnComma={true}
                    placeholder="Type a term and press Enter…"
                    addPlaceholder="Add term…"
                    invalid={error !== undefined}
                    describedBy={describedBy}
                />
                {setting.help !== null && (
                    <p id={helpId} className="text-xs leading-5 text-muted-foreground">
                        {setting.help}
                    </p>
                )}
                {error !== undefined && (
                    <p id={errorId} className="text-xs leading-5 font-medium text-destructive" role="alert">
                        {error}
                    </p>
                )}
            </div>
        );
    }

    if (setting.type === 'secret') {
        return (
            <div className={cn('flex flex-col gap-1.5 sm:col-span-2', className)}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <Label htmlFor={id}>{setting.label}</Label>
                        <StatusPill tone={setting.isSet ? 'success' : 'neutral'} className="py-0 text-[11px]">
                            {setting.isSet ? 'Configured' : 'Not set'}
                        </StatusPill>
                    </div>
                    <OriginIndicator origin={setting.origin} originId={originId} label={setting.label} onReset={onReset} />
                </div>
                <div className="relative">
                    <Input
                        {...shared}
                        type={revealed ? 'text' : 'password'}
                        autoComplete="new-password"
                        placeholder={setting.isSet ? '••••••••••••  Enter a new value to replace' : 'Paste secret value…'}
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className="pr-10 font-mono text-sm"
                    />
                    <button
                        type="button"
                        onClick={() => setRevealed((current) => !current)}
                        aria-label={revealed ? 'Hide value' : 'Show value'}
                        className="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-lg text-muted-foreground transition-colors hover:text-foreground"
                    >
                        {revealed ? <EyeOff className="size-4" aria-hidden="true" /> : <Eye className="size-4" aria-hidden="true" />}
                    </button>
                </div>
                {setting.help !== null && (
                    <p id={helpId} className="text-xs leading-5 text-muted-foreground">
                        {setting.help}
                    </p>
                )}
                {error !== undefined && (
                    <p id={errorId} className="text-xs leading-5 font-medium text-destructive" role="alert">
                        {error}
                    </p>
                )}
            </div>
        );
    }

    const unit = setting.type === 'integer' ? integerUnit(setting.field) : null;
    const intervalHint = setting.field.endsWith('_interval') ? formatIntervalHint(String(value)) : null;
    const dollarSuffix = setting.type === 'dollars' ? (setting.field.endsWith('_price') ? '/ 1M' : 'USD') : null;
    const isDiscordAppId = setting.field === 'discord_application_id';

    return (
        <div className={cn('flex flex-col gap-1.5', isDiscordAppId && 'sm:col-span-2', className)}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Label htmlFor={id}>{setting.label}</Label>
                <OriginIndicator origin={setting.origin} originId={originId} label={setting.label} onReset={onReset} />
            </div>

            {setting.type === 'dollars' ? (
                <div className="relative flex items-center">
                    <span className="pointer-events-none absolute left-3 text-xs font-medium text-muted-foreground select-none">$</span>
                    <Input
                        {...shared}
                        type="number"
                        step="any"
                        autoComplete="off"
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className="pl-7 pr-14 tabular-nums"
                    />
                    <span className="pointer-events-none absolute right-3 text-xs text-muted-foreground select-none">{dollarSuffix}</span>
                </div>
            ) : setting.type === 'timezone' ? (
                <div className="relative flex items-center">
                    <Globe className="pointer-events-none absolute left-3 size-4 text-muted-foreground" aria-hidden="true" />
                    <Input
                        {...shared}
                        type="text"
                        list={TIMEZONE_LIST_ID}
                        spellCheck={false}
                        autoComplete="off"
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className="pl-9"
                    />
                </div>
            ) : (
                <div className="relative flex items-center">
                    <Input
                        {...shared}
                        type={setting.type === 'integer' ? 'number' : setting.type === 'time_of_day' ? 'time' : 'text'}
                        step={setting.type === 'time_of_day' ? 60 : undefined}
                        inputMode={isDiscordAppId ? 'numeric' : undefined}
                        placeholder={isDiscordAppId ? '123456789012345678' : undefined}
                        autoComplete="off"
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className={cn(
                            setting.type === 'integer' && unit !== null && 'pr-18 tabular-nums',
                            setting.type === 'time_of_day' && 'tabular-nums',
                            isDiscordAppId && 'font-mono text-sm',
                        )}
                    />
                    {unit !== null && (
                        <span className="pointer-events-none absolute right-3 text-xs text-muted-foreground select-none">{unit}</span>
                    )}
                </div>
            )}

            {(setting.help !== null || intervalHint !== null) && (
                <p id={helpId} className="text-xs leading-5 text-muted-foreground">
                    {intervalHint !== null && (
                        <span className="font-medium text-foreground-secondary">
                            {intervalHint}
                            {setting.help !== null ? ' · ' : ''}
                        </span>
                    )}
                    {setting.help}
                </p>
            )}
            {error !== undefined && (
                <p id={errorId} className="text-xs leading-5 font-medium text-destructive" role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}

type SettingsFormFooterProps = {
    isDirty: boolean;
    processing: boolean;
    onDiscard: () => void;
    saveAriaLabel: string;
    saveLabel?: string;
    left?: ReactNode;
};

export function SettingsFormFooter({
    isDirty,
    processing,
    onDiscard,
    saveAriaLabel,
    saveLabel = 'Save',
    left,
}: SettingsFormFooterProps) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-b-xl border-t border-border-subtle bg-surface-subtle/40 px-5 py-3.5 sm:px-6">
            <div className="flex flex-wrap items-center gap-3">
                {left ?? (
                    <p className="flex items-center gap-2 text-xs leading-5 text-muted-foreground">
                        {isDirty ? (
                            <>
                                <span className="size-2 rounded-full bg-warning" aria-hidden="true" />
                                <span className="font-medium text-foreground-secondary">Unsaved changes</span>
                            </>
                        ) : (
                            'Changes apply from the next run.'
                        )}
                    </p>
                )}
            </div>
            <div className="flex items-center gap-2">
                {isDirty && (
                    <Button type="button" variant="ghost" size="sm" onClick={onDiscard} disabled={processing}>
                        Discard
                    </Button>
                )}
                <Button type="submit" disabled={processing || !isDirty} aria-label={saveAriaLabel}>
                    {processing ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Save aria-hidden="true" />}
                    {saveLabel}
                </Button>
            </div>
        </div>
    );
}
