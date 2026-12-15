import { useEffect, useId, useRef } from 'react';
import { buttonDanger, buttonPrimary, buttonSecondary } from '@/lib/ui';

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
 * A modal confirmation built on the native dialog element, which traps focus, closes on Escape and returns focus to
 * the button that opened it. Focus starts on Cancel so a stray Enter never confirms.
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
    const dialogRef = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const descriptionId = useId();

    useEffect(() => {
        const dialog = dialogRef.current;

        if (dialog === null) {
            return;
        }

        if (open && !dialog.open) {
            dialog.showModal();
        }

        if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            aria-describedby={descriptionId}
            onClose={onCancel}
            className="m-auto w-full max-w-md rounded-lg border border-slate-300 bg-white p-6 shadow-xl backdrop:bg-slate-900/40"
        >
            <h2 id={titleId} className="text-lg font-semibold">
                {title}
            </h2>
            <p id={descriptionId} className="mt-2 text-sm text-slate-700">
                {description}
            </p>
            <div className="mt-6 flex justify-end gap-3">
                <button type="button" autoFocus onClick={onCancel} className={buttonSecondary}>
                    Cancel
                </button>
                <button type="button" onClick={onConfirm} disabled={processing} className={confirmTone === 'danger' ? buttonDanger : buttonPrimary}>
                    {processing ? 'Working...' : confirmLabel}
                </button>
            </div>
        </dialog>
    );
}
