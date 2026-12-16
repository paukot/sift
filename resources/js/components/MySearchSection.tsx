import { Link } from '@inertiajs/react';
import StatCard from '@/components/StatCard';
import type { MySearch } from '@/contracts/pages';

const panelClasses = 'flex flex-col gap-2 rounded-xl bg-card p-4 ring-1 ring-foreground/10';

/**
 * Follow-ups, applications under way and new matches, the user's own part of the dashboard.
 */
export default function MySearchSection({ search }: { search: MySearch }) {
    const { followUps, stages, newMatches } = search;

    return (
        <div className="flex flex-col gap-3">
            <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                {stages.map((stage) => (
                    <StatCard key={stage.stage} label={stage.label} value={stage.count} href={stage.url} tone={stage.count > 0 ? 'info' : 'muted'} />
                ))}
            </dl>

            <div className="grid gap-3 lg:grid-cols-2">
                <div className={panelClasses}>
                    <h3 className="text-sm font-semibold">Follow-ups</h3>
                    {followUps.length === 0 ? (
                        <p className="text-sm text-muted-foreground">Nothing is due in the next seven days.</p>
                    ) : (
                        <ul className="flex flex-col divide-y divide-border">
                            {followUps.map((followUp) => (
                                <li key={`${followUp.url}-${followUp.title}-${followUp.dueOn}`} className="py-2 text-sm">
                                    <Link href={followUp.url} className="link font-medium">
                                        {followUp.title}
                                    </Link>
                                    <span className="text-muted-foreground"> · {followUp.company ?? 'Employer unknown'}</span>
                                    <div className="text-xs">
                                        <span className={followUp.isOverdue ? 'font-medium text-destructive' : 'text-muted-foreground'}>
                                            {followUp.isOverdue ? 'Overdue since ' : 'Due '}
                                            {followUp.dueOn}
                                        </span>
                                        {followUp.nextAction !== null && <span className="text-muted-foreground"> · {followUp.nextAction}</span>}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>

                <div className={panelClasses}>
                    <h3 className="text-sm font-semibold">New matches since your last visit</h3>
                    {!newMatches.hasVisited ? (
                        <p className="text-sm text-muted-foreground">Open your feed once; from then on new matches are counted here.</p>
                    ) : newMatches.count === 0 ? (
                        <p className="text-sm text-muted-foreground">Nothing new.</p>
                    ) : (
                        <>
                            <p className="text-sm">
                                <Link href={newMatches.url} className="link">
                                    {newMatches.count} new {newMatches.count === 1 ? 'vacancy' : 'vacancies'}
                                </Link>
                            </p>
                            <ul className="flex flex-col divide-y divide-border">
                                {newMatches.best.map((match) => (
                                    <li key={match.url} className="flex items-baseline gap-3 py-2 text-sm">
                                        <span className="w-8 shrink-0 text-right font-semibold tabular-nums">
                                            <span className="sr-only">Score </span>
                                            {match.score}
                                        </span>
                                        <span>
                                            <Link href={match.url} className="link font-medium">
                                                {match.title}
                                            </Link>
                                            <span className="text-muted-foreground"> · {match.company ?? 'Employer unknown'}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}
