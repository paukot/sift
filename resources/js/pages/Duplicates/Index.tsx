import { Head, Link } from '@inertiajs/react';
import { ArrowRight, ArrowUp, ChevronRight, Copy, CopyCheck } from 'lucide-react';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { StatusPill } from '@/components/StatusBadges';
import type { DuplicateQueueItem, DuplicatesIndexPageProps } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

function CandidateRow({ item }: { item: DuplicateQueueItem }) {
    return (
        <li className="rounded-xl border bg-card p-5 transition-colors hover:border-primary/25">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-4">
                    <div className="flex w-14 shrink-0 flex-col items-center rounded-lg bg-primary/12 py-1.5 text-primary ring-1 ring-primary/25 ring-inset">
                        <span className="text-xl font-semibold leading-tight tabular-nums">{item.score}</span>
                        <span className="text-[10px] uppercase tracking-wide opacity-80">score</span>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2">
                        <div>
                            <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{item.left.sourceName}</p>
                            <p className="font-semibold text-foreground">{item.left.title}</p>
                            <p className="text-sm text-muted-foreground">{item.left.employerName ?? 'Employer unknown'}</p>
                        </div>
                        <div>
                            <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{item.right.sourceName}</p>
                            <p className="font-semibold text-foreground">{item.right.title}</p>
                            <p className="text-sm text-muted-foreground">{item.right.employerName ?? 'Employer unknown'}</p>
                        </div>
                    </div>
                </div>
                <div className="flex flex-col items-end gap-2">
                    <Link href={item.urls.compare} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        Review pair
                        <ArrowRight aria-hidden="true" />
                    </Link>
                    <span className="text-xs text-muted-foreground">
                        {item.agencyCapped && 'Agency capped · '}
                        {item.ruleVersion} · <LocalTime value={item.createdAt} />
                    </span>
                </div>
            </div>
        </li>
    );
}

export default function DuplicatesIndex({ openCount, items, paging }: DuplicatesIndexPageProps) {
    return (
        <>
            <Head title="Duplicates" />
            <PageHeader
                title="Possible duplicates"
                icon={Copy}
                description="Pairs here stay separate until you confirm they are the same vacancy or mark them different."
                actions={
                    <StatusPill tone={openCount > 0 ? 'primary' : 'neutral'}>
                        <span role="status">
                            {openCount} open {openCount === 1 ? 'candidate' : 'candidates'}
                        </span>
                    </StatusPill>
                }
            />

            {items.length === 0 ? (
                <EmptyState icon={CopyCheck} title="No open duplicate candidates to review.">
                    Cross-source pairs that look alike but not certain enough to merge on their own appear here for your decision.
                </EmptyState>
            ) : (
                <ul className="flex flex-col gap-3" aria-label="Duplicate candidates">
                    {items.map((item) => (
                        <CandidateRow key={item.id} item={item} />
                    ))}
                </ul>
            )}

            {(paging.firstUrl !== null || paging.nextUrl !== null) && (
                <nav aria-label="Duplicate candidate pages" className="mt-6 flex items-center justify-between gap-3">
                    {paging.firstUrl !== null ? (
                        <Link href={paging.firstUrl} className={`${buttonVariants({ variant: 'outline' })}`}>
                            <ArrowUp aria-hidden="true" />
                            Back to the top
                        </Link>
                    ) : (
                        <span />
                    )}
                    {paging.nextUrl !== null && (
                        <Link href={paging.nextUrl} className={`${buttonVariants({ variant: 'outline' })}`}>
                            Next
                            <ChevronRight aria-hidden="true" />
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
