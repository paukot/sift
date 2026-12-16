import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent, useId } from 'react';
import { Save, Settings, SlidersHorizontal } from 'lucide-react';
import PageHeader from '@/components/PageHeader';
import type { SettingField, SettingsGroup, SettingsPageProps } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

type FormValues = Record<string, string | boolean>;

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
        <section aria-labelledby={headingId} className="rounded-xl border bg-card p-5">
            <h2 id={headingId} className="text-base font-semibold">
                {group.title}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{group.description}</p>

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
                <div className="flex justify-end border-t pt-4">
                    <button type="submit" disabled={processing || !isDirty} aria-label={`Save ${group.title}`} className={buttonVariants()}>
                        <Save aria-hidden="true" />
                        Save
                    </button>
                </div>
            </form>
        </section>
    );
}

export default function SettingsIndex({ groups, presetsUrl }: SettingsPageProps) {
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

            <div className="space-y-6">
                {groups.map((group) => (
                    // Remount when the server's values change, so the form starts again from them.
                    <GroupForm key={`${group.key}:${JSON.stringify(group.settings)}`} group={group} />
                ))}
            </div>
        </>
    );
}
