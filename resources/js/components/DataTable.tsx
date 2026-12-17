import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type DataTableProps = {
    /** Names the scrollable region for screen readers, such as "Sources table, scrollable". */
    label: string;
    /** The table's caption. Shown above the rows in muted text. */
    caption?: ReactNode;
    density?: 'default' | 'compact';
    /** Omit the outer card border/background when nesting inside an existing panel. */
    embedded?: boolean;
    children: ReactNode;
    className?: string;
};

/**
 * A card that holds a semantic table and scrolls sideways on narrow screens. The region is focusable so keyboard
 * users can scroll it. The .data-table class in app.css styles the header cells, rows and cells.
 */
export default function DataTable({
    label,
    caption,
    density = 'default',
    embedded = false,
    children,
    className,
}: DataTableProps) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            className={cn(
                'relative overflow-x-auto outline-none focus-visible:ring-2 focus-visible:ring-ring',
                embedded
                    ? 'rounded-lg border border-border-subtle bg-surface-subtle/50'
                    : 'rounded-xl border border-border bg-card shadow-xs',
                className,
            )}
        >
            <table className={cn('data-table', density === 'compact' && 'data-table-compact')}>
                {caption !== undefined && <caption>{caption}</caption>}
                {children}
            </table>
        </div>
    );
}
