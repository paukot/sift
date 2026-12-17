import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Copy, CopyCheck } from 'lucide-react';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import PaginationBar from '@/components/PaginationBar';
import ScoreTile from '@/components/ScoreTile';
import { StatusPill } from '@/components/StatusBadges';
import { buttonVariants } from '@/components/ui/button';
import type { DuplicateQueueItem, DuplicatesIndexPageProps } from '@/contracts/pages';

function CandidateRow({ item }: { item: DuplicateQueueItem }) {
    return (
        <li className="rounded-xl border border-border bg-card p-5 shadow-xs transition-colors hover:border-primary/40">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-4">
                    <ScoreTile score={item.score} size="sm" />
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="flex flex-col gap-0.5">
                            <p className="text-xs font-semibold tracking-wider uppercase text-muted-foreground">{item.left.sourceName}</p>
                            <p className="font-semibold text-foreground">{item.left.title}</p>
                            <p className="text-sm text-foreground-secondary">{item.left.employerName ?? 'Employer unknown'}</p>
                        </div>
                        <div className="flex flex-col gap-0.5">
                            <p className="text-xs font-semibold tracking-wider uppercase text-muted-foreground">{item.right.sourceName}</p>
                            <p className="font-semibold text-foreground">{item.right.title}</p>
                            <p className="text-sm text-foreground-secondary">{item.right.employerName ?? 'Employer unknown'}</p>
                        </div>
                    </div>
                </div>
                <div className="flex flex-col items-end gap-2">
                    <Link href={item.urls.compare} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                        Review pair
                        <ArrowRight aria-hidden="true" />
                    </Link>
                    <span className="text-xs leading-5 text-muted-foreground">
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

            <PaginationBar
                label="Duplicate candidate pages"
                firstUrl={paging.firstUrl}
                nextUrl={paging.nextUrl}
                nextLabel="Next"
            />
        </>
    );
}
