import { Link } from '@inertiajs/react';
import StatCard, { StatGrid } from '@/components/StatCard';
import type { MySearch } from '@/contracts/pages';

const panelClasses = 'flex flex-col gap-3 rounded-xl border border-border bg-card p-5 shadow-xs';

/**
 * Follow-ups, applications under way and new matches, the user's own part of the dashboard.
 */
export default function MySearchSection({ search }: { search: MySearch }) {
    const { followUps, stages, newMatches } = search;

    return (
        <div className="flex flex-col gap-4">
            <StatGrid className="grid-cols-1 sm:grid-cols-3">
                {stages.map((stage) => (
                    <StatCard key={stage.stage} label={stage.label} value={stage.count} href={stage.url} tone={stage.count > 0 ? 'info' : 'muted'} />
                ))}
            </StatGrid>

            <div className="grid gap-4 lg:grid-cols-2">
                <div className={panelClasses}>
                    <h3 className="text-base font-semibold text-foreground">Follow-ups</h3>
                    {followUps.length === 0 ? (
                        <p className="text-sm leading-6 text-muted-foreground">Nothing is due in the next seven days.</p>
                    ) : (
                        <ul className="flex flex-col divide-y divide-border-subtle">
                            {followUps.map((followUp) => (
                                <li key={`${followUp.url}-${followUp.title}-${followUp.dueOn}`} className="py-3 text-sm leading-6 first:pt-1 last:pb-1">
                                    <Link href={followUp.url} className="link font-medium">
                                        {followUp.title}
                                    </Link>
                                    <span className="text-muted-foreground"> · {followUp.company ?? 'Employer unknown'}</span>
                                    <div className="mt-0.5 text-xs leading-5">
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
                    <h3 className="text-base font-semibold text-foreground">New matches since your last visit</h3>
                    {!newMatches.hasVisited ? (
                        <p className="text-sm leading-6 text-muted-foreground">Open your feed once; from then on new matches are counted here.</p>
                    ) : newMatches.count === 0 ? (
                        <p className="text-sm leading-6 text-muted-foreground">Nothing new.</p>
                    ) : (
                        <>
                            <p className="text-sm">
                                <Link href={newMatches.url} className="link">
                                    {newMatches.count} new {newMatches.count === 1 ? 'vacancy' : 'vacancies'}
                                </Link>
                            </p>
                            <ul className="flex flex-col divide-y divide-border-subtle">
                                {newMatches.best.map((match) => (
                                    <li key={match.url} className="flex items-baseline gap-3 py-3 text-sm leading-6 first:pt-1 last:pb-1">
                                        <span className="w-9 shrink-0 text-right font-semibold tabular-nums text-primary">
                                            <span className="sr-only">Score </span>
                                            {match.score}
                                        </span>
                                        <span className="min-w-0">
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
