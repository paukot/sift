import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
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
        <div className={cn('flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between sm:gap-6', className)}>
            <div className="flex min-w-0 flex-col gap-1">
                <h2 id={id} className="text-xl leading-7 font-semibold text-foreground">
                    {title}
                </h2>
                {description !== undefined && (
                    <p className="max-w-3xl text-sm leading-6 text-muted-foreground">{description}</p>
                )}
            </div>
            {actions !== undefined && <div className="flex shrink-0 flex-wrap items-center gap-x-5 gap-y-2">{actions}</div>}
        </div>
    );
}

/** The quiet green link from a section to the page that holds all of it. */
export function SectionLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link
            href={href}
            className="group/link inline-flex min-h-6 items-center gap-1.5 rounded-sm text-sm font-semibold text-ring underline-offset-4 hover:underline"
        >
            {children}
            <ArrowRight className="size-4 transition-transform group-hover/link:translate-x-0.5 motion-reduce:transition-none" aria-hidden="true" />
        </Link>
    );
}
