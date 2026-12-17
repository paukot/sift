import { Inbox, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type EmptyStateProps = {
    title?: ReactNode;
    children?: ReactNode;
    icon?: LucideIcon;
    action?: ReactNode;
    compact?: boolean;
    className?: string;
};

/**
 * What a list shows when it has nothing in it: an icon, a short line and an optional next step.
 */
export default function EmptyState({ title, children, icon: Icon = Inbox, action, compact = false, className }: EmptyStateProps) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-surface-subtle/60 px-6 text-center',
                compact ? 'py-6' : 'py-12',
                className,
            )}
        >
            <span
                className={cn(
                    'flex items-center justify-center rounded-full border border-border-subtle bg-muted text-muted-foreground',
                    compact ? 'size-9' : 'size-11',
                )}
            >
                <Icon className={compact ? 'size-4' : 'size-5'} aria-hidden="true" />
            </span>
            {title !== undefined && <p className="text-sm font-semibold text-foreground">{title}</p>}
            {children !== undefined && <div className="max-w-md text-sm leading-6 text-muted-foreground">{children}</div>}
            {action}
        </div>
    );
}
