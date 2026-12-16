import { Inbox, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type EmptyStateProps = {
    title?: ReactNode;
    children?: ReactNode;
    icon?: LucideIcon;
    action?: ReactNode;
    className?: string;
};

/**
 * What a list shows when it has nothing in it: an icon, a short line and an optional next step.
 */
export default function EmptyState({ title, children, icon: Icon = Inbox, action, className }: EmptyStateProps) {
    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed bg-card/40 px-6 py-10 text-center',
                className,
            )}
        >
            <span className="flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Icon className="size-5" aria-hidden="true" />
            </span>
            {title !== undefined && <p className="text-sm font-medium text-foreground">{title}</p>}
            {children !== undefined && <div className="max-w-md text-sm text-muted-foreground">{children}</div>}
            {action}
        </div>
    );
}
