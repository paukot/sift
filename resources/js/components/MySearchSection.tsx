import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { SectionLink } from '@/components/SectionHeader';
import StatCard, { StatGrid } from '@/components/StatCard';
import type { MySearch } from '@/contracts/pages';
import { cn } from '@/lib/utils';

const panelClasses = 'flex min-w-0 flex-col gap-3 p-5';

/**
 * What needs the user first (follow-ups and new matches), then the applications under way: the user's own part of the
 * dashboard.
 */
export default function MySearchSection({ search }: { search: MySearch }) {
    const { followUps, stages, newMatches } = search;

    return (
        <div className="flex flex-col gap-4">
            <div className="grid divide-border rounded-xl border border-border bg-card max-lg:divide-y lg:grid-cols-[2fr_3fr] lg:divide-x">
                <div className={panelClasses}>
                    <h3 className="text-base font-semibold text-foreground">Follow-ups</h3>
                    {followUps.length === 0 ? (
                        <p className="text-sm leading-6 text-muted-foreground">Nothing is due in the next seven days.</p>
                    ) : (
                        <ul className="flex flex-col divide-y divide-border-subtle">
                            {followUps.map((followUp) => (
                                <li key={`${followUp.url}-${followUp.title}-${followUp.dueOn}`} className="py-3 text-sm leading-6 first:pt-1 last:pb-1">
                                    <Link href={followUp.url} className="link-title">
                                        {followUp.title}
                                    </Link>
                                    <span className="text-muted-foreground"> · {followUp.company ?? 'Employer unknown'}</span>
                                    <div className="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs leading-5 text-muted-foreground">
                                        <span className={cn('inline-flex items-center gap-1.5', followUp.isOverdue && 'font-medium text-warning')}>
                                            {followUp.isOverdue && <TriangleAlert className="size-3.5 shrink-0" aria-hidden="true" />}
                                            <span>
                                                {followUp.isOverdue ? 'Overdue since ' : 'Due '}
                                                <span className="num">{followUp.dueOn}</span>
                                            </span>
                                        </span>
                                        {followUp.nextAction !== null && <span>· {followUp.nextAction}</span>}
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
                            <ul className="flex flex-col divide-y divide-border-subtle">
                                {newMatches.best.map((match) => (
                                    <li key={match.url} className="flex items-baseline gap-4 py-2.5 text-sm leading-6 first:pt-1">
                                        <span
                                            className={cn('num w-7 shrink-0 text-right font-medium', match.score >= 80 ? 'text-success' : 'text-foreground')}
                                        >
                                            <span className="sr-only">Score </span>
                                            {match.score}
                                        </span>
                                        <span className="min-w-0">
                                            <Link href={match.url} className="link-title">
                                                {match.title}
                                            </Link>
                                            <span className="text-muted-foreground"> · {match.company ?? 'Employer unknown'}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <SectionLink href={newMatches.url}>
                                <span className="num">{newMatches.count}</span> new {newMatches.count === 1 ? 'vacancy' : 'vacancies'}
                            </SectionLink>
                        </>
                    )}
                </div>
            </div>

            <StatGrid className="grid-cols-1 sm:grid-cols-3">
                {stages.map((stage) => (
                    <StatCard key={stage.stage} label={stage.label} value={stage.count} href={stage.url} tone={stage.count > 0 ? 'info' : 'muted'} />
                ))}
            </StatGrid>
        </div>
    );
}
