import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';

/**
 * The quiet link back to the list a detail page was opened from.
 */
export default function BackLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link
            href={href}
            className="mb-4 inline-flex w-fit items-center gap-1.5 rounded-md text-sm text-muted-foreground transition-colors hover:text-foreground"
        >
            <ArrowLeft className="size-4" aria-hidden="true" />
            {children}
        </Link>
    );
}
