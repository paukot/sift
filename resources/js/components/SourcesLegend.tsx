import { ChevronDown, CircleHelp } from 'lucide-react';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { sourcesLegend } from '@/lib/labels';
import { cn } from '@/lib/utils';

/**
 * "What these labels mean": every badge on Sources health with its meaning, closed until asked for. The text is the
 * same as the badges' tooltips (lib/labels.ts).
 */
export default function SourcesLegend({ className }: { className?: string }) {
    return (
        <Collapsible className={cn('rounded-xl border border-border bg-card', className)}>
            <CollapsibleTrigger className="group flex w-full items-center gap-2.5 rounded-xl px-5 py-3.5 text-left text-sm font-medium text-foreground outline-none hover:bg-surface-subtle focus-visible:ring-2 focus-visible:ring-ring">
                <CircleHelp className="size-4 text-muted-foreground" aria-hidden="true" />
                What these labels mean
                <ChevronDown
                    className="ml-auto size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-180 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </CollapsibleTrigger>
            <CollapsibleContent className="border-t border-border-subtle px-5 py-5">
                <p className="mb-4 text-sm leading-6 text-muted-foreground">
                    Hover or focus any badge for the same explanation. The window, rate and kept pages are yours to change in
                    Settings.
                </p>
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
                    {sourcesLegend.map((group) => (
                        <section key={group.title} aria-label={group.title}>
                            <h3 className="eyebrow">{group.title}</h3>
                            <dl className="mt-2.5 space-y-2 text-sm leading-6">
                                {group.entries.map((entry) => (
                                    <div key={entry.label} className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-x-3">
                                        <dt className="font-medium text-foreground">{entry.label}</dt>
                                        <dd className="text-foreground-secondary">{entry.meaning}</dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    ))}
                </div>
            </CollapsibleContent>
        </Collapsible>
    );
}
