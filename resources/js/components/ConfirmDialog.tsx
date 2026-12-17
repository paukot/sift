import { LoaderCircle, TriangleAlert } from 'lucide-react';
import { useRef } from 'react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type ConfirmDialogProps = {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    /** Danger for something that destroys or disables; primary for a deliberate, reversible change. */
    confirmTone?: 'danger' | 'primary';
    processing: boolean;
    onConfirm: () => void;
    onCancel: () => void;
};

/**
 * A modal confirmation. It traps focus, closes on Escape and returns focus to the button that opened it. Radix puts
 * focus on Cancel when it opens, so a stray Enter never confirms. Confirming does not close it: the caller closes it when the request ends.
 */
export default function ConfirmDialog({
    open,
    title,
    description,
    confirmLabel,
    confirmTone = 'danger',
    processing,
    onConfirm,
    onCancel,
}: ConfirmDialogProps) {
    /*
     * Radix returns focus to its own Trigger on close. This dialog is opened from outside without one, so it would drop
     * focus on the body. The opener is noted before Radix moves focus to Cancel, and focused again on close.
     */
    const opener = useRef<HTMLElement | null>(null);

    return (
        <AlertDialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onCancel();
                }
            }}
        >
            <AlertDialogContent
                onOpenAutoFocus={() => {
                    opener.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    opener.current?.focus();
                }}
            >
                <AlertDialogHeader>
                    <span
                        className={cn(
                            'mb-1 flex size-10 items-center justify-center rounded-full ring-1 ring-inset',
                            confirmTone === 'danger'
                                ? 'bg-destructive/12 text-destructive ring-destructive/25'
                                : 'bg-primary/12 text-primary ring-primary/25',
                        )}
                        aria-hidden="true"
                    >
                        <TriangleAlert className="size-5" />
                    </span>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>{description}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button
                        type="button"
                        onClick={onConfirm}
                        disabled={processing}
                        variant={confirmTone === 'danger' ? 'destructive' : 'default'}
                    >
                        {processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                        {processing ? 'Working…' : confirmLabel}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
