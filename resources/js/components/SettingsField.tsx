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
        <span className={cn('inline-flex shrink-0 items-center gap-1.5 text-xs text-muted-foreground', className)}>
            {origin === 'saved' && (
                <>
                    <span id={originId} className="inline-flex items-center gap-1.5 font-medium text-foreground-secondary">
                        <span className="size-1.5 rounded-full bg-primary" aria-hidden="true" />
                        Saved
                    </span>
                    <button
                        type="button"
                        onClick={onReset}
                        className="inline-flex min-h-6 items-center gap-1 rounded-sm px-1.5 font-medium transition-colors hover:text-foreground"
                        aria-label={`Reset ${label}`}
                    >
                        <RotateCcw className="size-3" aria-hidden="true" />
                        Reset
                    </button>
                </>
            )}
            {origin === 'env' && (
                <span id={originId} title="Loaded from .env" className="num">
                    .env
                </span>
            )}
            {origin === 'default' && <span id={originId}>Default</span>}
        </span>
    );
}

type WeekdayPickerProps = {
    labelledBy: string;
    describedBy: string;
    value: number[];
    onChange: (days: number[]) => void;
};

export function WeekdayPicker({ labelledBy, describedBy, value, onChange }: WeekdayPickerProps) {
    const toggle = (day: number, checked: boolean): void =>
        onChange(checked ? [...value.filter((other) => other !== day), day].sort((a, b) => a - b) : value.filter((other) => other !== day));

    const presets = [
        { label: 'Weekdays', days: [1, 2, 3, 4, 5] },
        { label: 'Every day', days: [1, 2, 3, 4, 5, 6, 7] },
    ];

    return (
        <div role="group" aria-labelledby={labelledBy} aria-describedby={describedBy} className="flex flex-wrap items-center gap-x-5 gap-y-2.5">
            <div className="grid grow grid-cols-7 gap-1.5 sm:flex sm:grow-0 sm:flex-wrap">
                {WEEKDAYS.map(({ day, short, long }) => {
                    const active = value.includes(day);

                    return (
                        <label
                            key={day}
                            className={cn(
                                'inline-flex h-9 cursor-pointer items-center justify-center rounded-md border text-sm transition-colors select-none has-focus-visible:ring-2 has-focus-visible:ring-ring sm:w-12',
                                active
                                    ? 'border-primary font-medium text-foreground'
                                    : 'border-input text-muted-foreground hover:text-foreground',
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
            <div className="flex gap-4">
                {presets.map((preset) => (
                    <button
                        key={preset.label}
                        type="button"
                        aria-pressed={value.join() === preset.days.join()}
                        onClick={() => onChange(preset.days)}
                        className="min-h-6 rounded-sm text-xs font-medium text-muted-foreground transition-colors hover:text-foreground aria-pressed:text-foreground"
                    >
                        {preset.label}
                    </button>
                ))}
            </div>
        </div>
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
        <div className="flex items-start gap-2.5 rounded-lg border border-border px-3.5 py-2.5 text-sm leading-6 text-foreground-secondary">
            <Clock className="mt-1 size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
            {anyTime ? (
                <span>
                    <strong className="font-medium text-foreground">Active 24/7</strong> — boards are polled whenever a run is due.
                </span>
            ) : (
                <span className="flex flex-wrap items-center gap-x-4">
                    <span className="font-medium text-foreground">{formatWeekdaysSummary(days)}</span>
                    <span className="num text-foreground">
                        {start || '—'} – {end || '—'}
                    </span>
                    <span className="num text-muted-foreground">{timezone || 'UTC'}</span>
                </span>
            )}
        </div>
    );
}

/** A group of settings, one row each with a hairline between them. The rows lay themselves out by the width of the group. */
export function SettingRows({ children }: { children: ReactNode }) {
    return <div className="@container divide-y divide-border-subtle">{children}</div>;
}

type SettingRowProps = {
    /** The label and anything read beside it, such as where the value comes from. */
    label: ReactNode;
    help?: ReactNode;
    helpId?: string;
    error?: string;
    errorId?: string;
    /** `beside`: control right of the label where there is room. `switch`: always right. `below`: full width under it. */
    control?: 'beside' | 'switch' | 'below';
    children: ReactNode;
};

/** One setting of a <SettingRows>: label and help on the left, its control on the right. */
export function SettingRow({ label, help, helpId, error, errorId, control = 'beside', children }: SettingRowProps) {
    return (
        <div
            className={cn(
                'gap-x-8 gap-y-3 py-5 first:pt-0 last:pb-0',
                control === 'switch' ? 'flex items-start justify-between' : 'grid',
                control === 'beside' && '@xl:grid-cols-[minmax(0,1fr)_minmax(0,18rem)]',
            )}
        >
            <div className="flex min-w-0 flex-col gap-1">
                <div className="flex min-h-6 flex-wrap items-center gap-x-3 gap-y-1">{label}</div>
                {help !== undefined && help !== null && (
                    <p id={helpId} className="max-w-[65ch] text-xs leading-5 text-muted-foreground">
                        {help}
                    </p>
                )}
                {control === 'switch' && error !== undefined && <RowError id={errorId}>{error}</RowError>}
            </div>
            <div className={cn('flex min-w-0 flex-col gap-1.5', control === 'switch' && 'shrink-0 pt-0.5')}>
                {children}
                {control !== 'switch' && error !== undefined && <RowError id={errorId}>{error}</RowError>}
            </div>
        </div>
    );
}

function RowError({ id, children }: { id?: string; children: ReactNode }) {
    return (
        <p id={id} className="text-xs leading-5 font-medium text-destructive" role="alert">
            {children}
        </p>
    );
}

type SettingFieldRowProps = {
    setting: SettingField;
    value: FieldValue;
    error: string | undefined;
    onChange: (value: FieldValue) => void;
    onReset: () => void;
};

export function SettingFieldRow({ setting, value, error, onChange, onReset }: SettingFieldRowProps) {
    const id = useId();
    const [revealed, setRevealed] = useState(false);

    const labelId = `${id}-label`;
    const originId = `${id}-origin`;
    const helpId = `${id}-help`;
    const errorId = `${id}-error`;

    const intervalHint = setting.field.endsWith('_interval') ? formatIntervalHint(String(value)) : null;
    const hasHelp = setting.help !== null || intervalHint !== null;

    const describedBy = [hasHelp ? helpId : null, originId, error === undefined ? null : errorId]
        .filter((part) => part !== null)
        .join(' ');

    const shared = { id, 'aria-describedby': describedBy, 'aria-invalid': error !== undefined };
    const origin = <OriginIndicator origin={setting.origin} originId={originId} label={setting.label} onReset={onReset} />;
    const row = { help: setting.help, helpId, error, errorId };

    if (setting.type === 'toggle') {
        return (
            <SettingRow
                {...row}
                control="switch"
                label={
                    <>
                        <Label htmlFor={id} className="cursor-pointer">
                            {setting.label}
                        </Label>
                        {origin}
                    </>
                }
            >
                <Switch {...shared} checked={value === true} onCheckedChange={(checked) => onChange(checked)} />
            </SettingRow>
        );
    }

    if (setting.type === 'weekdays') {
        return (
            <SettingRow
                {...row}
                control="below"
                label={
                    <>
                        <span id={labelId} className="text-sm font-medium text-foreground">
                            {setting.label}
                        </span>
                        {origin}
                    </>
                }
            >
                <WeekdayPicker
                    labelledBy={labelId}
                    describedBy={describedBy}
                    value={Array.isArray(value) ? value : []}
                    onChange={onChange}
                />
            </SettingRow>
        );
    }

    if (setting.type === 'terms') {
        const terms = parseTerms(String(value));

        return (
            <SettingRow
                {...row}
                control="below"
                label={
                    <>
                        <Label htmlFor={id}>{setting.label}</Label>
                        <span className="num text-xs text-muted-foreground">{terms.length}</span>
                        {origin}
                    </>
                }
            >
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
            </SettingRow>
        );
    }

    if (setting.type === 'secret') {
        return (
            <SettingRow
                {...row}
                control="below"
                label={
                    <>
                        <Label htmlFor={id}>{setting.label}</Label>
                        <StatusPill tone={setting.isSet ? 'success' : 'neutral'}>{setting.isSet ? 'Configured' : 'Not set'}</StatusPill>
                        {origin}
                    </>
                }
            >
                <div className="relative">
                    <Input
                        {...shared}
                        type={revealed ? 'text' : 'password'}
                        autoComplete="new-password"
                        placeholder={setting.isSet ? '••••••••••••  Enter a new value to replace' : 'Paste secret value…'}
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className="num pr-10"
                    />
                    <button
                        type="button"
                        onClick={() => setRevealed((current) => !current)}
                        aria-label={revealed ? 'Hide value' : 'Show value'}
                        className="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-md text-muted-foreground transition-colors hover:text-foreground"
                    >
                        {revealed ? <EyeOff className="size-4" aria-hidden="true" /> : <Eye className="size-4" aria-hidden="true" />}
                    </button>
                </div>
            </SettingRow>
        );
    }

    const unit = setting.type === 'integer' ? integerUnit(setting.field) : null;
    const dollarSuffix = setting.type === 'dollars' ? (setting.field.endsWith('_price') ? '/ 1M' : 'USD') : null;
    const isDiscordAppId = setting.field === 'discord_application_id';

    return (
        <SettingRow
            {...row}
            help={
                hasHelp ? (
                    <>
                        {intervalHint !== null && (
                            <span className="font-medium text-foreground-secondary">
                                {intervalHint}
                                {setting.help !== null ? ' · ' : ''}
                            </span>
                        )}
                        {setting.help}
                    </>
                ) : null
            }
            label={
                <>
                    <Label htmlFor={id}>{setting.label}</Label>
                    {origin}
                </>
            }
        >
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
                        className="num pr-14 pl-7"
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
                            (setting.type === 'integer' || setting.type === 'time_of_day' || isDiscordAppId) && 'num',
                            unit !== null && 'pr-18',
                        )}
                    />
                    {unit !== null && (
                        <span className="pointer-events-none absolute right-3 text-xs text-muted-foreground select-none">{unit}</span>
                    )}
                </div>
            )}
        </SettingRow>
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
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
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
            <div className="ml-auto flex items-center gap-2">
                {isDirty && (
                    <Button type="button" variant="ghost" onClick={onDiscard} disabled={processing}>
                        Discard
                    </Button>
                )}
                {/* Green only while there is something to save, so the page never shows a row of dimmed green buttons. */}
                <Button type="submit" variant={isDirty ? 'default' : 'outline'} disabled={processing || !isDirty} aria-label={saveAriaLabel}>
                    {processing ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Save aria-hidden="true" />}
                    {saveLabel}
                </Button>
            </div>
        </div>
    );
}
