import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { CircleCheck, CircleX, Power, Sparkles, TriangleAlert } from 'lucide-react';
import PageHeader from '@/components/PageHeader';
import type { AiSettingsPageProps } from '@/contracts/pages';
import { cn } from '@/lib/utils';
import { buttonVariants } from '@/components/ui/button';

export default function SummariesIndex({ enabled, provider, usage, sources, jobs, urls }: AiSettingsPageProps) {
    const [processing, setProcessing] = useState(false);
    const permitted = sources.filter((source) => source.refusal === null).length;

    const toggle = () =>
        router.put(urls.update, { enabled: !enabled }, { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) });

    return (
        <>
            <Head title="AI summaries" />
            <PageHeader
                title="AI summaries"
                icon={Sparkles}
                description="Optional. Matching, ranking, duplicates, the feed and alerts work the same with this on or off."
            />

            <section aria-labelledby="ai-switch" className="rounded-xl border bg-card p-5">
                <h2 id="ai-switch" className="flex items-center gap-2 text-base font-semibold">
                    <span
                        className={cn('size-2 rounded-full', enabled ? 'bg-success shadow-[0_0_8px] shadow-success/60' : 'bg-muted-foreground/50')}
                        aria-hidden="true"
                    />
                    {enabled ? 'Switched on' : 'Switched off'}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    When on, listing text from permitted sources is sent to the provider below with contact details removed. Your notes, status and
                    presets are never sent.
                </p>
                <button type="button" onClick={toggle} disabled={processing} className={`mt-3 ${enabled ? buttonVariants({ variant: 'outline' }) : buttonVariants()}`}>
                    <Power aria-hidden="true" />
                    {enabled ? 'Switch off' : 'Switch on'}
                </button>
                <p className="mt-3 text-sm text-muted-foreground">
                    Provider: {provider.name} · model {provider.model || 'not set'} · {provider.promptVersion}
                    {provider.fake && ' · fake provider, nothing leaves this machine'}
                </p>
                {!provider.configured && (
                    <p role="status" className="mt-2 text-sm text-warning">
                        <TriangleAlert className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />Add a Gemini API key in Settings to use Gemini. Until then, vacancy pages show the start of each description, where the
                        source policy allows showing it.
                    </p>
                )}
            </section>

            <section aria-labelledby="ai-sources" className="mt-6">
                <h2 id="ai-sources" className="text-base font-semibold">
                    Sources
                </h2>
                {permitted === 0 && (
                    <p role="status" className="mt-2 rounded-md border border-warning/30 bg-warning/10 px-4 py-2 text-sm text-warning">
                        <TriangleAlert className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />No source currently permits AI processing, so nothing is sent.
                    </p>
                )}
                <ul className="mt-3 divide-y divide-border rounded-xl border bg-card">
                    {sources.map((source) => (
                        <li key={source.code} className="flex flex-wrap justify-between gap-2 px-4 py-2 text-sm">
                            <span className="font-medium">{source.name}</span>
                            <span className={source.refusal === null ? 'text-success' : 'text-muted-foreground'}>
                                {source.refusal === null ? <CircleCheck className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" /> : <CircleX className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />}
                                {source.refusal ?? 'Permitted'}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-labelledby="ai-usage" className="mt-6">
                <h2 id="ai-usage" className="text-base font-semibold">
                    Used today (UTC)
                </h2>
                <dl className="mt-2 text-sm text-foreground">
                    <div>
                        <dt className="inline text-muted-foreground">Requests: </dt>
                        <dd className="inline">
                            {usage.requests} of {usage.requestsLimit}
                        </dd>
                    </div>
                    <div>
                        <dt className="inline text-muted-foreground">Input tokens: </dt>
                        <dd className="inline">
                            {usage.inputTokens} of {usage.inputTokensLimit}
                        </dd>
                    </div>
                    <div>
                        <dt className="inline text-muted-foreground">Output tokens: </dt>
                        <dd className="inline">{usage.outputTokens}</dd>
                    </div>
                    <div>
                        <dt className="inline text-muted-foreground">Estimated cost: </dt>
                        <dd className="inline">
                            {usage.priced ? `$${usage.costUsd} of $${usage.costLimitUsd}` : 'unknown, because no token prices are configured'}
                        </dd>
                    </div>
                </dl>
            </section>

            {jobs.length > 0 && (
                <section aria-labelledby="ai-jobs" className="mt-6">
                    <h2 id="ai-jobs" className="text-base font-semibold">
                        Summary work
                    </h2>
                    <ul className="mt-2 text-sm text-foreground">
                        {jobs.map((job) => (
                            <li key={job.state}>
                                {job.state}: {job.count}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
