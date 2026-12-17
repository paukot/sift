import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type StatTone = 'default' | 'success' | 'warning' | 'danger' | 'info' | 'muted';

const toneClasses: Record<StatTone, string> = {
    default: 'border border-primary/25 bg-primary/12 text-primary',
    success: 'border border-success/25 bg-success/12 text-success',
    warning: 'border border-warning/25 bg-warning/12 text-warning',
    danger: 'border border-destructive/25 bg-destructive/12 text-destructive',
    info: 'border border-info/25 bg-info/12 text-info',
    muted: 'border border-border-subtle bg-muted text-muted-foreground',
};

type StatCardProps = {
    label: ReactNode;
    value: ReactNode;
    icon?: LucideIcon;
    tone?: StatTone;
    /** Makes the whole card a link. */
    href?: string;
    /** Extra screen-reader text read after the value, such as "of 12 sources". */
    srSuffix?: string;
    hint?: ReactNode;
};

/**
 * One figure in a description list: a label, a large number and an optional tinted icon. Render it inside a
 * `<dl>` grid; the label is the term and the value its description.
 */
export default function StatCard({ label, value, icon: Icon, tone = 'default', href, srSuffix, hint }: StatCardProps) {
    const body = (
        <>
            <div className="flex items-start justify-between gap-3">
                <dt className="text-sm font-medium text-muted-foreground">{label}</dt>
                {Icon !== undefined && (
                    <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-lg', toneClasses[tone])}>
                        <Icon className="size-4" aria-hidden="true" />
                    </span>
                )}
            </div>
            <dd className="mt-3 text-3xl font-semibold tracking-tight tabular-nums text-foreground">
                {value}
                {srSuffix !== undefined && <span className="sr-only"> {srSuffix}</span>}
            </dd>
            {hint !== undefined && <dd className="mt-1 text-xs leading-5 text-muted-foreground">{hint}</dd>}
        </>
    );

    const frame =
        'group relative flex flex-col rounded-xl border border-border bg-card p-5 shadow-xs transition-colors';

    if (href !== undefined) {
        return (
            <div className={cn(frame, 'hover:border-primary/45 hover:bg-card')}>
                {body}
                <Link
                    href={href}
                    className="absolute inset-0 rounded-xl outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    aria-label={typeof label === 'string' ? `Open ${label.toLowerCase()}` : undefined}
                />
            </div>
        );
    }

    return <div className={frame}>{body}</div>;
}
