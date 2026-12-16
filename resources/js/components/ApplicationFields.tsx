import { useId } from 'react';
import FieldError from '@/components/FieldError';
import type { ApplicationSource } from '@/contracts/pages';

const inputClasses = `mt-1 w-full field`;
const labelClasses = 'block text-xs font-medium uppercase tracking-wide text-muted-foreground';

type ApplicationFieldsProps = {
    appliedOn: string;
    listingId: string;
    sources: ApplicationSource[];
    errors: { applied_on?: string; applied_listing_id?: string };
    onAppliedOnChange: (value: string) => void;
    onListingChange: (value: string) => void;
    /** The latest date that can be picked, as YYYY-MM-DD. */
    max?: string;
};

/**
 * When and through which board the user applied. Shared by the cluster page and the feed so both record the same thing.
 */
export default function ApplicationFields({
    appliedOn,
    listingId,
    sources,
    errors,
    onAppliedOnChange,
    onListingChange,
    max,
}: ApplicationFieldsProps) {
    const dateId = useId();
    const sourceId = useId();

    return (
        <>
            <div>
                <label htmlFor={dateId} className={labelClasses}>
                    Date you applied (optional)
                </label>
                <input
                    id={dateId}
                    type="date"
                    max={max}
                    value={appliedOn}
                    onChange={(event) => onAppliedOnChange(event.target.value)}
                    className={inputClasses}
                />
                <FieldError message={errors.applied_on} />
            </div>
            <div>
                <label htmlFor={sourceId} className={labelClasses}>
                    Applied through (optional)
                </label>
                <select id={sourceId} value={listingId} onChange={(event) => onListingChange(event.target.value)} className={inputClasses}>
                    <option value="">Not recorded</option>
                    {sources.map((source) => (
                        <option key={source.listingId} value={source.listingId}>
                            {source.sourceName}
                            {source.isLive ? '' : ' (no longer listed)'}
                        </option>
                    ))}
                </select>
                <FieldError message={errors.applied_listing_id} />
            </div>
        </>
    );
}
