import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export type SegmentedNavItem = {
    label: string;
    href: string;
    active: boolean;
};

/**
 * Link-based tabs: ink text and a green underline mark the current one.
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
                'flex max-w-full gap-6 overflow-x-auto border-b border-border [scrollbar-width:none]',
                className,
            )}
        >
            {items.map((item) => (
                <Link
                    key={item.href}
                    href={item.href}
                    aria-current={item.active ? 'page' : undefined}
                    className={cn(
                        '-outline-offset-2 border-b-2 pt-1 pb-2.5 text-sm font-medium whitespace-nowrap transition-colors',
                        item.active
                            ? 'border-primary text-foreground'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                >
                    {item.label}
                </Link>
            ))}
        </nav>
    );
}
