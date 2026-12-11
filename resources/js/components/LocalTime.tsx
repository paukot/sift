import { usePage } from '@inertiajs/react';
import { formatInTimezone } from '@/lib/time';

type LocalTimeProps = {
    /** UTC ISO 8601 instant, or null when the event has not happened. */
    value: string | null;
    /** Text for a missing instant. */
    empty?: string;
};

/**
 * A time in the owner's timezone. The machine-readable value is in the datetime attribute, and the UTC instant is
 * available as a tooltip and as hidden text for screen readers.
 */
export default function LocalTime({ value, empty = 'Never' }: LocalTimeProps) {
    const { auth } = usePage().props;

    if (value === null) {
        return <span className="text-slate-500">{empty}</span>;
    }

    const timezone = auth.user?.timezone ?? 'UTC';

    return (
        <time dateTime={value} title={`${value} (UTC)`}>
            {formatInTimezone(value, timezone)}
            <span className="sr-only"> (UTC {value})</span>
        </time>
    );
}
