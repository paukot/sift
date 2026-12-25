import { useId } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';

const shortcuts: { keys: string[]; action: string }[] = [
    { keys: ['J'], action: 'Next job' },
    { keys: ['K'], action: 'Previous job' },
    { keys: ['S'], action: 'Save' },
    { keys: ['L'], action: 'Shortlist' },
    { keys: ['A'], action: 'Record your application' },
    { keys: ['X'], action: 'Dismiss' },
    { keys: ['Z'], action: 'Undo the last move' },
    { keys: ['O'], action: 'Open on the board' },
    { keys: ['Enter'], action: 'Open the full page' },
    { keys: ['?'], action: 'Show this list' },
];

/** The feed's shortcuts, and the switch that turns them off for people whose tools send single keys by accident. */
export default function ShortcutHelp({
    open,
    enabled,
    onOpenChange,
    onEnabledChange,
}: {
    open: boolean;
    enabled: boolean;
    onOpenChange: (open: boolean) => void;
    onEnabledChange: (enabled: boolean) => void;
}) {
    const switchId = useId();

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Keyboard shortcuts</DialogTitle>
                    <DialogDescription>After a move, the next job is selected. Shortcuts pause while you type.</DialogDescription>
                </DialogHeader>
                <dl className="grid gap-x-8 gap-y-2.5 text-sm sm:grid-cols-2">
                    {shortcuts.map(({ keys, action }) => (
                        <div key={action} className="flex items-center justify-between gap-4">
                            <dt className="text-foreground-secondary">{action}</dt>
                            <dd>
                                {keys.map((key) => (
                                    <kbd
                                        key={key}
                                        className="num inline-flex min-w-7 justify-center rounded-md border border-border bg-surface-subtle px-2 py-0.5 text-xs text-foreground"
                                    >
                                        {key}
                                    </kbd>
                                ))}
                            </dd>
                        </div>
                    ))}
                </dl>
                <div className="flex items-center justify-between gap-4 border-t border-border-subtle pt-4">
                    <Label htmlFor={switchId}>Use shortcuts in this browser</Label>
                    <Switch id={switchId} checked={enabled} onCheckedChange={onEnabledChange} />
                </div>
            </DialogContent>
        </Dialog>
    );
}
