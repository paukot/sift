import { router, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import FormField from '@/components/FormField';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { NamedCv } from '@/contracts/pages';

type CvSelectProps = {
    value: string;
    onChange: (cvId: string) => void;
    /** The CV the application already names, which may no longer be offered. */
    current?: NamedCv | null;
    label?: string;
    error?: string;
    disabled?: boolean;
};

/**
 * Which CV an application was sent with. Not drawn for a user who keeps no CVs in Sift.
 */
export default function CvSelect({ value, onChange, current = null, label = 'CV you sent (optional)', error, disabled }: CvSelectProps) {
    const id = useId();
    const cvs = usePage().props.kit?.cvs ?? [];
    const options = current === null || cvs.some((cv) => cv.id === current.id) ? cvs : [current, ...cvs];

    if (options.length === 0) {
        return null;
    }

    return (
        <FormField label={label} htmlFor={id} error={error}>
            <NativeSelect
                id={id}
                className="w-full"
                value={value}
                disabled={disabled}
                onChange={(event) => onChange(event.target.value)}
                aria-invalid={error !== undefined}
            >
                <NativeSelectOption value="">Not recorded</NativeSelectOption>
                {options.map((cv) => (
                    <NativeSelectOption key={cv.id} value={cv.id}>
                        {cv.name}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </FormField>
    );
}

/** The CV of an application that is already recorded; a change is saved at once. */
export function SentCv({ cv, url }: { cv: NamedCv | null; url: string }) {
    const [saving, setSaving] = useState(false);

    const save = (cvId: string) => {
        router.put(url, { cv_id: cvId }, { preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) });
    };

    return <CvSelect label="CV you sent" value={cv?.id ?? ''} current={cv} onChange={save} disabled={saving} />;
}

/** The CV a new application proposes: the last one that was sent. */
export function useDefaultCv(): string {
    return usePage().props.kit?.defaultCvId ?? '';
}
