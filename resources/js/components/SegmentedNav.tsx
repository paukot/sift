import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type SegmentedNavItem = {
    label: string;
    href: string;
    active: boolean;
};

/**
 * Link-based segmented navigation bar matching the TabsList container styling.
 */
export default function SegmentedNav({
    label,
    items,
    className,
}: {
    label: string;
    items: SegmentedNavItem[];
    className?: string;
}) {
    return (
        <nav
            aria-label={label}
            className={cn(
                'inline-flex w-fit flex-wrap items-center gap-1 rounded-xl border border-border bg-surface-subtle p-1',
                className,
            )}
        >
            {items.map((item) => (
                <Link
                    key={item.href}
                    href={item.href}
                    aria-current={item.active ? 'page' : undefined}
                    className={cn(
                        'rounded-lg px-3.5 py-1.5 text-sm font-medium transition-colors',
                        item.active
                            ? 'border border-border-subtle bg-card text-foreground shadow-xs'
                            : 'border border-transparent text-muted-foreground hover:text-foreground',
                    )}
                >
                    {item.label}
                </Link>
            ))}
        </nav>
    );
}
