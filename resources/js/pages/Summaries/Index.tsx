import { Head, router } from '@inertiajs/react';
import { CircleCheck, CircleX, Coins, Cpu, LoaderCircle, Power, Send, Sparkles, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { FactItem, FactList } from '@/components/FactList';
import PageHeader from '@/components/PageHeader';
import SectionHeader from '@/components/SectionHeader';
import StatCard, { StatGrid } from '@/components/StatCard';
import { StatusPill } from '@/components/StatusBadges';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type { AiSettingsPageProps } from '@/contracts/pages';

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

            <div className="section-stack">
                <section aria-labelledby="ai-switch" className="flex flex-col gap-5 rounded-xl border border-border p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <h2 id="ai-switch" className="text-xl leading-7 font-semibold text-foreground">
                                Summary generation
                            </h2>
                            <StatusPill tone={enabled ? 'success' : 'neutral'} icon={enabled ? CircleCheck : CircleX}>
                                {enabled ? 'Switched on' : 'Switched off'}
                            </StatusPill>
                        </div>
                        <Button type="button" variant={enabled ? 'outline' : 'default'} onClick={toggle} disabled={processing}>
                            {processing ? <LoaderCircle className="animate-spin" aria-hidden="true" /> : <Power aria-hidden="true" />}
                            {enabled ? 'Switch off' : 'Switch on'}
                        </Button>
                    </div>

                    <p className="max-w-[70ch] text-sm leading-6 text-muted-foreground">
                        When on, listing text from permitted sources is sent to the provider below with contact details removed. Your notes, status and
                        presets are never sent.
                    </p>

                    <FactList columns={3} className="border-t border-border-subtle pt-5">
                        <FactItem term="Provider">
                            {provider.name}
                            {provider.fake && <span className="block text-xs leading-5 text-muted-foreground">Fake provider, nothing leaves this machine</span>}
                        </FactItem>
                        <FactItem term="Model" mono>
                            {provider.model || 'not set'}
                        </FactItem>
                        <FactItem term="Prompt version" mono>
                            {provider.promptVersion}
                        </FactItem>
                    </FactList>

                    {!provider.configured && (
                        <Alert role="status" variant="warning">
                            <TriangleAlert aria-hidden="true" />
                            <AlertTitle className="font-normal">
                                Add a Gemini API key in Settings to use Gemini. Until then, vacancy pages show the start of each description, where the
                                source policy allows showing it.
                            </AlertTitle>
                        </Alert>
                    )}
                </section>

                <section aria-labelledby="ai-sources" className="flex flex-col gap-5">
                    <SectionHeader id="ai-sources" title="Sources" />
                    {permitted === 0 && (
                        <Alert role="status" variant="warning">
                            <TriangleAlert aria-hidden="true" />
                            <AlertTitle className="font-normal">No source currently permits AI processing, so nothing is sent.</AlertTitle>
                        </Alert>
                    )}
                    <ul className="divide-y divide-border rounded-xl border border-border">
                        {sources.map((source) => (
                            <li key={source.code} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 text-sm">
                                <span className="font-medium text-foreground">{source.name}</span>
                                <StatusPill tone={source.refusal === null ? 'success' : 'neutral'} icon={source.refusal === null ? CircleCheck : CircleX}>
                                    {source.refusal ?? 'Permitted'}
                                </StatusPill>
                            </li>
                        ))}
                    </ul>
                </section>

                <section aria-labelledby="ai-usage" className="flex flex-col gap-5">
                    <SectionHeader id="ai-usage" title="Used today (UTC)" />
                    <StatGrid className="grid-cols-1 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard label="Requests" value={usage.requests} icon={Send} hint={`Limit ${usage.requestsLimit}`} />
                        <StatCard label="Input tokens" value={usage.inputTokens} icon={Cpu} hint={`Limit ${usage.inputTokensLimit}`} />
                        <StatCard label="Output tokens" value={usage.outputTokens} icon={Sparkles} />
                        <StatCard
                            label="Estimated cost"
                            value={usage.priced ? `$${usage.costUsd}` : '—'}
                            icon={Coins}
                            tone={usage.priced ? 'default' : 'muted'}
                            hint={usage.priced ? `Limit $${usage.costLimitUsd}` : 'No token prices configured'}
                        />
                    </StatGrid>
                </section>

                {jobs.length > 0 && (
                    <section aria-labelledby="ai-jobs" className="flex flex-col gap-5">
                        <SectionHeader id="ai-jobs" title="Summary work" />
                        <ul className="divide-y divide-border rounded-xl border border-border">
                            {jobs.map((job) => (
                                <li key={job.state} className="flex items-center justify-between px-5 py-3 text-sm">
                                    <span className="capitalize text-foreground-secondary">{job.state}</span>
                                    <span className="num font-medium text-foreground">{job.count}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}
