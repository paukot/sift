import { router, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type { SortState } from '@/contracts/pages';
import { cn } from '@/lib/utils';

type SortableHeaderProps = {
    /** The value of the `sort` query parameter for this column. */
    column: string;
    label: string;
    /** The order the server applied. */
    sort: SortState;
};

/**
 * A column heading that orders the table on the server: ascending first, then descending. Every other query parameter
 * of the address is kept and paging starts again from the first page.
 */
export default function SortableHeader({ column, label, sort }: SortableHeaderProps) {
    const { url } = usePage();
    const active = sort.key === column;
    const ascending = active && sort.direction === 'asc';
    const Icon = !active ? ArrowUpDown : ascending ? ArrowUp : ArrowDown;

    const apply = () => {
        const target = new URL(url, window.location.origin);
        target.searchParams.set('sort', column);
        target.searchParams.set('dir', ascending ? 'desc' : 'asc');
        target.searchParams.delete('page');

        router.get(`${target.pathname}${target.search}`, {}, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <th scope="col" aria-sort={!active ? undefined : ascending ? 'ascending' : 'descending'}>
            <button
                type="button"
                onClick={apply}
                className={cn(
                    'inline-flex cursor-pointer items-center gap-1 rounded-sm [letter-spacing:inherit] [text-transform:inherit] transition-colors hover:text-foreground',
                    active && 'text-foreground',
                )}
            >
                {label}
                <Icon className={cn('size-3.5', !active && 'opacity-40')} aria-hidden="true" />
            </button>
        </th>
    );
}
