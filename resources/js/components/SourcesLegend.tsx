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
        <Collapsible className={cn('rounded-xl border bg-card', className)}>
            <CollapsibleTrigger className="group flex w-full items-center gap-2 rounded-xl px-4 py-3 text-left text-sm font-medium outline-none hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring">
                <CircleHelp className="size-4 text-muted-foreground" aria-hidden="true" />
                What these labels mean
                <ChevronDown
                    className="ml-auto size-4 text-muted-foreground transition-transform group-data-[state=open]:rotate-180 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </CollapsibleTrigger>
            <CollapsibleContent className="border-t px-4 py-4">
                <p className="mb-4 text-sm text-muted-foreground">
                    Hover or focus any badge for the same explanation. The window, rate and kept pages are yours to change in
                    Settings.
                </p>
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
                    {sourcesLegend.map((group) => (
                        <section key={group.title} aria-label={group.title}>
                            <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{group.title}</h3>
                            <dl className="mt-2 space-y-1.5 text-sm">
                                {group.entries.map((entry) => (
                                    <div key={entry.label} className="grid grid-cols-[minmax(7rem,auto)_1fr] gap-x-3">
                                        <dt className="font-medium">{entry.label}</dt>
                                        <dd className="text-muted-foreground">{entry.meaning}</dd>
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
