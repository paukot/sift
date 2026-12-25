import { usePage } from '@inertiajs/react';
import { CalendarClock, CalendarX } from 'lucide-react';
import { StatusPill } from '@/components/StatusBadges';
import { dayInTimezone, daysBetween } from '@/lib/time';

/** From this many days on, an expiry is a date to know and no longer a reason to hurry. */
const SOON_DAYS = 3;

/**
 * How long a vacancy can still be applied to, by the closing date its boards state. Nothing is shown without one.
 */
export default function ExpiryNote({ openUntil, isExpired }: { openUntil: string | null; isExpired: boolean }) {
    const { auth } = usePage().props;

    if (openUntil === null) {
        return null;
    }

    const timezone = auth.user?.timezone ?? 'UTC';
    const lastDay = dayInTimezone(new Date(openUntil), timezone);

    if (isExpired) {
        return (
            <StatusPill tone="neutral" icon={CalendarX}>
                Expired {lastDay}
            </StatusPill>
        );
    }

    const days = daysBetween(dayInTimezone(new Date(), timezone), lastDay);
    const when = days <= 0 ? 'today' : days === 1 ? 'tomorrow' : `in ${days} days`;

    return (
        <StatusPill tone={days <= SOON_DAYS ? 'warning' : 'neutral'} icon={CalendarClock}>
            Expires {when}
        </StatusPill>
    );
}
