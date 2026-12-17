import { Link } from '@inertiajs/react';
import { ArrowUp, ChevronLeft, ChevronRight } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type PaginationBarProps = {
    label: string;
    firstUrl?: string | null;
    previousUrl?: string | null;
    nextUrl?: string | null;
    preserveScroll?: boolean;
    firstLabel?: string;
    previousLabel?: string;
    nextLabel?: string;
    className?: string;
};

/**
 * Unified pagination controls for cursor-based ("Back to the top" + "Next") and page-based ("Previous" + "Next") lists.
 */
export default function PaginationBar({
    label,
    firstUrl = null,
    previousUrl = null,
    nextUrl = null,
    preserveScroll = false,
    firstLabel = 'Back to the top',
    previousLabel = 'Previous page',
    nextLabel = 'Next page',
    className,
}: PaginationBarProps) {
    if (firstUrl === null && previousUrl === null && nextUrl === null) {
        return null;
    }

    return (
        <nav aria-label={label} className={cn('flex flex-wrap items-center justify-between gap-3 pt-1', className)}>
            <div className="flex items-center gap-2">
                {firstUrl !== null && (
                    <Link href={firstUrl} preserveScroll={preserveScroll} className={buttonVariants({ variant: 'outline' })}>
                        <ArrowUp aria-hidden="true" />
                        {firstLabel}
                    </Link>
                )}
                {previousUrl !== null && (
                    <Link href={previousUrl} preserveScroll={preserveScroll} className={buttonVariants({ variant: 'outline' })}>
                        <ChevronLeft aria-hidden="true" />
                        {previousLabel}
                    </Link>
                )}
            </div>
            <div>
                {nextUrl !== null && (
                    <Link href={nextUrl} preserveScroll={preserveScroll} className={buttonVariants({ variant: 'outline' })}>
                        {nextLabel}
                        <ChevronRight aria-hidden="true" />
                    </Link>
                )}
            </div>
        </nav>
    );
}
