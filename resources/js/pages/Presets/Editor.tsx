import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import { GitBranchPlus, Plus, TriangleAlert } from 'lucide-react';
import BackLink from '@/components/BackLink';
import PageHeader from '@/components/PageHeader';
import PresetPreviewPanel from '@/components/PresetPreviewPanel';
import type { PresetEditorPageProps, PresetPreviewResult } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

/**
 * Create a preset, or write the next version of one. The configuration is edited as JSON, starting from the canonical
 * text of a stored version; the server checks every rule and lists every problem, and a preview shows what the text
 * would select before anything is saved.
 */
export default function PresetEditor({ mode, preset, baseVersion, configuration, defaults, urls }: PresetEditorPageProps) {
    const configurationId = useId();
    const descriptionId = useId();
    const priorityId = useId();
    const isCreate = mode === 'create';

    const form = useForm({
        configuration,
        description: defaults.description,
        priority: String(defaults.priority),
    });
    const preview = useHttp<{ configuration: string }, PresetPreviewResult>({ configuration });
    const [previewed, setPreviewed] = useState<{ text: string; result: PresetPreviewResult } | null>(null);

    const changeConfiguration = (text: string) => {
        form.setData('configuration', text);
        preview.setData('configuration', text);
    };

    const runPreview = () => {
        const text = form.data.configuration;

        preview.clearErrors();
        preview
            .post(urls.preview)
            .then((result) => setPreviewed({ text, result }))
            .catch(() => setPreviewed(null));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => (isCreate ? data : { configuration: data.configuration }));
        form.post(urls.submit);
    };

    const previewErrors = Object.values(preview.errors);
    const isStale = previewed !== null && previewed.text !== form.data.configuration;

    return (
        <>
            <Head title={isCreate ? 'New preset' : `New version of ${preset?.name ?? 'preset'}`} />
            <BackLink href={urls.cancel}>Back to {isCreate ? 'presets' : (preset?.name ?? 'preset')}</BackLink>
            <PageHeader
                title={isCreate ? 'New preset' : `New version of ${preset?.name ?? 'preset'}`}
                icon={isCreate ? Plus : GitBranchPlus}
                description={
                    isCreate
                        ? 'Start from the defaults below. Saving creates version 1, which is not active until you activate it.'
                        : `Starting from version ${baseVersion ?? ''}. Saving adds a new version and leaves the others untouched; it is not active until you activate it.`
                }
            />

            <form onSubmit={submit} className="flex flex-col gap-5">
                {isCreate && (
                    <div className="grid gap-4 md:grid-cols-[2fr_1fr]">
                        <div>
                            <label htmlFor={descriptionId} className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                Description (optional)
                            </label>
                            <input
                                id={descriptionId}
                                type="text"
                                maxLength={500}
                                value={form.data.description}
                                onChange={(event) => form.setData('description', event.target.value)}
                                className="mt-1 w-full field"
                            />
                        </div>
                        <div>
                            <label htmlFor={priorityId} className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                Priority
                            </label>
                            <input
                                id={priorityId}
                                type="number"
                                min={1}
                                max={1000}
                                required
                                value={form.data.priority}
                                onChange={(event) => form.setData('priority', event.target.value)}
                                aria-describedby={`${priorityId}-hint`}
                                className="mt-1 w-full field"
                            />
                            <p id={`${priorityId}-hint`} className="mt-1 text-xs text-muted-foreground">
                                Lower numbers win when two presets score a listing the same.
                            </p>
                        </div>
                    </div>
                )}

                <div>
                    <label htmlFor={configurationId} className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                        Configuration (JSON)
                    </label>
                    <textarea
                        id={configurationId}
                        name="configuration"
                        rows={28}
                        spellCheck={false}
                        required
                        value={form.data.configuration}
                        onChange={(event) => changeConfiguration(event.target.value)}
                        aria-describedby={`${configurationId}-hint`}
                        className="mt-1 w-full field font-mono text-xs"
                    />
                    <p id={`${configurationId}-hint`} className="mt-1 text-xs text-muted-foreground">
                        Unknown keys and unknown skill, role or contract codes are rejected, and every problem is listed at once.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <button type="button" onClick={runPreview} disabled={preview.processing} className={buttonVariants({ variant: 'outline' })}>
                        {preview.processing ? 'Previewing...' : 'Preview against stored listings'}
                    </button>
                    <button type="submit" disabled={form.processing} className={buttonVariants()}>
                        {form.processing ? 'Saving...' : isCreate ? 'Create preset' : 'Save as new version'}
                    </button>
                    <Link href={urls.cancel} className={buttonVariants({ variant: 'outline' })}>
                        Cancel
                    </Link>
                </div>
            </form>

            <div className="mt-6" aria-live="polite">
                {previewErrors.length > 0 && (
                    <div className="mb-4 flex flex-col gap-2" role="alert">
                        <p className="text-sm font-medium text-destructive">The preview could not run:</p>
                        {previewErrors.map((message) => (
                            <p key={message} className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-2 text-sm text-destructive">
                                {message}
                            </p>
                        ))}
                    </div>
                )}

                {previewed !== null && previewErrors.length === 0 && (
                    <div className="flex flex-col gap-3">
                        {isStale && (
                            <p role="status" className="rounded-md border border-warning/30 bg-warning/10 px-4 py-2 text-sm text-warning">
                                <TriangleAlert className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />
                                The configuration changed after this preview. Preview again to see its current effect.
                            </p>
                        )}
                        <PresetPreviewPanel result={previewed.result} />
                    </div>
                )}
            </div>
        </>
    );
}
