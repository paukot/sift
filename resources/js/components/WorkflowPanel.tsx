import { router, useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import ApplicationFields from '@/components/ApplicationFields';
import ConfirmDialog from '@/components/ConfirmDialog';
import { SentCv, useDefaultCv } from '@/components/CvSelect';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import { WorkflowStatusBadge } from '@/components/StatusBadges';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { ApplicationSource, ClusterWorkflow, WorkflowEvent, WorkflowNote, WorkflowTag, WorkflowUrls } from '@/contracts/pages';

const originLabels: Record<WorkflowEvent['origin'], string> = {
    manual: 'by you',
    bulk: 'in a bulk action',
    restore: 'restored',
    merge: 'on merge',
};

function StatusForm({ workflow, urls, sources }: { workflow: ClusterWorkflow; urls: WorkflowUrls; sources: ApplicationSource[] }) {
    const statusId = useId();
    const reasonId = useId();
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        status: '',
        reason: '',
        applied_on: '',
        applied_listing_id: '',
        cv_id: useDefaultCv(),
    });

    if (workflow.moves.length === 0) {
        return null;
    }

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        // The CV is proposed before a status is chosen, and only an application has one.
        transform((fields) => ({ ...fields, cv_id: fields.status === 'applied' ? fields.cv_id : '' }));
        post(urls.status, { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} aria-label="Change status" className="grid gap-4 @lg:grid-cols-2">
            <FormField label="Move to" htmlFor={statusId} error={errors.status} required>
                <NativeSelect
                    id={statusId}
                    value={data.status}
                    onChange={(event) => setData('status', event.target.value)}
                    required
                    className="w-full"
                >
                    <NativeSelectOption value="">Choose a status</NativeSelectOption>
                    {workflow.moves.map((move) => (
                        <NativeSelectOption key={move.status} value={move.status}>
                            {move.label}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField label="Reason (optional)" htmlFor={reasonId} error={errors.reason}>
                <Input
                    id={reasonId}
                    type="text"
                    maxLength={500}
                    value={data.reason}
                    onChange={(event) => setData('reason', event.target.value)}
                />
            </FormField>
            {data.status === 'applied' && (
                <ApplicationFields
                    appliedOn={data.applied_on}
                    listingId={data.applied_listing_id}
                    cvId={data.cv_id}
                    sources={sources}
                    errors={errors}
                    onAppliedOnChange={(value) => setData('applied_on', value)}
                    onListingChange={(value) => setData('applied_listing_id', value)}
                    onCvChange={(value) => setData('cv_id', value)}
                />
            )}
            <div className="@lg:col-span-2">
                <Button type="submit" disabled={processing || data.status === ''}>
                    Change status
                </Button>
            </div>
        </form>
    );
}

function FollowUpForm({ workflow, urls }: { workflow: ClusterWorkflow; urls: WorkflowUrls }) {
    const dateId = useId();
    const actionId = useId();
    const { data, setData, put, processing, errors } = useForm({
        follow_up_on: workflow.followUpOn ?? '',
        next_action: workflow.nextAction ?? '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        put(urls.followUp, { preserveScroll: true });
    };

    const clear = () => {
        router.put(urls.followUp, { follow_up_on: '', next_action: '' }, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} aria-label="Follow-up" className="grid gap-4 @lg:grid-cols-3">
            <FormField label="Follow up on" htmlFor={dateId} error={errors.follow_up_on}>
                <Input
                    id={dateId}
                    type="date"
                    value={data.follow_up_on}
                    onChange={(event) => setData('follow_up_on', event.target.value)}
                />
            </FormField>
            <FormField label="Next action" htmlFor={actionId} error={errors.next_action} className="@lg:col-span-2">
                <Input
                    id={actionId}
                    type="text"
                    maxLength={200}
                    value={data.next_action}
                    onChange={(event) => setData('next_action', event.target.value)}
                />
            </FormField>
            <div className="flex flex-wrap gap-2.5 @lg:col-span-3">
                <Button type="submit" variant="outline" disabled={processing}>
                    Save follow-up
                </Button>
                {(workflow.followUpOn !== null || workflow.nextAction !== null) && (
                    <Button type="button" variant="outline" onClick={clear}>
                        Clear follow-up
                    </Button>
                )}
            </div>
        </form>
    );
}

function Tags({ workflow, urls }: { workflow: ClusterWorkflow; urls: WorkflowUrls }) {
    const nameId = useId();
    const listId = useId();
    const { data, setData, post, processing, errors, reset } = useForm({ name: '' });
    const present = new Set(workflow.tags.map((tag) => tag.name.toLowerCase()));
    const suggestions = workflow.knownTags.filter((name) => !present.has(name.toLowerCase()));

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(urls.tags, { preserveScroll: true, onSuccess: () => reset() });
    };

    const remove = (tag: WorkflowTag) => {
        router.delete(`${urls.tags}/${tag.id}`, { preserveScroll: true });
    };

    return (
        <div className="flex flex-col gap-3">
            {workflow.tags.length === 0 ? (
                <p className="text-sm leading-6 text-muted-foreground">No tags yet.</p>
            ) : (
                <ul className="flex flex-wrap gap-2" aria-label="Tags on this vacancy">
                    {workflow.tags.map((tag) => (
                        <li
                            key={tag.id}
                            className="inline-flex items-center gap-1 rounded-full border border-border py-0.5 pr-1 pl-2.5 text-xs font-medium text-foreground"
                        >
                            <span>{tag.name}</span>
                            <button
                                type="button"
                                onClick={() => remove(tag)}
                                aria-label={`Remove the tag ${tag.name}`}
                                className="rounded-full p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                            >
                                <X className="size-3" aria-hidden="true" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={submit} aria-label="Add a tag" className="flex flex-wrap items-end gap-3">
                <FormField label="Add a tag" htmlFor={nameId} error={errors.name} className="w-full max-w-xs">
                    <Input
                        id={nameId}
                        type="text"
                        list={listId}
                        maxLength={40}
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                    />
                    <datalist id={listId}>
                        {suggestions.map((name) => (
                            <option key={name} value={name} />
                        ))}
                    </datalist>
                </FormField>
                <Button type="submit" variant="outline" disabled={processing || data.name.trim() === ''}>
                    Add tag
                </Button>
            </form>
        </div>
    );
}

function Notes({ workflow, urls }: { workflow: ClusterWorkflow; urls: WorkflowUrls }) {
    const bodyId = useId();
    const [deleting, setDeleting] = useState<WorkflowNote | null>(null);
    const [removing, setRemoving] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({ body: '' });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(urls.notes, { preserveScroll: true, onSuccess: () => reset() });
    };

    const confirmDelete = () => {
        if (deleting === null) {
            return;
        }

        setRemoving(true);
        router.delete(`${urls.notes}/${deleting.id}`, {
            preserveScroll: true,
            onFinish: () => {
                setRemoving(false);
                setDeleting(null);
            },
        });
    };

    return (
        <div className="flex flex-col gap-4">
            <form onSubmit={submit} aria-label="Add a note" className="flex flex-col items-start gap-3">
                <FormField label="Add a note" htmlFor={bodyId} error={errors.body} className="w-full">
                    <Textarea
                        id={bodyId}
                        rows={3}
                        maxLength={5000}
                        value={data.body}
                        onChange={(event) => setData('body', event.target.value)}
                    />
                </FormField>
                <Button type="submit" variant="outline" disabled={processing || data.body.trim() === ''}>
                    Add note
                </Button>
            </form>

            {workflow.notes.length > 0 && (
                <ul className="flex flex-col gap-3" aria-label="Notes on this vacancy">
                    {workflow.notes.map((note) => (
                        <li key={note.id} className="flex flex-col gap-2 rounded-lg bg-surface-subtle p-4">
                            <p className="max-w-[70ch] whitespace-pre-wrap break-words text-sm leading-6 text-foreground-secondary">
                                {note.body}
                            </p>
                            <div className="flex items-center justify-between gap-3 text-xs leading-5 text-muted-foreground">
                                <span>
                                    <LocalTime value={note.createdAt} />
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="xs"
                                    onClick={() => setDeleting(note)}
                                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                >
                                    Delete<span className="sr-only"> this note</span>
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <ConfirmDialog
                open={deleting !== null}
                title="Delete this note?"
                description="The note is deleted for good. Your status, tags and the rest of the timeline are not affected."
                confirmLabel="Delete note"
                processing={removing}
                onConfirm={confirmDelete}
                onCancel={() => setDeleting(null)}
            />
        </div>
    );
}

function Timeline({ events }: { events: WorkflowEvent[] }) {
    if (events.length === 0) {
        return (
            <p className="text-sm leading-6 text-muted-foreground">
                No status changes yet. Every change you make is recorded here and cannot be edited.
            </p>
        );
    }

    return (
        <ol className="flex flex-col gap-3" aria-label="Status timeline, newest first">
            {events.map((event) => (
                <li key={event.id} className="flex flex-col gap-1 text-sm leading-6">
                    <div>
                        <span className="font-medium text-foreground">
                            {event.fromLabel} <span aria-hidden="true">→</span>
                            <span className="sr-only"> to </span> {event.toLabel}
                        </span>
                        <span className="text-muted-foreground">
                            {' '}
                            · {originLabels[event.origin]} · <LocalTime value={event.occurredAt} />
                        </span>
                    </div>
                    {event.reason !== null && (
                        <p className="max-w-[70ch] whitespace-pre-wrap break-words text-foreground-secondary">{event.reason}</p>
                    )}
                </li>
            ))}
        </ol>
    );
}

/**
 * The user's private workflow of one vacancy: status and the moves the rules allow, restore, follow-up, tags, notes and
 * the immutable timeline. Nothing here is shared with a source or copied onto the listing.
 */
export default function WorkflowPanel({ workflow, urls, sources }: { workflow: ClusterWorkflow; urls: WorkflowUrls; sources: ApplicationSource[] }) {
    const sourceName = sources.find((source) => source.listingId === workflow.appliedListingId)?.sourceName ?? null;

    return (
        <section aria-labelledby="workflow-heading" className="@container flex flex-col gap-6 rounded-xl border border-border bg-card p-5">
            <div className="flex flex-col gap-2">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="workflow-heading" className="text-xl leading-7 font-semibold text-foreground">
                        Your workflow
                    </h2>
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <WorkflowStatusBadge status={workflow.statusLabel} />
                        {workflow.savedAt !== null && (
                            <span className="text-xs text-muted-foreground">
                                saved <LocalTime value={workflow.savedAt} />
                            </span>
                        )}
                        {workflow.appliedAt !== null && (
                            <span className="text-xs text-muted-foreground">
                                applied <LocalTime value={workflow.appliedAt} />
                                {sourceName !== null && ` through ${sourceName}`}
                            </span>
                        )}
                    </div>
                </div>
                <p className="text-sm leading-6 text-muted-foreground">
                    Private to you. It stays with this vacancy even when a source removes the listing.
                </p>
            </div>

            {workflow.restoreTo !== null && (
                <Alert variant="info">
                    <AlertDescription className="flex flex-wrap items-center justify-between gap-3">
                        <span>
                            This vacancy is {workflow.statusLabel.toLowerCase()}, so it is hidden from the feed. Restoring brings it
                            back as {workflow.restoreTo.label.toLowerCase()}.
                        </span>
                        <Button type="button" variant="outline" size="sm" onClick={() => router.post(urls.restore, {}, { preserveScroll: true })}>
                            Restore as {workflow.restoreTo.label.toLowerCase()}
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <StatusForm key={workflow.status} workflow={workflow} urls={urls} sources={sources} />

            {workflow.isApplied && <SentCv cv={workflow.cv} url={urls.cv} />}

            <div className="flex flex-col gap-3 border-t border-border-subtle pt-5">
                <h3 className="text-base font-semibold text-foreground">Follow-up</h3>
                <FollowUpForm key={`${workflow.followUpOn}-${workflow.nextAction}`} workflow={workflow} urls={urls} />
            </div>

            <div className="flex flex-col gap-3 border-t border-border-subtle pt-5">
                <h3 className="text-base font-semibold text-foreground">Tags</h3>
                <Tags workflow={workflow} urls={urls} />
            </div>

            <div className="flex flex-col gap-3 border-t border-border-subtle pt-5">
                <h3 className="text-base font-semibold text-foreground">Notes</h3>
                <Notes workflow={workflow} urls={urls} />
            </div>

            <div className="flex flex-col gap-3 border-t border-border-subtle pt-5">
                <h3 className="text-base font-semibold text-foreground">Timeline</h3>
                <Timeline events={workflow.events} />
            </div>
        </section>
    );
}
