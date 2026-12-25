import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Compact non-interactive chip for technologies, skills, and tags displayed inside vacancy cards and detail views.
 */
export default function TechChip({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-sm bg-surface-subtle px-2 py-0.5 font-mono text-[13px] leading-[18px] text-foreground',
                className,
            )}
        >
            {children}
        </span>
    );
}
