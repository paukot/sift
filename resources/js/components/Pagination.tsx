import { Link, router } from '@inertiajs/react';
import { ArrowUp, ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react';
import { useId } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { Pagination as PaginationData } from '@/contracts/pages';
import { cn } from '@/lib/utils';

type PaginationProps = {
    /** What the controls are called for assistive technology, such as "Listings pages". */
    label: string;
    pagination: PaginationData;
    /** What the rows are, for the count of a list that has no total: "runs", "records". */
    noun?: string;
    preserveScroll?: boolean;
    /** The wording of a cursor list, whose first link leads back to where the list starts. */
    firstLabel?: string;
    previousLabel?: string;
    nextLabel?: string;
    className?: string;
};

const iconButton = buttonVariants({ variant: 'outline', size: 'icon-sm' });
const pageButton = (current: boolean) => cn(buttonVariants({ variant: 'outline', size: 'sm' }), 'num min-w-8 px-2 font-medium', current && 'border-primary bg-surface-subtle');

/**
 * The paging of every list: a range ("Showing 26–50 of 312") or a count, the page links, and the rows-per-page choice.
 * A numbered list gets first, previous, page, next and last links with a gap where pages are left out; a list read
 * from a cursor gets the links the server offers, in the words of the page.
 */
export default function Pagination({
    label,
    pagination,
    noun = 'rows',
    preserveScroll = false,
    firstLabel = 'Back to the top',
    previousLabel = 'Previous page',
    nextLabel = 'Next page',
    className,
}: PaginationProps) {
    const selectId = useId();
    const { count, total, from, to, links, firstUrl, previousUrl, nextUrl, lastUrl, perPage, sizes } = pagination;
    const numbered = total !== null;
    const smallest = sizes[0]?.value ?? 0;

    if (count === 0 && previousUrl === null && firstUrl === null) {
        return null;
    }

    // A list that fits the smallest page has nothing to page through or to resize.
    if (numbered && total <= smallest && previousUrl === null && nextUrl === null) {
        return null;
    }

    const change = (value: string) => {
        const choice = sizes.find((size) => String(size.value) === value);

        if (choice !== undefined) {
            router.get(choice.url, {}, { preserveScroll });
        }
    };

    return (
        <nav aria-label={label} className={cn('flex flex-wrap items-center justify-between gap-x-6 gap-y-3 pt-1', className)}>
            <p className="text-sm text-muted-foreground" aria-live="polite">
                {numbered ? (
                    <>
                        Showing{' '}
                        <span className="num font-medium text-foreground">
                            {from}–{to}
                        </span>{' '}
                        of <span className="num font-medium text-foreground">{total}</span>
                    </>
                ) : (
                    <>
                        <span className="num font-medium text-foreground">{count}</span> {count === 1 ? noun.replace(/s$/, '') : noun} on this page
                    </>
                )}
            </p>

            <div className="flex flex-wrap items-center gap-1.5">
                {numbered ? (
                    <>
                        <PageLink href={firstUrl} className={iconButton} preserveScroll={preserveScroll} label="First page">
                            <ChevronsLeft aria-hidden="true" />
                        </PageLink>
                        <PageLink href={previousUrl} className={iconButton} preserveScroll={preserveScroll} label="Previous page" rel="prev">
                            <ChevronLeft aria-hidden="true" />
                        </PageLink>
                        {links.map((link, index) =>
                            link.type === 'gap' ? (
                                <span key={`gap-${index}`} aria-hidden="true" className="px-1 text-sm text-muted-foreground">
                                    …
                                </span>
                            ) : (
                                <Link
                                    key={link.page}
                                    href={link.url}
                                    preserveScroll={preserveScroll}
                                    className={pageButton(link.current)}
                                    aria-current={link.current ? 'page' : undefined}
                                    aria-label={`Page ${link.page}`}
                                >
                                    {link.page}
                                </Link>
                            ),
                        )}
                        <PageLink href={nextUrl} className={iconButton} preserveScroll={preserveScroll} label="Next page" rel="next">
                            <ChevronRight aria-hidden="true" />
                        </PageLink>
                        <PageLink href={lastUrl} className={iconButton} preserveScroll={preserveScroll} label="Last page">
                            <ChevronsRight aria-hidden="true" />
                        </PageLink>
                    </>
                ) : (
                    <>
                        {firstUrl !== null && (
                            <Link href={firstUrl} preserveScroll={preserveScroll} className={buttonVariants({ variant: 'outline', size: 'sm' })}>
                                <ArrowUp aria-hidden="true" />
                                {firstLabel}
                            </Link>
                        )}
                        {previousUrl !== null && (
                            <Link href={previousUrl} preserveScroll={preserveScroll} className={buttonVariants({ variant: 'outline', size: 'sm' })} rel="prev">
                                <ChevronLeft aria-hidden="true" />
                                {previousLabel}
                            </Link>
                        )}
                        {nextUrl !== null && (
                            <Link href={nextUrl} preserveScroll={preserveScroll} className={buttonVariants({ variant: 'outline', size: 'sm' })} rel="next">
                                {nextLabel}
                                <ChevronRight aria-hidden="true" />
                            </Link>
                        )}
                    </>
                )}
            </div>

            <div className="flex items-center gap-2 text-sm text-muted-foreground">
                <label htmlFor={selectId}>Rows per page</label>
                <NativeSelect id={selectId} size="sm" value={String(perPage)} onChange={(event) => change(event.target.value)}>
                    {sizes.map((size) => (
                        <NativeSelectOption key={size.value} value={String(size.value)}>
                            {size.value}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </div>
        </nav>
    );
}

/** A page link that is there only when the page is; otherwise a disabled stand-in keeps the row from shifting. */
function PageLink({
    href,
    label,
    className,
    preserveScroll,
    rel,
    children,
}: {
    href: string | null;
    label: string;
    className: string;
    preserveScroll: boolean;
    rel?: string;
    children: React.ReactNode;
}) {
    if (href === null) {
        return (
            <span aria-hidden="true" className={cn(className, 'pointer-events-none opacity-40')}>
                {children}
            </span>
        );
    }

    return (
        <Link href={href} preserveScroll={preserveScroll} className={className} aria-label={label} rel={rel}>
            {children}
        </Link>
    );
}
