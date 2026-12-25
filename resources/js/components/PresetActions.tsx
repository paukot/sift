import { router } from '@inertiajs/react';
import { Archive, Copy } from 'lucide-react';
import { useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import type { PresetActionUrls } from '@/contracts/pages';

export function PresetEnabledSwitch({ name, enabled, url }: { name: string; enabled: boolean; url: string }) {
    const id = useId();
    const [processing, setProcessing] = useState(false);

    return (
        <span className="inline-flex items-center gap-2.5">
            <Switch
                id={id}
                checked={enabled}
                disabled={processing}
                aria-label={`Match listings with ${name}`}
                onCheckedChange={(checked) =>
                    router.patch(
                        url,
                        { enabled: checked },
                        { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
                    )
                }
            />
            <Label htmlFor={id} className="cursor-pointer font-normal text-foreground-secondary">
                {enabled ? 'On' : 'Off'}
            </Label>
        </span>
    );
}

type PresetActionsProps = {
    name: string;
    urls: PresetActionUrls;
    archived: boolean;
    /** Icon-only buttons for a table row. */
    compact?: boolean;
};

/**
 * Duplicate and archive. Archiving asks first, because an archived preset cannot be switched back on; duplicating it
 * makes a working copy.
 */
export default function PresetActions({ name, urls, archived, compact = false }: PresetActionsProps) {
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);
    const track = { onStart: () => setProcessing(true), onFinish: () => setProcessing(false) };

    return (
        <>
            <Button
                type="button"
                variant={compact ? 'ghost' : 'outline'}
                size={compact ? 'icon-sm' : 'default'}
                disabled={processing}
                onClick={() => router.post(urls.duplicate, {}, track)}
                aria-label={compact ? `Duplicate ${name}` : undefined}
                title={compact ? 'Duplicate' : undefined}
            >
                <Copy aria-hidden="true" />
                {!compact && 'Duplicate'}
            </Button>
            {!archived && (
                <Button
                    type="button"
                    variant={compact ? 'ghost' : 'outline'}
                    size={compact ? 'icon-sm' : 'default'}
                    disabled={processing}
                    onClick={() => setConfirming(true)}
                    aria-label={compact ? `Archive ${name}` : undefined}
                    title={compact ? 'Archive' : undefined}
                >
                    <Archive aria-hidden="true" />
                    {!compact && 'Archive'}
                </Button>
            )}
            <ConfirmDialog
                open={confirming}
                title={`Archive ${name}?`}
                description="It stops matching and its matches leave the feed. Its history is kept and you can duplicate it later, but it cannot be switched back on."
                confirmLabel="Archive"
                processing={processing}
                onConfirm={() => router.delete(urls.archive, { ...track, onFinish: () => (setProcessing(false), setConfirming(false)) })}
                onCancel={() => setConfirming(false)}
            />
        </>
    );
}
