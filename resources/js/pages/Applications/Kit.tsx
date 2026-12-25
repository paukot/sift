import { Head, router, useForm } from '@inertiajs/react';
import { Download, FileText, MessageSquareText, Pencil, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { CopyButton } from '@/components/SavedAnswers';
import SectionHeader from '@/components/SectionHeader';
import { StatusPill } from '@/components/StatusBadges';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { ApplicationKitPageProps, KitAnswer, KitCv } from '@/contracts/pages';

const MAX_FILE_BYTES = 5 * 1024 * 1024;

const size = (bytes: number): string => (bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`);

function CvForm({ cv, storeUrl, onDone }: { cv: KitCv | null; storeUrl: string; onDone: () => void }) {
    const ids = useId();
    const form = useForm<{ name: string; note: string; file: File | null }>({ name: cv?.name ?? '', note: cv?.note ?? '', file: null });
    const keepsFile = cv !== null && cv.fileName !== null && cv.sent > 0;

    const pick = (file: File | null) => {
        form.setData('file', file);

        if (file !== null && file.size > MAX_FILE_BYTES) {
            form.setError('file', 'The file can be at most 5 MB.');
        } else {
            form.clearErrors('file');
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (form.data.file !== null && form.data.file.size > MAX_FILE_BYTES) {
            return;
        }

        // PHP reads uploaded files only from a POST, so a change names its method in the form.
        form.transform((data) => (cv === null ? data : { _method: 'put', ...data }));
        form.post(cv === null ? storeUrl : cv.urls.update, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} aria-label={cv === null ? 'Add CV' : 'Edit CV'} className="flex flex-col gap-4">
            <FormField label="Name" htmlFor={`${ids}-name`} error={form.errors.name} hint="What sets this version apart, such as “Backend, English”." required>
                <Input
                    id={`${ids}-name`}
                    maxLength={100}
                    required
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    aria-invalid={form.errors.name !== undefined}
                />
            </FormField>
            <FormField label="Note (optional)" htmlFor={`${ids}-note`} error={form.errors.note}>
                <Textarea
                    id={`${ids}-note`}
                    rows={2}
                    maxLength={500}
                    value={form.data.note}
                    onChange={(event) => form.setData('note', event.target.value)}
                    aria-invalid={form.errors.note !== undefined}
                />
            </FormField>
            {keepsFile ? (
                <p className="text-sm leading-6 text-muted-foreground">
                    You already sent {cv.fileName}, so it stays as it was. Add a new version for a changed file.
                </p>
            ) : (
                <FormField
                    label={cv?.fileName == null ? 'PDF (optional)' : 'Replace the PDF (optional)'}
                    htmlFor={`${ids}-file`}
                    error={form.errors.file}
                    hint="Up to 5 MB. Only you can download it."
                >
                    <Input
                        id={`${ids}-file`}
                        type="file"
                        accept="application/pdf,.pdf"
                        onChange={(event) => pick(event.target.files?.[0] ?? null)}
                        aria-invalid={form.errors.file !== undefined}
                    />
                </FormField>
            )}
            <Button type="submit" disabled={form.processing}>
                {cv === null ? 'Add CV' : 'Save changes'}
            </Button>
        </form>
    );
}

function AnswerForm({ answer, storeUrl, onDone }: { answer: KitAnswer | null; storeUrl: string; onDone: () => void }) {
    const ids = useId();
    const form = useForm({ label: answer?.label ?? '', body: answer?.body ?? '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };

        if (answer === null) {
            form.post(storeUrl, options);
        } else {
            form.put(answer.urls.update, options);
        }
    };

    return (
        <form onSubmit={submit} aria-label={answer === null ? 'Add answer' : 'Edit answer'} className="flex flex-col gap-4">
            <FormField label="Name" htmlFor={`${ids}-label`} error={form.errors.label} hint="Such as “Notice period” or “Expected rate”." required>
                <Input
                    id={`${ids}-label`}
                    maxLength={100}
                    required
                    value={form.data.label}
                    onChange={(event) => form.setData('label', event.target.value)}
                    aria-invalid={form.errors.label !== undefined}
                />
            </FormField>
            <FormField label="Answer" htmlFor={`${ids}-body`} error={form.errors.body} required>
                <Textarea
                    id={`${ids}-body`}
                    rows={7}
                    maxLength={5000}
                    required
                    value={form.data.body}
                    onChange={(event) => form.setData('body', event.target.value)}
                    aria-invalid={form.errors.body !== undefined}
                />
            </FormField>
            <Button type="submit" disabled={form.processing}>
                {answer === null ? 'Add answer' : 'Save changes'}
            </Button>
        </form>
    );
}

type Editing = { kind: 'cv'; item: KitCv | null } | { kind: 'answer'; item: KitAnswer | null };
type Removing = { title: string; description: string; label: string; url: string };

const dialogText = (editing: Editing): { title: string; description: string } => {
    if (editing.kind === 'cv') {
        return { title: editing.item === null ? 'Add CV' : 'Edit CV', description: 'A version of your CV to name on the applications you send it with.' };
    }

    return { title: editing.item === null ? 'Add answer' : 'Edit answer', description: 'A text that application forms keep asking for.' };
};

/**
 * What the user applies with: the versions of their CV and the answers they paste into application forms.
 */
export default function ApplicationKit({ cvs, answers, urls }: ApplicationKitPageProps) {
    const [editing, setEditing] = useState<Editing | null>(null);
    const [open, setOpen] = useState(false);
    const [removing, setRemoving] = useState<Removing | null>(null);
    const [busy, setBusy] = useState(false);

    const edit = (next: Editing) => {
        setEditing(next);
        setOpen(true);
    };

    const remove = () => {
        if (removing === null) {
            return;
        }

        router.delete(removing.url, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setRemoving(null);
            },
        });
    };

    const removeCv = (cv: KitCv): Removing =>
        cv.sent > 0
            ? {
                  title: `Stop offering ${cv.name}?`,
                  description: 'You applied with it, so those applications keep it. It is no longer offered for new ones.',
                  label: 'Stop offering',
                  url: cv.urls.destroy,
              }
            : { title: `Delete ${cv.name}?`, description: 'The CV and its file are deleted for good.', label: 'Delete CV', url: cv.urls.destroy };

    return (
        <>
            <Head title="CVs and answers" />
            <PageHeader
                title="CVs and answers"
                icon={FileText}
                description="Name the CV you sent on each application to see which one gets replies, and keep the answers every form asks for one click away."
            />

            <div className="section-stack">
                <section aria-labelledby="cvs-heading" className="flex flex-col gap-5">
                    <SectionHeader
                        id="cvs-heading"
                        title="CV versions"
                        actions={
                            <Button type="button" onClick={() => edit({ kind: 'cv', item: null })}>
                                <Plus aria-hidden="true" />
                                Add CV
                            </Button>
                        }
                    />
                    {cvs.length === 0 ? (
                        <EmptyState icon={FileText} title="No CVs yet.">
                            Add one and Sift asks which you sent whenever you record an application.
                        </EmptyState>
                    ) : (
                        <DataTable label="CV versions table, scrollable">
                            <thead>
                                <tr>
                                    <th scope="col">CV</th>
                                    <th scope="col">File</th>
                                    <th scope="col" className="text-right">
                                        Applications
                                    </th>
                                    <th scope="col">Last used</th>
                                    <th scope="col">
                                        <span className="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {cvs.map((cv) => (
                                    <tr key={cv.id}>
                                        <th scope="row" className="min-w-48 font-medium text-foreground">
                                            <span className="flex flex-wrap items-center gap-2">
                                                {cv.name}
                                                {cv.isRetired && <StatusPill tone="neutral">Not offered</StatusPill>}
                                            </span>
                                            {cv.note !== null && <span className="mt-0.5 block text-xs leading-5 font-normal text-muted-foreground">{cv.note}</span>}
                                        </th>
                                        <td>
                                            {cv.urls.file === null ? (
                                                <span className="text-muted-foreground">No file</span>
                                            ) : (
                                                <a href={cv.urls.file} download className="link inline-flex min-h-6 items-center gap-1.5">
                                                    <Download className="size-3.5 shrink-0" aria-hidden="true" />
                                                    <span className="break-all">{cv.fileName}</span>
                                                    {cv.fileSize !== null && <span className="num shrink-0 text-xs text-muted-foreground">{size(cv.fileSize)}</span>}
                                                </a>
                                            )}
                                        </td>
                                        <td className="num text-right">{cv.sent}</td>
                                        <td className="num text-xs whitespace-nowrap text-muted-foreground">
                                            <LocalTime value={cv.lastUsedAt} empty="Never" />
                                        </td>
                                        <td>
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    onClick={() => edit({ kind: 'cv', item: cv })}
                                                    aria-label={`Edit ${cv.name}`}
                                                >
                                                    <Pencil aria-hidden="true" />
                                                </Button>
                                                {cv.isRetired ? (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        onClick={() => router.post(cv.urls.offer, {}, { preserveScroll: true })}
                                                        aria-label={`Offer ${cv.name} again`}
                                                        title="Offer again"
                                                    >
                                                        <RotateCcw aria-hidden="true" />
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        onClick={() => setRemoving(removeCv(cv))}
                                                        aria-label={`Remove ${cv.name}`}
                                                        className="text-muted-foreground hover:text-destructive"
                                                    >
                                                        <Trash2 aria-hidden="true" />
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </DataTable>
                    )}
                </section>

                <section aria-labelledby="answers-heading" className="flex flex-col gap-5">
                    <SectionHeader
                        id="answers-heading"
                        title="Saved answers"
                        description="They appear with a copy button beside every job you open."
                        actions={
                            <Button type="button" variant="outline" onClick={() => edit({ kind: 'answer', item: null })}>
                                <Plus aria-hidden="true" />
                                Add answer
                            </Button>
                        }
                    />
                    {answers.length === 0 ? (
                        <EmptyState icon={MessageSquareText} title="No answers yet.">
                            Notice period, expected rate, a short introduction, links to your profiles.
                        </EmptyState>
                    ) : (
                        <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                            {answers.map((answer) => (
                                <li key={answer.id} className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 p-5">
                                    <div className="min-w-0 flex-1 basis-72">
                                        <h3 className="text-base font-semibold break-words text-foreground">{answer.label}</h3>
                                        <p className="mt-1 line-clamp-4 max-w-[70ch] text-sm leading-6 break-words whitespace-pre-wrap text-foreground-secondary">
                                            {answer.body}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <CopyButton text={answer.body} name={answer.label} />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            onClick={() => edit({ kind: 'answer', item: answer })}
                                            aria-label={`Edit ${answer.label}`}
                                        >
                                            <Pencil aria-hidden="true" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            onClick={() =>
                                                setRemoving({
                                                    title: `Delete ${answer.label}?`,
                                                    description: 'The answer is deleted for good.',
                                                    label: 'Delete answer',
                                                    url: answer.urls.destroy,
                                                })
                                            }
                                            aria-label={`Delete ${answer.label}`}
                                            className="text-muted-foreground hover:text-destructive"
                                        >
                                            <Trash2 aria-hidden="true" />
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
                    {editing !== null && (
                        <>
                            <DialogHeader>
                                <DialogTitle>{dialogText(editing).title}</DialogTitle>
                                <DialogDescription>{dialogText(editing).description}</DialogDescription>
                            </DialogHeader>
                            {editing.kind === 'cv' ? (
                                <CvForm key={editing.item?.id ?? 'new'} cv={editing.item} storeUrl={urls.storeCv} onDone={() => setOpen(false)} />
                            ) : (
                                <AnswerForm key={editing.item?.id ?? 'new'} answer={editing.item} storeUrl={urls.storeAnswer} onDone={() => setOpen(false)} />
                            )}
                        </>
                    )}
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={removing !== null}
                title={removing?.title ?? ''}
                description={removing?.description ?? ''}
                confirmLabel={removing?.label ?? ''}
                processing={busy}
                onConfirm={remove}
                onCancel={() => setRemoving(null)}
            />
        </>
    );
}
