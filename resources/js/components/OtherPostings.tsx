import { Link } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import LocalTime from '@/components/LocalTime';
import { WorkflowStatusBadge } from '@/components/StatusBadges';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import type { FeedPosting } from '@/contracts/pages';

/**
 * The other postings of a job the feed shows once: the same company and title, in other cities or on other dates.
 */
export default function OtherPostings({ title, postings }: { title: string; postings: FeedPosting[] }) {
    if (postings.length === 0) {
        return null;
    }

    return (
        <Collapsible>
            <CollapsibleTrigger className="group inline-flex min-h-6 items-center gap-1.5 rounded-sm text-sm font-medium text-foreground-secondary transition-colors hover:text-foreground">
                <span>
                    +<span className="num">{postings.length}</span> more {postings.length === 1 ? 'posting' : 'postings'}
                </span>
                <span className="sr-only">of {title}</span>
                <ChevronDown className="size-3.5 text-muted-foreground transition-transform group-data-[state=open]:rotate-180" aria-hidden="true" />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul className="mt-2 divide-y divide-border-subtle border-y border-border-subtle" aria-label={`Other postings of ${title}`}>
                    {postings.map((posting) => (
                        <li key={posting.clusterId} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-2 text-sm">
                            <Link href={posting.url} className="link-title inline-flex min-h-6 items-center font-normal">
                                {posting.cities.length > 0 ? posting.cities.join(', ') : (posting.workMode ?? 'Location not stated')}
                            </Link>
                            <span className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                {posting.workflowStatus !== 'new' && <WorkflowStatusBadge status={posting.workflowStatus} />}
                                <span>
                                    {posting.publishedAt !== null ? 'published ' : 'first seen '}
                                    <LocalTime value={posting.publishedAt ?? posting.firstSeenAt} />
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}
