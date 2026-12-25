import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Copy, CopyCheck } from 'lucide-react';
import EmptyState from '@/components/EmptyState';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import ScoreTile from '@/components/ScoreTile';
import { StatusPill } from '@/components/StatusBadges';
import { buttonVariants } from '@/components/ui/button';
import type { DuplicateQueueItem, DuplicatesIndexPageProps } from '@/contracts/pages';

function CandidateRow({ item }: { item: DuplicateQueueItem }) {
    return (
        <li className="flex items-start gap-4 p-5 transition-colors hover:bg-surface-subtle/60 sm:gap-5">
            <ScoreTile score={item.score} size="sm" />
            <div className="flex min-w-0 flex-1 flex-col gap-4">
                <div className="grid gap-4 md:grid-cols-2 md:gap-6">
                    <div className="flex flex-col gap-0.5">
                        <p className="eyebrow">{item.left.sourceName}</p>
                        <p className="font-semibold text-foreground">{item.left.title}</p>
                        <p className="text-sm text-foreground-secondary">{item.left.employerName ?? 'Employer unknown'}</p>
                    </div>
                    <div className="flex flex-col gap-0.5">
                        <p className="eyebrow">{item.right.sourceName}</p>
                        <p className="font-semibold text-foreground">{item.right.title}</p>
                        <p className="text-sm text-foreground-secondary">{item.right.employerName ?? 'Employer unknown'}</p>
                    </div>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <span className="text-xs leading-5 text-muted-foreground">
                        {item.agencyCapped && 'Agency capped · '}
                        {item.ruleVersion} · <LocalTime value={item.createdAt} />
                    </span>
                    <Link
                        href={item.urls.compare}
                        aria-label={`Review pair: ${item.left.title} and ${item.right.title}`}
                        className={buttonVariants({ variant: 'outline', size: 'sm' })}
                    >
                        Review pair
                        <ArrowRight aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </li>
    );
}

export default function DuplicatesIndex({ openCount, items, pagination }: DuplicatesIndexPageProps) {
    return (
        <>
            <Head title="Duplicates" />
            <PageHeader
                title="Possible duplicates"
                icon={Copy}
                description="Pairs here stay separate until you confirm they are the same vacancy or mark them different."
                actions={
                    <StatusPill tone="neutral">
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
                <ul className="divide-y divide-border rounded-xl border border-border bg-card" aria-label="Duplicate candidates">
                    {items.map((item) => (
                        <CandidateRow key={item.id} item={item} />
                    ))}
                </ul>
            )}

            <Pagination label="Duplicate candidate pages" pagination={pagination} noun="candidates" nextLabel="Next" />
        </>
    );
}
