import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { AiSettingsPageProps } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary } from '@/lib/ui';

export default function SummariesIndex({ enabled, provider, usage, sources, jobs, urls }: AiSettingsPageProps) {
    const [processing, setProcessing] = useState(false);
    const permitted = sources.filter((source) => source.refusal === null).length;

    const toggle = () =>
        router.put(urls.update, { enabled: !enabled }, { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) });

    return (
        <>
            <Head title="AI summaries" />
            <h1 className="text-2xl font-semibold">AI summaries</h1>
            <p className="mt-1 text-sm text-slate-700">
                Optional. Matching, ranking, duplicates, the feed and alerts work the same with this on or off.
            </p>

            <section aria-labelledby="ai-switch" className="mt-6 rounded-lg border border-slate-200 bg-white p-4">
                <h2 id="ai-switch" className="text-lg font-semibold">
                    {enabled ? 'Switched on' : 'Switched off'}
                </h2>
                <p className="mt-1 text-sm text-slate-700">
                    When on, listing text from permitted sources is sent to the provider below with contact details removed. Your notes, status and
                    presets are never sent.
                </p>
                <button type="button" onClick={toggle} disabled={processing} className={`mt-3 ${enabled ? buttonSecondary : buttonPrimary}`}>
                    {enabled ? 'Switch off' : 'Switch on'}
                </button>
                <p className="mt-3 text-sm text-slate-700">
                    Provider: {provider.name} · model {provider.model || 'not set'} · {provider.promptVersion}
                    {provider.fake && ' · fake provider, nothing leaves this machine'}
                </p>
                {!provider.configured && (
                    <p role="status" className="mt-2 text-sm text-amber-900">
                        <span aria-hidden="true">! </span>Add a Gemini API key in Settings to use Gemini. Until then, vacancy pages show the start of each description, where the
                        source policy allows showing it.
                    </p>
                )}
            </section>

            <section aria-labelledby="ai-sources" className="mt-6">
                <h2 id="ai-sources" className="text-lg font-semibold">
                    Sources
                </h2>
                {permitted === 0 && (
                    <p role="status" className="mt-2 rounded-md border border-amber-300 bg-amber-50 px-4 py-2 text-sm text-amber-900">
                        <span aria-hidden="true">! </span>No source currently permits AI processing, so nothing is sent.
                    </p>
                )}
                <ul className="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                    {sources.map((source) => (
                        <li key={source.code} className="flex flex-wrap justify-between gap-2 px-4 py-2 text-sm">
                            <span className="font-medium">{source.name}</span>
                            <span className={source.refusal === null ? 'text-green-900' : 'text-slate-700'}>
                                <span aria-hidden="true">{source.refusal === null ? '✓ ' : '✕ '}</span>
                                {source.refusal ?? 'Permitted'}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-labelledby="ai-usage" className="mt-6">
                <h2 id="ai-usage" className="text-lg font-semibold">
                    Used today (UTC)
                </h2>
                <dl className="mt-2 text-sm text-slate-900">
                    <div>
                        <dt className="inline text-slate-600">Requests: </dt>
                        <dd className="inline">
                            {usage.requests} of {usage.requestsLimit}
                        </dd>
                    </div>
                    <div>
                        <dt className="inline text-slate-600">Input tokens: </dt>
                        <dd className="inline">
                            {usage.inputTokens} of {usage.inputTokensLimit}
                        </dd>
                    </div>
                    <div>
                        <dt className="inline text-slate-600">Output tokens: </dt>
                        <dd className="inline">{usage.outputTokens}</dd>
                    </div>
                    <div>
                        <dt className="inline text-slate-600">Estimated cost: </dt>
                        <dd className="inline">
                            {usage.priced ? `$${usage.costUsd} of $${usage.costLimitUsd}` : 'unknown, because no token prices are configured'}
                        </dd>
                    </div>
                </dl>
            </section>

            {jobs.length > 0 && (
                <section aria-labelledby="ai-jobs" className="mt-6">
                    <h2 id="ai-jobs" className="text-lg font-semibold">
                        Summary work
                    </h2>
                    <ul className="mt-2 text-sm text-slate-900">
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
