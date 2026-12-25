import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type StatTone = 'default' | 'success' | 'warning' | 'danger' | 'info' | 'muted';

const toneClasses: Record<StatTone, string> = {
    default: 'text-muted-foreground',
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-destructive',
    info: 'text-foreground-secondary',
    muted: 'text-muted-foreground',
};

/**
 * A description list of figures as one bordered grid with shared hairlines. Give it the column classes; its children
 * are <StatCard>s.
 */
export function StatGrid({ className, children }: { className?: string; children: ReactNode }) {
    return (
        <div className="overflow-hidden rounded-xl border border-border bg-card">
            {/* The cells draw their right and bottom edges; the overhang hides the outermost ones behind the frame. */}
            <dl className={cn('-mr-px -mb-px grid', className)}>{children}</dl>
        </div>
    );
}

type StatCardProps = {
    label: ReactNode;
    value: ReactNode;
    icon?: LucideIcon;
    tone?: StatTone;
    /** Makes the whole cell a link. */
    href?: string;
    /** Extra screen-reader text read after the value, such as "of 12 sources". */
    srSuffix?: string;
    hint?: ReactNode;
};

/**
 * One figure of a <StatGrid>: an eyebrow label with an optional toned glyph, a large mono number and a hint. The label
 * is the term and the value its description.
 */
export default function StatCard({ label, value, icon: Icon, tone = 'default', href, srSuffix, hint }: StatCardProps) {
    return (
        <div
            className={cn(
                'relative flex min-w-0 flex-col border-r border-b border-border p-4 sm:p-5',
                href !== undefined && 'transition-colors hover:bg-surface-subtle',
            )}
        >
            <dt className="flex items-start justify-between gap-2 text-xs leading-4 font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                <span className="min-w-0">{label}</span>
                {Icon !== undefined && <Icon className={cn('size-4 shrink-0', toneClasses[tone])} aria-hidden="true" />}
            </dt>
            <dd className={cn('num mt-3 text-3xl tracking-tight', tone === 'muted' ? 'text-muted-foreground' : 'text-foreground')}>
                {value}
                {srSuffix !== undefined && <span className="sr-only"> {srSuffix}</span>}
            </dd>
            {hint !== undefined && <dd className="mt-2 text-xs leading-5 text-muted-foreground">{hint}</dd>}
            {href !== undefined && (
                <Link
                    href={href}
                    className="absolute inset-0 border border-transparent outline-none hover:border-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                    aria-label={typeof label === 'string' ? `Open ${label.toLowerCase()}` : undefined}
                />
            )}
        </div>
    );
}
