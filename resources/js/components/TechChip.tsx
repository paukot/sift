import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Compact non-interactive chip for technologies, skills, and tags displayed inside vacancy cards and detail views.
 */
export default function TechChip({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-md border border-border-subtle bg-muted/60 px-2 py-0.5 text-xs font-medium text-foreground-secondary',
                className,
            )}
        >
            {children}
        </span>
    );
}
