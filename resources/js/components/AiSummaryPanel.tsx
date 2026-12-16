import { router } from '@inertiajs/react';
import { useState } from 'react';
import LocalTime from '@/components/LocalTime';
import type { AiSummaryDetail, ListingAi } from '@/contracts/pages';
import { buttonSecondary, focusRing } from '@/lib/ui';

function SummaryBody({ summary }: { summary: AiSummaryDetail }) {
    return (
        <>
            <p className="mt-2 text-sm text-slate-900">{summary.text}</p>

            {summary.sections.map((section) => (
                <div key={section.title} className="mt-3">
                    <h5 className="text-xs font-semibold uppercase tracking-wide text-slate-700">{section.title}</h5>
                    <ul className="mt-1 flex flex-col gap-1">
                        {section.items.map((item, index) => (
                            <li key={`${item.text}-${index}`} className="text-sm text-slate-900">
                                {item.text}
                                <details className="ml-1 inline-block align-top text-xs text-slate-600">
                                    <summary className={`cursor-pointer text-indigo-700 ${focusRing}`}>
                                        evidence<span className="sr-only"> for: {item.text}</span>
                                    </summary>
                                    <ul className="mt-1 flex flex-col gap-1">
                                        {item.evidence.map((evidence) => (
                                            <li key={evidence.id} className="break-words">
                                                <span className="font-medium">{evidence.id}</span>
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
                    <div key={title} className="mt-3">
                        <h5 className="text-xs font-semibold uppercase tracking-wide text-slate-700">{title}</h5>
                        <ul className="mt-1 list-disc pl-5 text-sm text-slate-900">
                            {entries.map((entry, index) => (
                                <li key={`${entry}-${index}`}>{entry}</li>
                            ))}
                        </ul>
                    </div>
                ),
            )}

            <p className="mt-3 text-xs text-slate-600">
                Confidence {summary.confidence} · {summary.provider} {summary.model} · {summary.promptVersion} · generated{' '}
                <LocalTime value={summary.generatedAt} />
            </p>
        </>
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
            <section aria-label={`Summary of the listing on ${sourceName}`} className="mt-4 rounded-md border border-slate-200 bg-slate-50 p-3">
                <h4 className="text-sm font-semibold">
                    Summary <span className="font-normal text-slate-600">· start of the source’s description. Gemini is not set up.</span>
                </h4>
                <p className="mt-1 break-words text-sm text-slate-900">{ai.excerpt}</p>
            </section>
        );
    }

    return (
        <section aria-label={`AI summary of the listing on ${sourceName}`} className="mt-4 rounded-md border border-violet-200 bg-violet-50 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-sm font-semibold">
                    AI summary <span className="font-normal text-slate-600">· generated, may be wrong. Check it against the source.</span>
                </h4>
                {generateUrl !== null && (
                    <button
                        type="button"
                        disabled={processing}
                        onClick={() =>
                            router.post(
                                generateUrl,
                                {},
                                { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) },
                            )
                        }
                        className={buttonSecondary}
                    >
                        {ai.state === 'failed' ? 'Try again' : 'Summarize'}
                        <span className="sr-only"> the listing on {sourceName}</span>
                    </button>
                )}
            </div>
            {ai.message !== null && <p className="mt-1 text-sm text-slate-700">{ai.message}</p>}
            {ai.summary !== null && <SummaryBody summary={ai.summary} />}
        </section>
    );
}
