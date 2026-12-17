import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type SectionHeaderProps = {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    id?: string;
    className?: string;
};

/**
 * Uniform section heading bar (h2 + optional subtitle + right-aligned actions).
 */
export default function SectionHeader({ title, description, actions, id, className }: SectionHeaderProps) {
    return (
        <div className={cn('flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between', className)}>
            <div className="flex min-w-0 flex-col gap-1">
                <h2 id={id} className="text-lg font-semibold tracking-tight leading-snug text-foreground">
                    {title}
                </h2>
                {description !== undefined && (
                    <p className="max-w-3xl text-sm leading-6 text-muted-foreground">{description}</p>
                )}
            </div>
            {actions !== undefined && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}
