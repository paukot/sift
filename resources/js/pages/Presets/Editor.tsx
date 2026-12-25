import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { Pencil, Plus, TriangleAlert } from 'lucide-react';
import { type FormEvent, useEffect, useEffectEvent, useId, useRef, useState } from 'react';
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
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { PresetEditorPageProps, PresetPreviewResult } from '@/contracts/pages';
import { asText, errorFor, type FieldErrors, parseDocument, type PresetDocument } from '@/lib/preset-document';

/** Long enough that typing a word runs one preview, not one for every letter. */
const PREVIEW_DELAY_MS = 800;

/**
 * Create or edit a preset. The form edits the configuration document itself, so the fields, the JSON view and the
 * preview can never disagree. Saving makes a new version and activates it; the server checks every rule.
 */
export default function PresetEditor({ mode, preset, baseVersion, configuration, addedSkill, defaults, options, urls }: PresetEditorPageProps) {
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

            <div className="flex flex-col gap-3">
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
            </div>

            {addedSkill !== null && (
                <Alert role="status">
                    <Plus aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        {addedSkill} is added under Skills, Neutral. Save to apply it, or move it to Preferred if you want it in the job.
                    </AlertTitle>
                </Alert>
            )}

            <div className="grid items-start gap-10 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <form onSubmit={submit} className="flex min-w-0 flex-col gap-8">
                    <div className="section-stack">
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

                        <details>
                            <summary className="text-sm font-medium text-foreground">Advanced: edit JSON</summary>
                            <label htmlFor={jsonId} className="sr-only">
                                Configuration (JSON)
                            </label>
                            <Textarea
                                id={jsonId}
                                rows={24}
                                spellCheck={false}
                                value={jsonDraft ?? JSON.stringify(document, null, 4)}
                                onChange={(event) => editJson(event.target.value)}
                                onBlur={() => !jsonIsInvalid && setJsonDraft(null)}
                                aria-invalid={jsonIsInvalid}
                                aria-describedby={`${jsonId}-note`}
                                className="mt-3 font-mono text-xs leading-6"
                            />
                            <p
                                id={`${jsonId}-note`}
                                className={
                                    jsonIsInvalid
                                        ? 'mt-1.5 text-xs leading-5 font-medium text-destructive'
                                        : 'mt-1.5 text-xs leading-5 text-muted-foreground'
                                }
                            >
                                {jsonIsInvalid
                                    ? 'This is not a JSON object yet, so the form above still shows the last version that was.'
                                    : 'The same configuration as the fields above; a change in either shows in both.'}
                            </p>
                        </details>
                    </div>

                    <div data-sticky-bar="bottom" className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-background px-5 py-3 shadow-xl">
                        <p role="status" className="text-sm text-foreground-secondary">
                            {summary}
                        </p>
                        <div className="flex items-center gap-2.5">
                            <Link href={urls.cancel} className={buttonVariants({ variant: 'outline' })}>
                                Cancel
                            </Link>
                            <Button type="submit" disabled={form.processing || jsonIsInvalid}>
                                {form.processing ? 'Saving…' : isCreate ? 'Create preset' : 'Save'}
                            </Button>
                        </div>
                    </div>
                </form>

                <aside aria-label="Preview" className="side-rail flex flex-col gap-3">
                    {previewed !== null && !preview.hasErrors ? (
                        <>
                            {isStale && (
                                <Alert role="status" variant="warning">
                                    <TriangleAlert aria-hidden="true" />
                                    <AlertTitle className="font-normal">Updating the preview…</AlertTitle>
                                </Alert>
                            )}
                            <PresetPreviewPanel result={previewed.result} />
                        </>
                    ) : (
                        <div className="flex flex-col gap-2 rounded-xl border border-border p-5">
                            <p className="text-base font-semibold text-foreground">Preview</p>
                            <p className="text-sm leading-6 text-muted-foreground">
                                What this preset would select from the stored listings appears here as you edit.
                            </p>
                        </div>
                    )}
                </aside>
            </div>
        </>
    );
}
