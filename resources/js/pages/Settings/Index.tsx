import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, useId } from 'react';
import type { SettingField, SettingsGroup, SettingsPageProps } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary, focusRing } from '@/lib/ui';

type FormValues = Record<string, string | boolean>;

const ORIGINS: Record<SettingField['origin'], string> = {
    saved: 'Saved here',
    env: 'From .env',
    default: 'Default',
};

const inputClass = `mt-1 block w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm ${focusRing}`;

function initialValues(settings: SettingField[]): FormValues {
    return Object.fromEntries(
        settings.map((setting) => {
            if (setting.type === 'toggle') {
                return [setting.field, setting.value === true];
            }

            return [setting.field, setting.type === 'secret' || setting.value === null ? '' : String(setting.value)];
        }),
    );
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
    value: string | boolean;
    error: string | undefined;
    onChange: (value: string | boolean) => void;
    onReset: () => void;
};

function Field({ setting, value, error, onChange, onReset }: FieldProps) {
    const id = useId();
    const describedBy = [setting.help === null ? null : `${id}-help`, `${id}-origin`, error === undefined ? null : `${id}-error`]
        .filter((part) => part !== null)
        .join(' ');
    const shared = { id, 'aria-describedby': describedBy, 'aria-invalid': error !== undefined };

    return (
        <div className={setting.type === 'terms' ? 'sm:col-span-2' : undefined}>
            {setting.type === 'toggle' ? (
                <label htmlFor={id} className="flex items-center gap-2 text-sm font-medium">
                    <input
                        {...shared}
                        type="checkbox"
                        checked={value === true}
                        onChange={(event) => onChange(event.target.checked)}
                        className="h-4 w-4 rounded border-slate-300 text-indigo-600"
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
                        type={setting.type === 'secret' ? 'password' : setting.type === 'integer' || setting.type === 'dollars' ? 'number' : 'text'}
                        step={setting.type === 'dollars' ? 'any' : undefined}
                        autoComplete={setting.type === 'secret' ? 'new-password' : 'off'}
                        placeholder={setting.type === 'secret' ? (setting.isSet ? 'Set. Type to replace it.' : 'Not set') : undefined}
                        value={String(value)}
                        onChange={(event) => onChange(event.target.value)}
                        className={inputClass}
                    />
                </>
            )}
            {setting.help !== null && (
                <p id={`${id}-help`} className="mt-1 text-xs text-slate-600">
                    {setting.help}
                </p>
            )}
            <p className="mt-1 text-xs text-slate-600">
                <span id={`${id}-origin`}>{ORIGINS[setting.origin]}</span>
                {setting.origin === 'saved' && (
                    <button type="button" onClick={onReset} className={`ml-2 rounded-sm underline ${focusRing}`} aria-label={`Reset ${setting.label}`}>
                        Reset
                    </button>
                )}
            </p>
            {error !== undefined && (
                <p id={`${id}-error`} className="mt-1 text-xs font-medium text-red-700" role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}

function GroupForm({ group }: { group: SettingsGroup }) {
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
        <section aria-labelledby={headingId} className="rounded-lg border border-slate-200 bg-white p-4">
            <h2 id={headingId} className="text-lg font-semibold">
                {group.title}
            </h2>
            <p className="mt-1 text-sm text-slate-700">{group.description}</p>

            <form onSubmit={save} noValidate className="mt-4 space-y-5">
                {bySection(group.settings).map(([section, settings]) => (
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
                <button type="submit" disabled={processing || !isDirty} aria-label={`Save ${group.title}`} className={buttonPrimary}>
                    Save
                </button>
            </form>
        </section>
    );
}

export default function SettingsIndex({ groups, presetsUrl }: SettingsPageProps) {
    return (
        <>
            <Head title="Settings" />
            <h1 className="text-2xl font-semibold">Settings</h1>
            <p className="mt-1 text-sm text-slate-700">
                A value saved here replaces the one from .env. Database, application key and backup settings stay in .env.
            </p>
            <p className="mt-3">
                <Link href={presetsUrl} className={buttonSecondary}>
                    Edit matching presets
                </Link>
            </p>

            <div className="mt-6 space-y-6">
                {groups.map((group) => (
                    // Remount when the server's values change, so the form starts again from them.
                    <GroupForm key={`${group.key}:${JSON.stringify(group.settings)}`} group={group} />
                ))}
            </div>
        </>
    );
}
