import { router, useForm } from '@inertiajs/react';
import { ExternalLink, LoaderCircle } from 'lucide-react';
import { type FormEvent, type ReactNode, type RefObject, useRef, useState } from 'react';
import ApplicationFields from '@/components/ApplicationFields';
import FieldError from '@/components/FieldError';
import { Button, buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { FeedQuickMove, FeedRow } from '@/contracts/pages';
import { cn } from '@/lib/utils';

const actions: { status: FeedQuickMove; label: string; name: (title: string) => string }[] = [
    { status: 'saved', label: 'Save', name: (title) => `Save ${title}` },
    { status: 'shortlisted', label: 'Shortlist', name: (title) => `Shortlist ${title}` },
    { status: 'applied', label: 'Applied', name: (title) => `Applied to ${title}` },
    { status: 'dismissed', label: 'Dismiss', name: (title) => `Dismiss ${title}` },
];

function AppliedDialog({
    item,
    today,
    open,
    opener,
    onClose,
    onApplied,
}: {
    item: FeedRow;
    today: string;
    open: boolean;
    opener: RefObject<HTMLButtonElement | null>;
    onClose: () => void;
    onApplied: () => void;
}) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        status: 'applied',
        applied_on: today,
        applied_listing_id: item.boards.some((board) => board.listingId === item.representativeListingId) ? item.representativeListingId : '',
    });

    const close = () => {
        clearErrors();
        onClose();
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(item.urls.status, {
            preserveScroll: true,
            onSuccess: () => {
                close();
                onApplied();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !next && close()}>
            {/* Cancelling returns to the button. After saving it is gone, and the feed focuses the card. */}
            <DialogContent
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    opener.current?.focus();
                }}
            >
                <DialogHeader>
                    <DialogTitle>Record your application</DialogTitle>
                    <DialogDescription>{item.title}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <ApplicationFields
                        appliedOn={data.applied_on}
                        listingId={data.applied_listing_id}
                        sources={item.boards}
                        errors={errors}
                        max={today}
                        onAppliedOnChange={(value) => setData('applied_on', value)}
                        onListingChange={(value) => setData('applied_listing_id', value)}
                    />
                    <FieldError message={errors.status} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                            Mark as applied
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * The status moves a vacancy allows, and its link on the board, without opening it. `onDone` is told after a move, so
 * the feed can put focus back on the card: the button that was pressed may be gone by then.
 */
export default function FeedQuickActions({
    item,
    today,
    bulkUrl,
    onDone,
    trailing,
}: {
    item: FeedRow;
    today: string;
    /** Dismissing a job that is posted several times dismisses every posting the row stands for. */
    bulkUrl: string;
    onDone: () => void;
    trailing?: ReactNode;
}) {
    const [applying, setApplying] = useState(false);
    const [busy, setBusy] = useState(false);
    const appliedButton = useRef<HTMLButtonElement>(null);

    const move = (status: FeedQuickMove) => {
        if (status === 'applied') {
            setApplying(true);

            return;
        }

        const wholeJob = status === 'dismissed' && item.postings.length > 0;

        router.post(
            wholeJob ? bulkUrl : item.urls.status,
            wholeJob ? { action: 'dismiss', clusters: [item.clusterId, ...item.postings.map((posting) => posting.clusterId)] } : { status },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onDone,
            },
        );
    };

    return (
        <div className="-mx-3 flex flex-wrap items-center justify-between gap-1">
            <div className="flex flex-wrap items-center gap-1">
                {actions
                    .filter((action) => item.moves.includes(action.status))
                    .map((action) => (
                        <Button
                            key={action.status}
                            ref={action.status === 'applied' ? appliedButton : undefined}
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-foreground-secondary"
                            disabled={busy}
                            onClick={() => move(action.status)}
                            aria-label={
                                action.status === 'dismissed' && item.postings.length > 0
                                    ? `Dismiss all ${item.postings.length + 1} postings of ${item.title}`
                                    : action.name(item.title)
                            }
                        >
                            {action.status === 'dismissed' && item.postings.length > 0
                                ? `Dismiss all ${item.postings.length + 1}`
                                : action.label}
                        </Button>
                    ))}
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
            {item.moves.includes('applied') && (
                <AppliedDialog
                    item={item}
                    today={today}
                    open={applying}
                    opener={appliedButton}
                    onClose={() => setApplying(false)}
                    onApplied={onDone}
                />
            )}
        </div>
    );
}
