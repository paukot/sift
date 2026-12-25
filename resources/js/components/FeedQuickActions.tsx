import { ExternalLink } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import type { FeedQuickMove, FeedRow } from '@/contracts/pages';
import { cn } from '@/lib/utils';

const actions: { status: FeedQuickMove; label: string; name: (title: string) => string }[] = [
    { status: 'saved', label: 'Save', name: (title) => `Save ${title}` },
    { status: 'shortlisted', label: 'Shortlist', name: (title) => `Shortlist ${title}` },
    { status: 'applied', label: 'Applied', name: (title) => `Applied to ${title}` },
    { status: 'dismissed', label: 'Dismiss', name: (title) => `Dismiss ${title}` },
];

/**
 * The status moves a vacancy allows, and its link on the board, without opening it. Dismissing a job that is posted
 * several times dismisses every posting the row stands for, so the button says how many.
 */
export default function FeedQuickActions({
    item,
    busy,
    onMove,
    trailing,
    className,
}: {
    item: FeedRow;
    busy: boolean;
    onMove: (status: FeedQuickMove) => void;
    trailing?: ReactNode;
    className?: string;
}) {
    const postings = item.postings.length + 1;

    return (
        <div className={cn('-mx-3 flex flex-wrap items-center justify-between gap-1', className)}>
            <div className="flex flex-wrap items-center gap-1">
                {actions
                    .filter((action) => item.moves.includes(action.status))
                    .map((action) => {
                        const all = action.status === 'dismissed' && postings > 1;

                        return (
                            <Button
                                key={action.status}
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="text-foreground-secondary"
                                disabled={busy}
                                onClick={() => onMove(action.status)}
                                aria-label={all ? `Dismiss all ${postings} postings of ${item.title}` : action.name(item.title)}
                            >
                                {all ? `Dismiss all ${postings}` : action.label}
                            </Button>
                        );
                    })}
                {item.board !== null && (
                    <a
                        href={item.board.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={cn(buttonVariants({ variant: 'ghost', size: 'sm' }), 'text-foreground-secondary')}
                    >
                        <ExternalLink aria-hidden="true" />
                        Open on board
                        <span className="sr-only">
                            : {item.title} on {item.board.name} (opens in a new tab)
                        </span>
                    </a>
                )}
            </div>
            {trailing !== undefined && <div className="flex items-center">{trailing}</div>}
        </div>
    );
}
