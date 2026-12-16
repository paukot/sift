import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type DataTableProps = {
    /** Names the scrollable region for screen readers, such as "Sources table, scrollable". */
    label: string;
    /** The table's caption. Shown above the rows in muted text. */
    caption?: ReactNode;
    children: ReactNode;
    className?: string;
};

/**
 * A card that holds a semantic table and scrolls sideways on narrow screens. The region is focusable so keyboard
 * users can scroll it. The .data-table class in app.css styles the header cells, rows and cells.
 */
export default function DataTable({ label, caption, children, className }: DataTableProps) {
    return (
        <div
            role="region"
            aria-label={label}
            tabIndex={0}
            className={cn(
                'relative overflow-x-auto rounded-xl bg-card ring-1 ring-foreground/10 outline-none focus-visible:ring-2 focus-visible:ring-ring',
                className,
            )}
        >
            <table className="data-table">
                {caption !== undefined && <caption>{caption}</caption>}
                {children}
            </table>
        </div>
    );
}
