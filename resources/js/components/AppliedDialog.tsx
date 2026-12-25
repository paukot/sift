import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import type { FormEvent } from 'react';
import ApplicationFields from '@/components/ApplicationFields';
import { useDefaultCv } from '@/components/CvSelect';
import FieldError from '@/components/FieldError';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { FeedRow } from '@/contracts/pages';

/**
 * Records when, through which board and with which CV the user applied to a feed row. Mount it to open it; `onClose` runs after it is
 * cancelled or saved, and `onApplied` only after it is saved.
 */
export default function AppliedDialog({
    item,
    today,
    onClose,
    onApplied,
}: {
    item: FeedRow;
    today: string;
    onClose: () => void;
    onApplied: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        status: 'applied',
        applied_on: today,
        applied_listing_id: item.boards.some((board) => board.listingId === item.representativeListingId) ? item.representativeListingId : '',
        cv_id: useDefaultCv(),
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(item.urls.status, {
            preserveScroll: true,
            onSuccess: () => {
                onClose();
                onApplied();
            },
        });
    };

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            {/* The feed decides where focus goes: back to the control on cancel, to a row after saving. */}
            <DialogContent onCloseAutoFocus={(event) => event.preventDefault()}>
                <DialogHeader>
                    <DialogTitle>Record your application</DialogTitle>
                    <DialogDescription>{item.title}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-4">
                    <ApplicationFields
                        appliedOn={data.applied_on}
                        listingId={data.applied_listing_id}
                        cvId={data.cv_id}
                        sources={item.boards}
                        errors={errors}
                        max={today}
                        onAppliedOnChange={(value) => setData('applied_on', value)}
                        onListingChange={(value) => setData('applied_listing_id', value)}
                        onCvChange={(value) => setData('cv_id', value)}
                    />
                    <FieldError message={errors.status} />
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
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
