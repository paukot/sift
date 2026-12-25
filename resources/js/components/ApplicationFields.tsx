import { useId } from 'react';
import CvSelect from '@/components/CvSelect';
import FormField from '@/components/FormField';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { ApplicationSource } from '@/contracts/pages';

type ApplicationFieldsProps = {
    appliedOn: string;
    listingId: string;
    cvId: string;
    sources: ApplicationSource[];
    errors: { applied_on?: string; applied_listing_id?: string; cv_id?: string };
    onAppliedOnChange: (value: string) => void;
    onListingChange: (value: string) => void;
    onCvChange: (value: string) => void;
    /** The latest date that can be picked, as YYYY-MM-DD. */
    max?: string;
};

/**
 * When, through which board and with which CV the user applied. Shared by the cluster page and the feed so both record the same thing.
 */
export default function ApplicationFields({
    appliedOn,
    listingId,
    cvId,
    sources,
    errors,
    onAppliedOnChange,
    onListingChange,
    onCvChange,
    max,
}: ApplicationFieldsProps) {
    const dateId = useId();
    const sourceId = useId();

    return (
        <>
            <FormField label="Date you applied (optional)" htmlFor={dateId} error={errors.applied_on}>
                <Input
                    id={dateId}
                    type="date"
                    max={max}
                    value={appliedOn}
                    onChange={(event) => onAppliedOnChange(event.target.value)}
                    aria-invalid={errors.applied_on !== undefined}
                />
            </FormField>
            <FormField label="Applied through (optional)" htmlFor={sourceId} error={errors.applied_listing_id}>
                <NativeSelect
                    id={sourceId}
                    value={listingId}
                    onChange={(event) => onListingChange(event.target.value)}
                    aria-invalid={errors.applied_listing_id !== undefined}
                    className="w-full"
                >
                    <NativeSelectOption value="">Not recorded</NativeSelectOption>
                    {sources.map((source) => (
                        <NativeSelectOption key={source.listingId} value={source.listingId}>
                            {source.sourceName}
                            {source.isLive ? '' : ' (no longer listed)'}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </FormField>
            <CvSelect value={cvId} onChange={onCvChange} error={errors.cv_id} />
        </>
    );
}
