import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { type FormEvent, useEffect, useEffectEvent, useId, useRef, useState } from 'react';
import { Pencil, Plus, TriangleAlert } from 'lucide-react';
import BackLink from '@/components/BackLink';
import PageHeader from '@/components/PageHeader';
import {
    EmployerSection,
    Field,
    PaySection,
    PlaceSection,
    ScoringSection,
    SearchSection,
    Section,
    type SectionProps,
    SkillsSection,
    UnknownSection,
    usePresetTerms,
} from '@/components/PresetFormSections';
import PresetPreviewPanel from '@/components/PresetPreviewPanel';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { PresetEditorPageProps, PresetPreviewResult } from '@/contracts/pages';
import { asText, errorFor, type FieldErrors, parseDocument, type PresetDocument } from '@/lib/preset-document';

/** Long enough that typing a word runs one preview, not one for every letter. */
const PREVIEW_DELAY_MS = 800;

/**
 * Create or edit a preset. The form edits the configuration document itself, so the fields, the JSON view and the
 * preview can never disagree. Saving makes a new version and activates it; the server checks every rule.
 */
export default function PresetEditor({ mode, preset, baseVersion, configuration, defaults, options, urls }: PresetEditorPageProps) {
    const jsonId = useId();
    const isCreate = mode === 'create';
    const terms = usePresetTerms(urls.terms);

    const form = useForm({
        configuration,
        description: defaults.description,
        priority: String(defaults.priority),
    });
    const [document, setDocument] = useState<PresetDocument>(() => parseDocument(configuration) ?? {});
    // The text being typed into the JSON view, or null when it simply follows the form.
    const [jsonDraft, setJsonDraft] = useState<string | null>(null);
    const jsonIsInvalid = jsonDraft !== null && parseDocument(jsonDraft) === null;

    const preview = useHttp<{ configuration: string }, PresetPreviewResult>({ configuration });
    const [previewed, setPreviewed] = useState<{ text: string; result: PresetPreviewResult } | null>(null);
    const [previewFailed, setPreviewFailed] = useState(false);
    const latestRequest = useRef(0);
    const text = JSON.stringify(document);

    const runPreview = useEffectEvent((requested: string) => {
        const request = ++latestRequest.current;

        preview.cancel();
        preview.clearErrors();
        setPreviewFailed(false);
        preview.transform(() => ({ configuration: requested }));
        preview
            .post(urls.preview)
            .then((result) => {
                // A rejected configuration resolves with nothing: its messages are in preview.errors.
                if (request === latestRequest.current && result !== undefined) {
                    setPreviewed({ text: requested, result });
                }
            })
            .catch(() => {
                if (request === latestRequest.current) {
                    setPreviewed(null);
                    setPreviewFailed(true);
                }
            });
    });

    useEffect(() => {
        const timer = window.setTimeout(() => runPreview(text), PREVIEW_DELAY_MS);

        return () => window.clearTimeout(timer);
    }, [text]);

    const update = (patch: PresetDocument) => {
        setDocument((current) => ({ ...current, ...patch }));
        setJsonDraft(null);
        form.clearErrors();
    };

    const editJson = (value: string) => {
        setJsonDraft(value);
        const parsed = parseDocument(value);

        if (parsed !== null) {
            setDocument(parsed);
            form.clearErrors();
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (jsonIsInvalid) {
            return;
        }

        form.transform((data) => ({ ...data, configuration: text }));

        if (isCreate) {
            form.post(urls.submit, { preserveScroll: 'errors' });
        } else {
            form.put(urls.submit, { preserveScroll: 'errors' });
        }
    };

    // The preview's messages are about what is on screen now; the last save's stay until something changes.
    const errors: FieldErrors = { ...(preview.errors as FieldErrors), ...(form.errors as FieldErrors) };
    const section: SectionProps = { document, update, errors, options, terms };
    const problems = Object.keys(errors).length;
    const isStale = previewed !== null && previewed.text !== text;
    const title = isCreate ? 'New preset' : `Edit ${preset?.name ?? 'preset'}`;

    let summary = 'Checking against stored listings…';

    if (jsonIsInvalid) {
        summary = 'Fix the JSON before saving.';
    } else if (problems > 0) {
        summary = `${problems} ${problems === 1 ? 'field needs' : 'fields need'} attention.`;
    } else if (previewFailed) {
        summary = 'The preview could not run. You can still save.';
    } else if (previewed !== null && !isStale) {
        const { eligibleCount, evaluatedCount, alertEligibleCount } = previewed.result;
        summary = `Selects ${eligibleCount} of ${evaluatedCount} stored listings · ${alertEligibleCount} would alert`;
    }

    return (
        <>
            <Head title={title} />
            <BackLink href={urls.cancel}>Back to {isCreate ? 'presets' : (preset?.name ?? 'preset')}</BackLink>
            <PageHeader
                title={title}
                icon={isCreate ? Plus : Pencil}
                description={
                    isCreate
                        ? 'Saving creates the preset and starts matching with it.'
                        : `Starting from version ${baseVersion ?? ''}. Saving applies your changes at once; the earlier versions stay in the history.`
                }
            />

            <form onSubmit={submit} className="flex flex-col gap-5">
                <Section title="Basics">
                    <Field label="Name" wide error={errorFor(errors, 'name')}>
                        {({ id, invalid, describedBy }) => (
                            <Input
                                id={id}
                                maxLength={120}
                                required
                                aria-invalid={invalid}
                                aria-describedby={describedBy}
                                value={asText(document.name)}
                                onChange={(event) => update({ name: event.target.value })}
                            />
                        )}
                    </Field>
                    <Field label="Description (optional)" error={form.errors.description}>
                        {({ id, invalid, describedBy }) => (
                            <Input
                                id={id}
                                maxLength={500}
                                aria-invalid={invalid}
                                aria-describedby={describedBy}
                                value={form.data.description}
                                onChange={(event) => form.setData('description', event.target.value)}
                            />
                        )}
                    </Field>
                    <Field label="Priority" hint="Lower numbers win when two presets score a listing the same." error={form.errors.priority}>
                        {({ id, invalid, describedBy }) => (
                            <Input
                                id={id}
                                type="number"
                                min={1}
                                max={1000}
                                required
                                aria-invalid={invalid}
                                aria-describedby={describedBy}
                                value={form.data.priority}
                                onChange={(event) => form.setData('priority', event.target.value)}
                            />
                        )}
                    </Field>
                </Section>

                <SearchSection {...section} />
                <SkillsSection {...section} />
                <PlaceSection {...section} />
                <PaySection {...section} />
                <EmployerSection {...section} />
                <UnknownSection {...section} />
                <ScoringSection {...section} />

                <details className="rounded-xl border bg-card p-5">
                    <summary className="text-sm font-medium">Advanced: edit JSON</summary>
                    <label htmlFor={jsonId} className="sr-only">
                        Configuration (JSON)
                    </label>
                    <textarea
                        id={jsonId}
                        rows={24}
                        spellCheck={false}
                        value={jsonDraft ?? JSON.stringify(document, null, 4)}
                        onChange={(event) => editJson(event.target.value)}
                        onBlur={() => !jsonIsInvalid && setJsonDraft(null)}
                        aria-invalid={jsonIsInvalid}
                        aria-describedby={`${jsonId}-note`}
                        className="mt-3 w-full field font-mono text-xs"
                    />
                    <p id={`${jsonId}-note`} className={jsonIsInvalid ? 'mt-1 text-xs text-destructive' : 'mt-1 text-xs text-muted-foreground'}>
                        {jsonIsInvalid
                            ? 'This is not a JSON object yet, so the form above still shows the last version that was.'
                            : 'The same configuration as the fields above; a change in either shows in both.'}
                    </p>
                </details>

                <div className="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card/95 px-5 py-3 shadow-lg backdrop-blur">
                    <p role="status" className="text-sm text-muted-foreground">
                        {summary}
                    </p>
                    <div className="flex items-center gap-2">
                        <Link href={urls.cancel} className={buttonVariants({ variant: 'outline' })}>
                            Cancel
                        </Link>
                        <Button type="submit" disabled={form.processing || jsonIsInvalid}>
                            {form.processing ? 'Saving…' : isCreate ? 'Create preset' : 'Save'}
                        </Button>
                    </div>
                </div>
            </form>

            {previewed !== null && !preview.hasErrors && (
                <div className="mt-6 flex flex-col gap-3">
                    {isStale && (
                        <p className="rounded-md border border-warning/30 bg-warning/10 px-4 py-2 text-sm text-warning">
                            <TriangleAlert className="mr-1 inline size-3.5 -translate-y-px" aria-hidden="true" />
                            Updating the preview…
                        </p>
                    )}
                    <PresetPreviewPanel result={previewed.result} />
                </div>
            )}
        </>
    );
}
