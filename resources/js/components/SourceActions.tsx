import { router } from '@inertiajs/react';
import { LoaderCircle, Play, Power } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import LocalTime from '@/components/LocalTime';
import type { SourceRow } from '@/contracts/pages';
import { Button } from '@/components/ui/button';

type SourceActionsProps = {
    source: SourceRow;
    /** Draws "Run now" as the page's main action; in a table of sources it stays quiet. */
    prominent?: boolean;
};

/** Whether the given instant is still ahead, turning false by itself when it passes. */
function useIsAhead(instant: string | null): boolean {
    const [now, setNow] = useState(() => Date.now());
    const at = instant === null ? 0 : Date.parse(instant);

    useEffect(() => {
        if (at <= Date.now()) {
            return;
        }

        const timer = window.setTimeout(() => setNow(Date.now()), at - Date.now() + 500);

        return () => window.clearTimeout(timer);
    }, [at]);

    return at > now;
}

/**
 * The kill switch and the manual run for one source. Disabling needs a confirmation. A button that the policy forbids
 * is disabled and the reason stays visible next to it, so the page explains itself without a tooltip. The manual run
 * works outside the polling window too, and pauses for a while after each use.
 */
export default function SourceActions({ source, prominent = false }: SourceActionsProps) {
    const [confirmingDisable, setConfirmingDisable] = useState(false);
    const [processing, setProcessing] = useState(false);
    const reasonId = useId();

    const blockedReason = source.enabled ? source.run.reason : (source.enable.reason ?? source.run.reason);
    const toggleDisabled = processing || (!source.enabled && !source.enable.allowed);
    const coolingDown = useIsAhead(source.run.availableAt);
    const windowClosed = source.pollingWindow !== null && !source.pollingWindow.open;
    const runNote = !source.run.allowed
        ? null
        : coolingDown
          ? 'cooldown'
          : windowClosed
            ? 'outside-window'
            : null;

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
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setConfirmingDisable(true)}
                        disabled={processing}
                        aria-label={`Disable ${source.name}`}
                    >
                        <Power aria-hidden="true" />
                        Disable
                    </Button>
                ) : (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setEnabled(true)}
                        disabled={toggleDisabled}
                        aria-label={`Enable ${source.name}`}
                        aria-describedby={source.enable.allowed ? undefined : reasonId}
                    >
                        <Power aria-hidden="true" />
                        Enable
                    </Button>
                )}
                <Button
                    type="button"
                    size="sm"
                    variant={prominent ? 'default' : 'outline'}
                    onClick={runNow}
                    disabled={processing || !source.run.allowed || coolingDown}
                    aria-label={`Run ${source.name} now`}
                    aria-describedby={source.run.allowed && runNote === null ? undefined : reasonId}
                >
                    {processing ? (
                        <LoaderCircle className="animate-spin" aria-hidden="true" />
                    ) : (
                        <Play aria-hidden="true" />
                    )}
                    Run now
                </Button>
            </div>

            {blockedReason !== null && (
                <p id={reasonId} className="max-w-xs text-xs leading-5 text-muted-foreground">
                    {blockedReason}
                </p>
            )}
            {blockedReason === null && runNote === 'cooldown' && (
                <p id={reasonId} className="max-w-xs text-xs leading-5 text-muted-foreground">
                    Run now is available again at <LocalTime value={source.run.availableAt} empty="soon" />.
                </p>
            )}
            {blockedReason === null && runNote === 'outside-window' && (
                <p id={reasonId} className="max-w-xs text-xs leading-5 text-muted-foreground">
                    Outside polling hours. Run now still works; scheduled polls wait.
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
