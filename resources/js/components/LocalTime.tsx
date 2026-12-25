import { usePage } from '@inertiajs/react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formatInTimezone } from '@/lib/time';

type LocalTimeProps = {
    /** UTC ISO 8601 instant, or null when the event has not happened. */
    value: string | null;
    /** Text for a missing instant. */
    empty?: string;
};

/**
 * A time in the user's timezone. The machine-readable value is in the datetime attribute, and the UTC instant is
 * available as a tooltip and as hidden text for screen readers.
 */
export default function LocalTime({ value, empty = 'Never' }: LocalTimeProps) {
    const { auth } = usePage().props;

    if (value === null) {
        return <span className="text-muted-foreground">{empty}</span>;
    }

    const timezone = auth.user?.timezone ?? 'UTC';

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <time dateTime={value} className="num cursor-default text-[0.9375em] decoration-muted-foreground/40 decoration-dotted underline-offset-4 hover:underline">
                    {formatInTimezone(value, timezone)}
                    <span className="sr-only"> (UTC {value})</span>
                </time>
            </TooltipTrigger>
            <TooltipContent>
                <span className="font-mono">{value}</span> UTC
            </TooltipContent>
        </Tooltip>
    );
}
