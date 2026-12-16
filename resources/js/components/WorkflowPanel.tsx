import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import LocalTime from '@/components/LocalTime';
import type { ClusterWorkflow, WorkflowEvent, WorkflowNote, WorkflowTag, WorkflowUrls } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

const inputClasses = `mt-1 w-full field`;
const labelClasses = 'block text-xs font-medium uppercase tracking-wide text-muted-foreground';

export type ApplicationSource = {
    listingId: string;
    sourceName: string;
    isLive: boolean;
};

const originLabels: Record<WorkflowEvent['origin'], string> = {
    manual: 'by you',
    bulk: 'in a bulk action',
    restore: 'restored',
    merge: 'on merge',
};

function FieldError({ message }: { message: string | undefined }) {
    return message === undefined ? null : (
        <p role="alert" className="mt-1 text-sm text-destructive">
            {message}
        </p>
    );
}

function StatusForm({ workflow, urls, sources }: { workflow: ClusterWorkflow; urls: WorkflowUrls; sources: ApplicationSource[] }) {
    const statusId = useId();
    const reasonId = useId();
    const dateId = useId();
    const sourceId = useId();
    const { data, setData, post, processing, errors, reset } = useForm({
        status: '',
        reason: '',
        applied_on: '',
        applied_listing_id: '',
    });

    if (workflow.moves.length === 0) {
        return null;
    }

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(urls.status, { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <form onSubmit={submit} aria-label="Change status" className="mt-4 grid gap-3 md:grid-cols-2">
            <div>
                <label htmlFor={statusId} className={labelClasses}>
                    Move to
                </label>
                <select id={statusId} value={data.status} onChange={(event) => setData('status', event.target.value)} required className={inputClasses}>
                    <option value="">Choose a status</option>
                    {workflow.moves.map((move) => (
                        <option key={move.status} value={move.status}>
                            {move.label}
                        </option>
                    ))}
                </select>
                <FieldError message={errors.status} />
            </div>
            <div>
                <label htmlFor={reasonId} className={labelClasses}>
                    Reason (optional)
                </label>
                <input
                    id={reasonId}
                    type="text"
                    maxLength={500}
                    value={data.reason}
                    onChange={(event) => setData('reason', event.target.value)}
                    className={inputClasses}
                />
                <FieldError message={errors.reason} />
            </div>
            {data.status === 'applied' && (
                <>
                    <div>
                        <label htmlFor={dateId} className={labelClasses}>
                            Date you applied (optional)
                        </label>
                        <input
                            id={dateId}
                            type="date"
                            value={data.applied_on}
                            onChange={(event) => setData('applied_on', event.target.value)}
                            className={inputClasses}
                        />
                        <FieldError message={errors.applied_on} />
                    </div>
                    <div>
                        <label htmlFor={sourceId} className={labelClasses}>
                            Applied through (optional)
                        </label>
                        <select
                            id={sourceId}
                            value={data.applied_listing_id}
                            onChange={(event) => setData('applied_listing_id', event.target.value)}
                            className={inputClasses}
                        >
                            <option value="">Not recorded</option>
                            {sources.map((source) => (
                                <option key={source.listingId} value={source.listingId}>
                                    {source.sourceName}
                                    {source.isLive ? '' : ' (no longer listed)'}
                                </option>
                            ))}
                        </select>
                        <FieldError message={errors.applied_listing_id} />
                    </div>
                </>
            )}
            <div className="md:col-span-2">
                <button type="submit" disabled={processing || data.status === ''} className={buttonVariants()}>
                    Change status
                </button>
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
        <form onSubmit={submit} aria-label="Follow-up" className="grid gap-3 md:grid-cols-3">
            <div>
                <label htmlFor={dateId} className={labelClasses}>
                    Follow up on
                </label>
                <input id={dateId} type="date" value={data.follow_up_on} onChange={(event) => setData('follow_up_on', event.target.value)} className={inputClasses} />
                <FieldError message={errors.follow_up_on} />
            </div>
            <div className="md:col-span-2">
                <label htmlFor={actionId} className={labelClasses}>
                    Next action
                </label>
                <input
                    id={actionId}
                    type="text"
                    maxLength={200}
                    value={data.next_action}
                    onChange={(event) => setData('next_action', event.target.value)}
                    className={inputClasses}
                />
                <FieldError message={errors.next_action} />
            </div>
            <div className="flex gap-3 md:col-span-3">
                <button type="submit" disabled={processing} className={buttonVariants({ variant: 'outline' })}>
                    Save follow-up
                </button>
                {(workflow.followUpOn !== null || workflow.nextAction !== null) && (
                    <button type="button" onClick={clear} className={buttonVariants({ variant: 'outline' })}>
                        Clear follow-up
                    </button>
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
        <div>
            {workflow.tags.length === 0 ? (
                <p className="text-sm text-muted-foreground">No tags yet.</p>
            ) : (
                <ul className="flex flex-wrap gap-2" aria-label="Tags on this vacancy">
                    {workflow.tags.map((tag) => (
                        <li key={tag.id} className="inline-flex items-center gap-1 rounded-full border border-input bg-muted/40 py-0.5 pl-2.5 pr-1 text-sm">
                            {tag.name}
                            <button
                                type="button"
                                onClick={() => remove(tag)}
                                aria-label={`Remove the tag ${tag.name}`}
                                className="rounded-full px-1.5 text-muted-foreground hover:bg-muted/50"
                            >
                                <span aria-hidden="true">×</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form onSubmit={submit} aria-label="Add a tag" className="mt-3 flex flex-wrap items-end gap-3">
                <div>
                    <label htmlFor={nameId} className={labelClasses}>
                        Add a tag
                    </label>
                    <input
                        id={nameId}
                        type="text"
                        list={listId}
                        maxLength={40}
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        className={inputClasses}
                    />
                    <datalist id={listId}>
                        {suggestions.map((name) => (
                            <option key={name} value={name} />
                        ))}
                    </datalist>
                </div>
                <button type="submit" disabled={processing || data.name.trim() === ''} className={buttonVariants({ variant: 'outline' })}>
                    Add tag
                </button>
            </form>
            <FieldError message={errors.name} />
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
        <div>
            <form onSubmit={submit} aria-label="Add a note">
                <label htmlFor={bodyId} className={labelClasses}>
                    Add a note
                </label>
                <textarea
                    id={bodyId}
                    rows={3}
                    maxLength={5000}
                    value={data.body}
                    onChange={(event) => setData('body', event.target.value)}
                    className={inputClasses}
                />
                <FieldError message={errors.body} />
                <button type="submit" disabled={processing || data.body.trim() === ''} className={`mt-2 ${buttonVariants({ variant: 'outline' })}`}>
                    Add note
                </button>
            </form>

            {workflow.notes.length > 0 && (
                <ul className="mt-4 flex flex-col gap-3" aria-label="Notes on this vacancy">
                    {workflow.notes.map((note) => (
                        <li key={note.id} className="rounded-md border border-border bg-muted/40 p-3">
                            <p className="whitespace-pre-wrap break-words text-sm text-foreground">{note.body}</p>
                            <p className="mt-2 flex items-center justify-between gap-3 text-xs text-muted-foreground">
                                <span>
                                    <LocalTime value={note.createdAt} />
                                </span>
                                <button type="button" onClick={() => setDeleting(note)} className="text-destructive underline">
                                    Delete<span className="sr-only"> this note</span>
                                </button>
                            </p>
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
        return <p className="text-sm text-muted-foreground">No status changes yet. Every change you make is recorded here and cannot be edited.</p>;
    }

    return (
        <ol className="flex flex-col gap-2" aria-label="Status timeline, newest first">
            {events.map((event) => (
                <li key={event.id} className="text-sm">
                    <span className="font-medium text-foreground">
                        {event.fromLabel} <span aria-hidden="true">→</span>
                        <span className="sr-only"> to </span> {event.toLabel}
                    </span>
                    <span className="text-muted-foreground">
                        {' '}
                        · {originLabels[event.origin]} · <LocalTime value={event.occurredAt} />
                    </span>
                    {event.reason !== null && <p className="mt-0.5 whitespace-pre-wrap break-words text-foreground/90">{event.reason}</p>}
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
        <section aria-labelledby="workflow-heading" className="mt-8 rounded-xl border bg-card p-5">
            <h2 id="workflow-heading" className="text-base font-semibold">
                Your workflow
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">Private to you. It stays with this vacancy even when a source removes the listing.</p>

            <p className="mt-3 text-sm">
                Status: <span className="rounded-full border border-info/30 bg-info/10 px-2 py-0.5 text-xs font-medium text-info">{workflow.statusLabel}</span>
                {workflow.savedAt !== null && (
                    <span className="ml-3 text-muted-foreground">
                        saved <LocalTime value={workflow.savedAt} />
                    </span>
                )}
                {workflow.appliedAt !== null && (
                    <span className="ml-3 text-muted-foreground">
                        applied <LocalTime value={workflow.appliedAt} />
                        {sourceName !== null && ` through ${sourceName}`}
                    </span>
                )}
            </p>

            {workflow.restoreTo !== null && (
                <div className="mt-3">
                    <p className="text-sm text-foreground/90">
                        This vacancy is {workflow.statusLabel.toLowerCase()}, so it is hidden from the feed. Restoring brings it back as {workflow.restoreTo.label.toLowerCase()}.
                    </p>
                    <button type="button" onClick={() => router.post(urls.restore, {}, { preserveScroll: true })} className={`mt-2 ${buttonVariants()}`}>
                        Restore as {workflow.restoreTo.label.toLowerCase()}
                    </button>
                </div>
            )}

            <StatusForm key={workflow.status} workflow={workflow} urls={urls} sources={sources} />

            <h3 className="mt-6 text-sm font-semibold">Follow-up</h3>
            <div className="mt-2">
                <FollowUpForm key={`${workflow.followUpOn}-${workflow.nextAction}`} workflow={workflow} urls={urls} />
            </div>

            <h3 className="mt-6 text-sm font-semibold">Tags</h3>
            <div className="mt-2">
                <Tags workflow={workflow} urls={urls} />
            </div>

            <h3 className="mt-6 text-sm font-semibold">Notes</h3>
            <div className="mt-2">
                <Notes workflow={workflow} urls={urls} />
            </div>

            <h3 className="mt-6 text-sm font-semibold">Timeline</h3>
            <div className="mt-2">
                <Timeline events={workflow.events} />
            </div>
        </section>
    );
}
