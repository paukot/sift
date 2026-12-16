import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import { Ban, Globe, Save, Send, Settings, SlidersHorizontal } from 'lucide-react';
import PageHeader from '@/components/PageHeader';
import type { SettingField, SettingsGroup, SettingsPageProps } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

type FieldValue = string | boolean | number[];

type FormValues = Record<string, FieldValue>;

/** The id of the one list of timezones every timezone field suggests from. */
const TIMEZONE_LIST_ID = 'settings-timezones';

const WEEKDAYS: { day: number; short: string; long: string }[] = [
    { day: 1, short: 'Mon', long: 'Monday' },
    { day: 2, short: 'Tue', long: 'Tuesday' },
    { day: 3, short: 'Wed', long: 'Wednesday' },
    { day: 4, short: 'Thu', long: 'Thursday' },
    { day: 5, short: 'Fri', long: 'Friday' },
    { day: 6, short: 'Sat', long: 'Saturday' },
    { day: 7, short: 'Sun', long: 'Sunday' },
];

const ORIGINS: Record<SettingField['origin'], string> = {
    saved: 'Saved here',
    env: 'From .env',
    default: 'Default',
};

const inputClass = `mt-1 block w-full field`;

function initialValues(settings: SettingField[]): FormValues {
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
function isVisible(setting: SettingField, data: FormValues): boolean {
    return Object.entries(setting.visibleWhen).every(([field, expected]) => (data[field] === true) === expected);
}

/** Fields under their section headings, in the order the server sent them. */
function bySection(settings: SettingField[]): [string | null, SettingField[]][] {
    const sections = new Map<string | null, SettingField[]>();

    for (const setting of settings) {
        sections.set(setting.section, [...(sections.get(setting.section) ?? []), setting]);
    }

    return [...sections.entries()];
}

type FieldProps = {
    setting: SettingField;
    value: FieldValue;
    error: string | undefined;
    onChange: (value: FieldValue) => void;
    onReset: () => void;
};

type WeekdayPickerProps = {
    label: string;
    value: number[];
    onChange: (days: number[]) => void;
    describedBy: string;
};

function WeekdayPicker({ label, value, onChange, describedBy }: WeekdayPickerProps) {
    const toggle = (day: number, checked: boolean): void =>
        onChange(checked ? [...value.filter((other) => other !== day), day].sort((a, b) => a - b) : value.filter((other) => other !== day));

    return (
        <fieldset aria-describedby={describedBy}>
            <legend className="text-sm font-medium">{label}</legend>
            <div className="mt-1 flex flex-wrap gap-1.5">
                {WEEKDAYS.map(({ day, short, long }) => (
                    <label
                        key={day}
                        className="flex cursor-pointer items-center gap-1.5 rounded-md border px-2 py-1 text-sm has-checked:border-primary has-checked:bg-primary/12 has-focus-visible:ring-2 has-focus-visible:ring-ring"
                    >
                        <input
                            type="checkbox"
                            checked={value.includes(day)}
                            onChange={(event) => toggle(day, event.target.checked)}
                            className="size-3.5 accent-primary"
                            aria-label={long}
                        />
                        <span aria-hidden="true">{short}</span>
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function inputType(type: SettingField['type']): string {
    switch (type) {
        case 'secret':
            return 'password';
        case 'integer':
        case 'dollars':
            return 'number';
        case 'time_of_day':
            return 'time';
        default:
            return 'text';
    }
}

function Field({ setting, value, error, onChange, onReset }: FieldProps) {
    const id = useId();
    const describedBy = [setting.help === null ? null : `${id}-help`, `${id}-origin`, error === undefined ? null : `${id}-error`]
        .filter((part) => part !== null)
        .join(' ');
    const shared = { id, 'aria-describedby': describedBy, 'aria-invalid': error !== undefined };

    return (
        <div className={setting.type === 'terms' || setting.type === 'weekdays' ? 'sm:col-span-2' : undefined}>
            {setting.type === 'weekdays' ? (
                <WeekdayPicker label={setting.label} value={Array.isArray(value) ? value : []} onChange={onChange} describedBy={describedBy} />
            ) : setting.type === 'toggle' ? (
                <label htmlFor={id} className="flex items-center gap-2 text-sm font-medium">
                    <input
                        {...shared}
                        type="checkbox"
                        checked={value === true}
                        onChange={(event) => onChange(event.target.checked)}
                        className="size-4 rounded accent-primary"
                    />
                    {setting.label}
                </label>
            ) : (
                <>
                    <label htmlFor={id} className="text-sm font-medium">
                        {setting.label}
                    </label>
                    <input
                        {...shared}
                        type={inputType(setting.type)}
                        step={setting.type === 'dollars' ? 'any' : setting.type === 'time_of_day' ? 60 : undefined}
                        list={setting.type === 'timezone' ? TIMEZONE_LIST_ID : undefined}
                        spellCheck={setting.type === 'timezone' ? false : undefined}
                        autoComplete={setting.type === 'secret' ? 'new-password' : 'off'}
                        placeholder={setting.type === 'secret' ? (setting.isSet ? 'Set. Type to replace it.' : 'Not set') : undefined}
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className={inputClass}
                    />
                </>
            )}
            {setting.help !== null && (
                <p id={`${id}-help`} className="mt-1 text-xs text-muted-foreground">
                    {setting.help}
                </p>
            )}
            <p className="mt-1 text-xs text-muted-foreground">
                <span id={`${id}-origin`}>{ORIGINS[setting.origin]}</span>
                {setting.origin === 'saved' && (
                    <button type="button" onClick={onReset} className="ml-2 rounded-sm underline" aria-label={`Reset ${setting.label}`}>
                        Reset
                    </button>
                )}
            </p>
            {error !== undefined && (
                <p id={`${id}-error`} className="mt-1 text-xs font-medium text-destructive" role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}

/** The result arrives as a flash message at the top of the page, so the visit scrolls back up to it. */
function DiscordTest({ url, unsaved }: { url: string; unsaved: boolean }) {
    const { nav } = usePage().props;
    const [sending, setSending] = useState(false);
    const hintId = useId();

    return (
        <div className="mr-auto flex flex-wrap items-center gap-3">
            <button
                type="button"
                disabled={sending || unsaved}
                aria-describedby={hintId}
                onClick={() => router.post(url, {}, { onStart: () => setSending(true), onFinish: () => setSending(false) })}
                className={buttonVariants({ variant: 'outline' })}
            >
                <Send aria-hidden="true" />
                Send test message
            </button>
            <p id={hintId} className="text-xs text-muted-foreground">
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

function GroupForm({ group, testUrl }: { group: SettingsGroup; testUrl: string | null }) {
    const { data, setData, put, processing, errors, isDirty } = useForm<FormValues>(initialValues(group.settings));
    const headingId = useId();

    const errorFor = (field: string): string | undefined =>
        errors[field] ?? Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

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
        <section aria-labelledby={headingId} className="rounded-xl border bg-card p-5">
            <h2 id={headingId} className="text-base font-semibold">
                {group.title}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{group.description}</p>

            <form onSubmit={save} noValidate className="mt-4 space-y-5">
                {bySection(group.settings.filter((setting) => isVisible(setting, data))).map(([section, settings]) => (
                    <fieldset key={section ?? 'general'} className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        {section !== null && <legend className="mb-2 text-sm font-semibold">{section}</legend>}
                        {settings.map((setting) => (
                            <Field
                                key={setting.field}
                                setting={setting}
                                value={data[setting.field] ?? ''}
                                error={errorFor(setting.field)}
                                onChange={(value) => setData(setting.field, value)}
                                onReset={() => router.put(group.url, { reset: [setting.field] }, { preserveScroll: true })}
                            />
                        ))}
                    </fieldset>
                ))}
                <div className="flex flex-wrap items-center justify-end gap-3 border-t pt-4">
                    {testUrl !== null && <DiscordTest url={testUrl} unsaved={isDirty} />}
                    <button type="submit" disabled={processing || !isDirty} aria-label={`Save ${group.title}`} className={buttonVariants()}>
                        <Save aria-hidden="true" />
                        Save
                    </button>
                </div>
            </form>
        </section>
    );
}

/**
 * The owner's own timezone: every time in the app is shown in it, and the collection window follows it while the two
 * are the same.
 */
function TimezoneForm({ url, timezone }: { url: string; timezone: string }) {
    const { data, setData, put, processing, errors, isDirty } = useForm({ timezone });
    const headingId = useId();
    const inputId = useId();
    const describedBy = errors.timezone === undefined ? `${inputId}-help` : `${inputId}-help ${inputId}-error`;

    const save = (event: FormEvent): void => {
        event.preventDefault();
        put(url, { preserveScroll: true });
    };

    return (
        <section aria-labelledby={headingId} className="rounded-xl border bg-card p-5">
            <h2 id={headingId} className="flex items-center gap-2 text-base font-semibold">
                <Globe className="size-4 text-muted-foreground" aria-hidden="true" />
                You
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">Times across Sift are shown in your timezone.</p>
            <form onSubmit={save} noValidate className="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start">
                <div className="sm:w-96">
                    <label htmlFor={inputId} className="text-sm font-medium">
                        Your timezone
                    </label>
                    <input
                        id={inputId}
                        type="text"
                        list={TIMEZONE_LIST_ID}
                        spellCheck={false}
                        autoComplete="off"
                        value={data.timezone}
                        onChange={(event) => setData('timezone', event.target.value)}
                        aria-describedby={describedBy}
                        aria-invalid={errors.timezone !== undefined}
                        className={inputClass}
                    />
                    <p id={`${inputId}-help`} className="mt-1 text-xs text-muted-foreground">
                        Type to search, for example Europe/Warsaw. The collection window moves with it while both are in the same zone.
                    </p>
                    {errors.timezone !== undefined && (
                        <p id={`${inputId}-error`} className="mt-1 text-xs font-medium text-destructive" role="alert">
                            {errors.timezone}
                        </p>
                    )}
                </div>
                <button type="submit" disabled={processing || !isDirty} aria-label="Save your timezone" className={`${buttonVariants()} sm:mt-6`}>
                    <Save aria-hidden="true" />
                    Save
                </button>
            </form>
        </section>
    );
}

function BlockedCompaniesCard() {
    const { nav } = usePage().props;

    return (
        <section aria-labelledby="blocked-companies-heading" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-5">
            <div>
                <h2 id="blocked-companies-heading" className="text-base font-semibold">
                    Blocked companies
                </h2>
                <p className="text-sm text-muted-foreground">Hidden from the Feed, Listings and Dashboard, and never alerted.</p>
            </div>
            <Link href={nav.blockedCompanies} className={buttonVariants({ variant: 'outline' })}>
                <Ban aria-hidden="true" />
                Manage blocked companies
            </Link>
        </section>
    );
}

export default function SettingsIndex({ groups, discordTestUrl, presetsUrl, timezoneUrl, timezones }: SettingsPageProps) {
    const { auth } = usePage().props;
    const ownTimezone = auth.user?.timezone ?? 'UTC';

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

            <div className="space-y-6">
                {/* Remount when the saved timezone changes, so the form starts again from it. */}
                <TimezoneForm key={ownTimezone} url={timezoneUrl} timezone={ownTimezone} />
                {groups.map((group) => (
                    // Remount when the server's values change, so the form starts again from them.
                    <GroupForm
                        key={`${group.key}:${JSON.stringify(group.settings)}`}
                        group={group}
                        testUrl={group.key === 'discord' ? discordTestUrl : null}
                    />
                ))}

                <BlockedCompaniesCard />
            </div>
        </>
    );
}
