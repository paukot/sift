const formatters = new Map<string, Intl.DateTimeFormat>();

function formatterFor(timezone: string): Intl.DateTimeFormat {
    const cached = formatters.get(timezone);

    if (cached !== undefined) {
        return cached;
    }

    let formatter: Intl.DateTimeFormat;

    try {
        formatter = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'medium', timeZone: timezone });
    } catch {
        formatter = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'medium', timeZone: 'UTC' });
    }

    formatters.set(timezone, formatter);

    return formatter;
}

/**
 * Formats a UTC ISO 8601 instant in the given IANA timezone. An unknown zone falls back to UTC.
 */
export function formatInTimezone(isoUtc: string, timezone: string): string {
    const moment = new Date(isoUtc);

    return Number.isNaN(moment.getTime()) ? isoUtc : formatterFor(timezone).format(moment);
}

/**
 * Seconds between two instants, or null while the run has not both started and finished.
 */
export function secondsBetween(startIso: string | null, endIso: string | null): number | null {
    if (startIso === null || endIso === null) {
        return null;
    }

    const seconds = (new Date(endIso).getTime() - new Date(startIso).getTime()) / 1000;

    return Number.isFinite(seconds) && seconds >= 0 ? Math.round(seconds) : null;
}

const dayFormatters = new Map<string, Intl.DateTimeFormat>();

/** The calendar day of an instant in the given timezone, as YYYY-MM-DD. */
export function dayInTimezone(moment: Date, timezone: string): string {
    let formatter = dayFormatters.get(timezone);

    if (formatter === undefined) {
        try {
            formatter = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: timezone });
        } catch {
            formatter = new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'UTC' });
        }

        dayFormatters.set(timezone, formatter);
    }

    return formatter.format(moment);
}

/** Whole calendar days from one YYYY-MM-DD day to another; negative when the second is earlier. */
export function daysBetween(fromDay: string, toDay: string): number {
    return Math.round((Date.parse(`${toDay}T00:00:00Z`) - Date.parse(`${fromDay}T00:00:00Z`)) / 86_400_000);
}
