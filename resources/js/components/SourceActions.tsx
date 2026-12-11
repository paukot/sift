import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import type { SourceRow } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary } from '@/lib/ui';

type SourceActionsProps = {
    source: SourceRow;
};

/**
 * The kill switch and the manual run for one source. Disabling needs a confirmation. A button that the policy forbids
 * is disabled and the reason stays visible next to it, so the page explains itself without a tooltip.
 */
export default function SourceActions({ source }: SourceActionsProps) {
    const [confirmingDisable, setConfirmingDisable] = useState(false);
    const [processing, setProcessing] = useState(false);
    const reasonId = useId();

    const blockedReason = source.enabled ? source.run.reason : (source.enable.reason ?? source.run.reason);
    const toggleDisabled = processing || (!source.enabled && !source.enable.allowed);

    const setEnabled = (enabled: boolean): void => {
        router.patch(
            source.urls.enabled,
            { enabled },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setConfirmingDisable(false);
                },
            },
        );
    };

    const runNow = (): void => {
        router.post(
            source.urls.run,
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div className="flex flex-col items-start gap-2">
            <div className="flex flex-wrap gap-2">
                {source.enabled ? (
                    <button
                        type="button"
                        onClick={() => setConfirmingDisable(true)}
                        disabled={processing}
                        aria-label={`Disable ${source.name}`}
                        className={buttonSecondary}
                    >
                        Disable
                    </button>
                ) : (
                    <button
                        type="button"
                        onClick={() => setEnabled(true)}
                        disabled={toggleDisabled}
                        aria-label={`Enable ${source.name}`}
                        aria-describedby={source.enable.allowed ? undefined : reasonId}
                        className={buttonSecondary}
                    >
                        Enable
                    </button>
                )}
                <button
                    type="button"
                    onClick={runNow}
                    disabled={processing || !source.run.allowed}
                    aria-label={`Run ${source.name} now`}
                    aria-describedby={source.run.allowed ? undefined : reasonId}
                    className={buttonPrimary}
                >
                    Run now
                </button>
            </div>

            {blockedReason !== null && (
                <p id={reasonId} className="max-w-xs text-xs text-slate-700">
                    {blockedReason}
                </p>
            )}

            <ConfirmDialog
                open={confirmingDisable}
                title={`Disable ${source.name}?`}
                description="Queued and future polls will not contact this source until you enable it again. Runs already in progress finish on their own."
                confirmLabel="Disable source"
                processing={processing}
                onConfirm={() => setEnabled(false)}
                onCancel={() => setConfirmingDisable(false)}
            />
        </div>
    );
}
