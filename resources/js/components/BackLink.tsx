import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';

/**
 * The quiet link back to the list a detail page was opened from.
 */
export default function BackLink({ href, children, className }: { href: string; children: ReactNode; className?: string }) {
    return (
        <Link
            href={href}
            className={`inline-flex min-h-6 w-fit items-center gap-1.5 rounded-md text-sm font-medium text-muted-foreground transition-colors hover:text-foreground ${className ?? ''}`}
        >
            <ArrowLeft className="size-4" aria-hidden="true" />
            {children}
        </Link>
    );
}
