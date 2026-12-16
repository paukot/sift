import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type StatTone = 'default' | 'success' | 'warning' | 'danger' | 'info' | 'muted';

const toneClasses: Record<StatTone, string> = {
    default: 'bg-primary/10 text-primary ring-primary/20',
    success: 'bg-success/10 text-success ring-success/20',
    warning: 'bg-warning/10 text-warning ring-warning/20',
    danger: 'bg-destructive/10 text-destructive ring-destructive/20',
    info: 'bg-info/10 text-info ring-info/20',
    muted: 'bg-muted text-muted-foreground ring-border',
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
                    <span className={cn('flex size-8 shrink-0 items-center justify-center rounded-lg ring-1', toneClasses[tone])}>
                        <Icon className="size-4" aria-hidden="true" />
                    </span>
                )}
            </div>
            <dd className="mt-3 text-3xl font-semibold tracking-tight text-foreground">
                {value}
                {srSuffix !== undefined && <span className="sr-only"> {srSuffix}</span>}
            </dd>
            {hint !== undefined && <dd className="mt-1 text-xs text-muted-foreground">{hint}</dd>}
        </>
    );

    const frame =
        'group relative flex flex-col rounded-xl bg-card p-4 ring-1 ring-foreground/10 transition-colors';

    if (href !== undefined) {
        return (
            <div className={cn(frame, 'hover:bg-accent/40 hover:ring-primary/30')}>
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
