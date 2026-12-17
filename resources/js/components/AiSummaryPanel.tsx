import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import LocalTime from '@/components/LocalTime';
import { Button } from '@/components/ui/button';
import type { AiSummaryDetail, ListingAi } from '@/contracts/pages';

function SummaryBody({ summary }: { summary: AiSummaryDetail }) {
    return (
        <div className="flex flex-col gap-4">
            <p className="max-w-[70ch] text-[0.9375rem] leading-7 text-foreground-secondary">{summary.text}</p>

            {summary.sections.map((section) => (
                <div key={section.title} className="flex flex-col gap-1.5">
                    <h5 className="eyebrow">{section.title}</h5>
                    <ul className="flex flex-col gap-1.5">
                        {section.items.map((item, index) => (
                            <li key={`${item.text}-${index}`} className="text-sm leading-6 text-foreground">
                                {item.text}
                                <details className="ml-2 inline-block align-top text-xs text-muted-foreground">
                                    <summary className="cursor-pointer text-primary">
                                        evidence<span className="sr-only"> for: {item.text}</span>
                                    </summary>
                                    <ul className="mt-1 flex flex-col gap-1 rounded-md border border-border-subtle bg-card/80 p-2.5 text-xs leading-5">
                                        {item.evidence.map((evidence) => (
                                            <li key={evidence.id} className="break-words text-foreground-secondary">
                                                <span className="font-mono font-medium text-foreground">{evidence.id}</span>
                                                {evidence.line === null ? ' (the listing text has changed)' : `: ${evidence.line}`}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            </li>
                        ))}
                    </ul>
                </div>
            ))}

            {(
                [
                    ['Concerns and ambiguities', summary.concerns],
                    ['Questions to ask', summary.questions],
                    ['Not stated or not extracted', summary.unsupported],
                ] as const
            ).map(([title, entries]) =>
                entries.length === 0 ? null : (
                    <div key={title} className="flex flex-col gap-1.5">
                        <h5 className="eyebrow">{title}</h5>
                        <ul className="list-disc space-y-1 pl-5 text-sm leading-6 text-foreground-secondary">
                            {entries.map((entry, index) => (
                                <li key={`${entry}-${index}`}>{entry}</li>
                            ))}
                        </ul>
                    </div>
                ),
            )}

            <p className="text-xs leading-5 text-muted-foreground">
                Confidence {summary.confidence} · {summary.provider} {summary.model} · {summary.promptVersion} · generated{' '}
                <LocalTime value={summary.generatedAt} />
            </p>
        </div>
    );
}

/**
 * The summary of one listing. AI output is always labeled as generated and sits beside the source facts, which stay
 * authoritative. Without Gemini it is the start of the source's own description.
 */
export default function AiSummaryPanel({ ai, sourceName }: { ai: ListingAi; sourceName: string }) {
    const [processing, setProcessing] = useState(false);
    const { generateUrl } = ai;

    if (ai.state === 'excerpt') {
        return (
            <section
                aria-label={`Summary of the listing on ${sourceName}`}
                className="flex flex-col gap-2 rounded-lg border border-border-subtle bg-surface-subtle p-4"
            >
                <h4 className="text-sm font-semibold text-foreground">
                    Summary{' '}
                    <span className="font-normal text-muted-foreground">
                        · start of the source’s description. Gemini is not set up.
                    </span>
                </h4>
                <p className="max-w-[70ch] break-words text-[0.9375rem] leading-7 text-foreground-secondary">{ai.excerpt}</p>
            </section>
        );
    }

    return (
        <section
            aria-label={`AI summary of the listing on ${sourceName}`}
            className="flex flex-col gap-3 rounded-lg border border-primary/30 bg-primary/8 p-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-sm font-semibold text-foreground">
                    AI summary{' '}
                    <span className="font-normal text-muted-foreground">
                        · generated, may be wrong. Check it against the source.
                    </span>
                </h4>
                {generateUrl !== null && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={processing}
                        onClick={() =>
                            router.post(
                                generateUrl,
                                {},
                                { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
                            )
                        }
                    >
                        {processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                        {ai.state === 'failed' ? 'Try again' : 'Summarize'}
                        <span className="sr-only"> the listing on {sourceName}</span>
                    </Button>
                )}
            </div>
            {ai.message !== null && <p className="text-sm leading-6 text-muted-foreground">{ai.message}</p>}
            {ai.summary !== null && <SummaryBody summary={ai.summary} />}
        </section>
    );
}
