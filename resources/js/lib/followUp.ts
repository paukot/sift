import { daysBetween } from '@/lib/time';

/** The YYYY-MM-DD day a number of days after another. */
function addDays(day: string, days: number): string {
    return new Date(Date.parse(`${day}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10);
}

/**
 * The follow-up suggested while an application is typed in: the user's number of days after applying, or tomorrow when
 * that has passed. Empty when it is turned off or the application is past the Applied stage. The server uses the same
 * rule (App\Modules\Workflow\Domain\AutomaticFollowUp).
 */
export function suggestedFollowUp(application: { applied_on: string; status: string }, today: string, days: number | null): string {
    if (days === null || application.status !== 'applied' || !/^\d{4}-\d{2}-\d{2}$/.test(application.applied_on)) {
        return '';
    }

    const due = addDays(application.applied_on, days);

    return daysBetween(today, due) < 0 ? addDays(today, 1) : due;
}
