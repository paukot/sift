import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const columnClasses: Record<2 | 3 | 4, string> = {
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-2 lg:grid-cols-3',
    4: 'sm:grid-cols-2 lg:grid-cols-4',
};

/**
 * Responsive description list grid used on detail views to present structured facts consistently.
 */
export function FactList({
    columns = 3,
    className,
    children,
}: {
    columns?: 2 | 3 | 4;
    className?: string;
    children: ReactNode;
}) {
    return <dl className={cn('grid gap-x-6 gap-y-4 text-sm', columnClasses[columns], className)}>{children}</dl>;
}

/**
 * One key-value pair inside a <FactList>. Stacked by default; use layout="inline" for tight card summaries.
 */
export function FactItem({
    term,
    children,
    layout = 'stacked',
    mono = false,
    className,
}: {
    term: ReactNode;
    children: ReactNode;
    layout?: 'stacked' | 'inline';
    mono?: boolean;
    className?: string;
}) {
    if (layout === 'inline') {
        return (
            <div className={cn('flex flex-wrap items-baseline gap-x-2 gap-y-1', className)}>
                <dt className="text-xs font-medium text-muted-foreground">{term}:</dt>
                <dd className={cn('text-sm leading-6 text-foreground', mono && 'font-mono text-xs break-all')}>{children}</dd>
            </div>
        );
    }

    return (
        <div className={cn('flex flex-col gap-1', className)}>
            <dt className="text-xs font-medium text-muted-foreground">{term}</dt>
            <dd className={cn('text-sm leading-6 text-foreground', mono && 'font-mono text-xs break-all')}>{children}</dd>
        </div>
    );
}
