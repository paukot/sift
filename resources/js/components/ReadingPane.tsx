import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, MousePointerClick, Undo2 } from 'lucide-react';
import { useEffect, useRef } from 'react';
import AppliedMarker from '@/components/AppliedMarker';
import BlockCompanyControl from '@/components/BlockCompanyControl';
import EmptyState from '@/components/EmptyState';
import FeedQuickActions from '@/components/FeedQuickActions';
import SavedAnswers from '@/components/SavedAnswers';
import { WorkflowStatusBadge } from '@/components/StatusBadges';
import { AboutCompany, VacancyDescription, VacancyFacts, VacancySkills } from '@/components/VacancyDetails';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import type { FeedQuickMove, FeedRow, ReadingVacancy } from '@/contracts/pages';

/**
 * The selected vacancy beside the feed, to read and decide without leaving the list. `row` is its row in the list,
 * which is gone once a move has taken the vacancy out of the feed.
 */
export default function ReadingPane({
    reading,
    row,
    loading,
    busy,
    lastMove,
    onMove,
    onUndo,
}: {
    reading: ReadingVacancy | null;
    row: FeedRow | undefined;
    loading: boolean;
    busy: boolean;
    /** What the move that can be undone did, naming its job: by then the pane shows the next one. */
    lastMove: string | null;
    onMove: (row: FeedRow, status: FeedQuickMove) => void;
    onUndo: () => void;
}) {
    const { flash } = usePage().props;
    const pane = useRef<HTMLElement>(null);
    const openId = reading?.cluster.id;

    // The next vacancy starts at its title, not where the last one was left.
    useEffect(() => {
        pane.current?.scrollTo({ top: 0 });
    }, [openId]);

    return (
        <aside
            ref={pane}
            aria-label="Selected job"
            aria-busy={loading}
            tabIndex={0}
            className="side-rail hidden rounded-xl border border-border bg-card outline-none focus-visible:ring-2 focus-visible:ring-ring xl:block"
        >
            {loading ? (
                <div className="flex flex-col gap-5 p-6" role="status">
                    <span className="sr-only">Loading the job</span>
                    <Skeleton className="h-7 w-3/4" />
                    <Skeleton className="h-4 w-1/3" />
                    <Skeleton className="h-9 w-full" />
                    <Skeleton className="h-32 w-full" />
                    <Skeleton className="h-64 w-full" />
                </div>
            ) : reading === null ? (
                <EmptyState icon={MousePointerClick} title="Choose a job to read it here." />
            ) : (
                <>
                    <header className="sticky top-0 z-10 flex flex-col gap-2 border-b border-border bg-card px-6 pt-5 pb-3">
                        <div className="flex items-start justify-between gap-4">
                            <div className="flex min-w-0 flex-col gap-1">
                                <h2 className="text-xl leading-7 font-semibold break-words text-foreground">{reading.cluster.title}</h2>
                                <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                    {reading.cluster.employerName ?? 'Employer unknown'}
                                    {reading.workflow.status !== 'new' && <WorkflowStatusBadge status={reading.workflow.status} />}
                                </p>
                            </div>
                            <Link href={reading.urls.show} className="link inline-flex min-h-7 shrink-0 items-center gap-1 text-sm">
                                Full page
                                <ArrowUpRight className="size-4" aria-hidden="true" />
                            </Link>
                        </div>
                        {row !== undefined && (
                            <FeedQuickActions
                                item={row}
                                busy={busy}
                                onMove={(status) => onMove(row, status)}
                                trailing={
                                    row.employerId !== null ? (
                                        <BlockCompanyControl employerId={row.employerId} employerName={row.employerName} block={row.block} />
                                    ) : undefined
                                }
                            />
                        )}
                        {flash.undo !== null && flash.success !== null && (
                            <div className="flex items-center justify-between gap-3 text-sm text-foreground-secondary">
                                <span className="min-w-0 truncate">{lastMove ?? flash.success}</span>
                                <Button type="button" variant="outline" size="xs" disabled={busy} onClick={onUndo}>
                                    <Undo2 aria-hidden="true" />
                                    Undo
                                </Button>
                            </div>
                        )}
                    </header>
                    <div className="flex flex-col gap-7 px-6 py-6">
                        {row?.appliedToSibling != null && <AppliedMarker on={row.appliedToSibling} via={null} sibling />}
                        <VacancyFacts cluster={reading.cluster} members={reading.members} />
                        <VacancySkills skillFit={reading.skillFit} members={reading.members} level={3} />
                        <VacancyDescription members={reading.members} level={3} />
                        {reading.company !== null && reading.cluster.employerName !== null && (
                            <AboutCompany name={reading.cluster.employerName} company={reading.company} level={3} />
                        )}
                        <SavedAnswers level={3} />
                    </div>
                </>
            )}
        </aside>
    );
}
