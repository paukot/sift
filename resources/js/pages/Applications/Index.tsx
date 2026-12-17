import { Head, Link, router, useForm } from '@inertiajs/react';
import { ExternalLink, Pencil, Plus, Search, Send, SearchX, Trash2 } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FieldError from '@/components/FieldError';
import PageHeader from '@/components/PageHeader';
import SortableHeader from '@/components/SortableHeader';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { ApplicationRow, ApplicationsIndexPageProps, FeedOption, VacancyCandidate } from '@/contracts/pages';

const LOOKALIKE_DELAY_MS = 400;
const SEARCH_MIN_LENGTH = 2;

type EntryFields = {
    company: string;
    title: string;
    url: string;
    applied_on: string;
    status: string;
    channel: string;
    follow_up_on: string;
    next_action: string;
    notes: string;
};

const entryFields = (row: ApplicationRow | null, today: string): EntryFields => ({
    company: row?.company ?? '',
    title: row?.title ?? '',
    url: row?.externalUrl ?? '',
    applied_on: row?.appliedOn ?? today,
    status: row?.stage ?? 'applied',
    channel: row?.channel ?? '',
    follow_up_on: row?.followUpOn ?? '',
    next_action: row?.nextAction ?? '',
    notes: row?.note ?? '',
});

/**
 * Adds or changes a hand-entered application. While a new one is typed, the server is asked whether the feed already
 * holds that vacancy, so it can be marked there instead.
 */
function EntryForm({
    row,
    today,
    storeUrl,
    stages,
    lookalike,
    onDone,
}: {
    row: ApplicationRow | null;
    today: string;
    storeUrl: string;
    stages: FeedOption[];
    lookalike: ApplicationsIndexPageProps['lookalike'];
    onDone: () => void;
}) {
    const ids = useId();
    const form = useForm<EntryFields>(entryFields(row, today));
    const timer = useRef<number | undefined>(undefined);
    const [checked, setChecked] = useState(false);
    const { company, title } = form.data;

    useEffect(() => {
        if (row !== null || company.trim() === '' || title.trim() === '') {
            return;
        }

        timer.current = window.setTimeout(() => {
            router.reload({ only: ['lookalike'], data: { company, title }, preserveUrl: true, onSuccess: () => setChecked(true) });
        }, LOOKALIKE_DELAY_MS);

        return () => window.clearTimeout(timer.current);
    }, [row, company, title]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        window.clearTimeout(timer.current);
        const options = { preserveScroll: true, onSuccess: onDone };

        if (row?.urls.update) {
            form.put(row.urls.update, options);

            return;
        }

        form.post(storeUrl, options);
    };

    const text = (name: keyof EntryFields, label: string, props: React.ComponentProps<typeof Input> = {}) => (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={`${ids}-${name}`}>{label}</Label>
            <Input id={`${ids}-${name}`} value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} {...props} />
            <FieldError message={form.errors[name]} />
        </div>
    );

    return (
        <form onSubmit={submit} aria-label={row === null ? 'Add application' : 'Edit application'} className="flex flex-col gap-3 px-4 pb-6">
            {text('company', 'Company', { required: true, maxLength: 200 })}
            {text('title', 'Job title', { required: true, maxLength: 200 })}
            <div role="status">
                {row === null && checked && lookalike !== null && (
                    <p className="rounded-lg border border-warning/30 bg-warning/10 p-3 text-sm">
                        This looks like {lookalike.title} at {lookalike.company} in your feed.{' '}
                        <Link href={lookalike.url} className="link">
                            Mark that one instead
                        </Link>
                        ?
                    </p>
                )}
            </div>
            {text('url', 'Link (optional)', { type: 'url', maxLength: 2048, placeholder: 'https://' })}
            {text('applied_on', 'Applied on', { type: 'date', required: true, max: today })}
            <div className="flex flex-col gap-1.5">
                <Label htmlFor={`${ids}-status`}>Stage</Label>
                <NativeSelect id={`${ids}-status`} value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                    {stages.map((stage) => (
                        <option key={stage.value} value={stage.value}>
                            {stage.label}
                        </option>
                    ))}
                </NativeSelect>
                <FieldError message={form.errors.status} />
            </div>
            {text('channel', 'Channel (optional)', { maxLength: 60, placeholder: 'LinkedIn, referral…' })}
            {text('follow_up_on', 'Follow up on (optional)', { type: 'date' })}
            {text('next_action', 'Next action (optional)', { maxLength: 200 })}
            <div className="flex flex-col gap-1.5">
                <Label htmlFor={`${ids}-notes`}>Notes (optional)</Label>
                <textarea
                    id={`${ids}-notes`}
                    rows={4}
                    maxLength={5000}
                    value={form.data.notes}
                    onChange={(event) => form.setData('notes', event.target.value)}
                    className="field w-full"
                />
                <FieldError message={form.errors.notes} />
            </div>
            <Button type="submit" disabled={form.processing}>
                {row === null ? 'Add application' : 'Save changes'}
            </Button>
        </form>
    );
}

type TrackFields = {
    cluster_id: string;
    applied_on: string;
    applied_listing_id: string;
    status: string;
    follow_up_on: string;
    next_action: string;
    notes: string;
};

/**
 * Records an application to a fetched vacancy the user picked: the date, the board it was sent through, the stage and
 * the first follow-up and note. Sift keeps it as a vacancy of its own, so its page, timeline and tags work as usual.
 */
function TrackForm({
    vacancy,
    today,
    trackUrl,
    stages,
    onBack,
    onDone,
}: {
    vacancy: VacancyCandidate;
    today: string;
    trackUrl: string;
    stages: FeedOption[];
    onBack: () => void;
    onDone: () => void;
}) {
    const ids = useId();
    const form = useForm<TrackFields>({
        cluster_id: vacancy.clusterId,
        applied_on: today,
        applied_listing_id: vacancy.boards.find((board) => board.isLive)?.listingId ?? '',
        status: 'applied',
        follow_up_on: '',
        next_action: '',
        notes: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(trackUrl, { preserveScroll: true, onSuccess: onDone });
    };

    const text = (name: keyof TrackFields, label: string, props: React.ComponentProps<typeof Input> = {}) => (
        <div className="flex flex-col gap-1.5">
            <Label htmlFor={`${ids}-${name}`}>{label}</Label>
            <Input id={`${ids}-${name}`} value={form.data[name]} onChange={(event) => form.setData(name, event.target.value)} {...props} />
            <FieldError message={form.errors[name]} />
        </div>
    );

    return (
        <form onSubmit={submit} aria-label="Add application from a fetched vacancy" className="flex flex-col gap-3 px-4 pb-6">
            <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="font-medium">{vacancy.title}</div>
                <div className="text-xs text-muted-foreground">{vacancy.company ?? 'Employer unknown'}</div>
                <button type="button" onClick={onBack} className="link mt-1 text-xs">
                    Pick another vacancy
                </button>
            </div>
            <FieldError message={form.errors.cluster_id} />
            {text('applied_on', 'Applied on', { type: 'date', required: true, max: today })}
            <div className="flex flex-col gap-1.5">
                <Label htmlFor={`${ids}-board`}>Applied through</Label>
                <NativeSelect id={`${ids}-board`} value={form.data.applied_listing_id} onChange={(event) => form.setData('applied_listing_id', event.target.value)}>
                    <option value="">Not recorded</option>
                    {vacancy.boards.map((board) => (
                        <option key={board.listingId} value={board.listingId}>
                            {board.sourceName}
                            {board.isLive ? '' : ' (no longer listed)'}
                        </option>
                    ))}
                </NativeSelect>
                <FieldError message={form.errors.applied_listing_id} />
            </div>
            <div className="flex flex-col gap-1.5">
                <Label htmlFor={`${ids}-status`}>Stage</Label>
                <NativeSelect id={`${ids}-status`} value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                    {stages.map((stage) => (
                        <option key={stage.value} value={stage.value}>
                            {stage.label}
                        </option>
                    ))}
                </NativeSelect>
                <FieldError message={form.errors.status} />
            </div>
            {text('follow_up_on', 'Follow up on (optional)', { type: 'date' })}
            {text('next_action', 'Next action (optional)', { maxLength: 200 })}
            <div className="flex flex-col gap-1.5">
                <Label htmlFor={`${ids}-notes`}>Note (optional)</Label>
                <textarea
                    id={`${ids}-notes`}
                    rows={3}
                    maxLength={5000}
                    value={form.data.notes}
                    onChange={(event) => form.setData('notes', event.target.value)}
                    className="field w-full"
                />
                <FieldError message={form.errors.notes} />
            </div>
            <Button type="submit" disabled={form.processing}>
                Add application
            </Button>
        </form>
    );
}

/**
 * Searches everything Sift has fetched, not only the user's feed, so a vacancy that matched no preset can be tracked too.
 */
function VacancyPicker({
    candidates,
    onPick,
    onManual,
}: {
    candidates: VacancyCandidate[];
    onPick: (vacancy: VacancyCandidate) => void;
    onManual: () => void;
}) {
    const searchId = useId();
    const [text, setText] = useState('');
    const [answered, setAnswered] = useState('');
    const query = text.trim();
    const ready = query.length >= SEARCH_MIN_LENGTH;

    useEffect(() => {
        if (!ready) {
            return;
        }

        const timer = window.setTimeout(() => {
            router.reload({ only: ['candidates'], data: { find: query }, preserveUrl: true, onSuccess: () => setAnswered(query) });
        }, LOOKALIKE_DELAY_MS);

        return () => window.clearTimeout(timer);
    }, [ready, query]);

    return (
        <div className="flex flex-col gap-3 px-4 pb-6">
            <div className="flex flex-col gap-1.5">
                <Label htmlFor={searchId}>Find a fetched vacancy</Label>
                <div className="relative">
                    <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input
                        id={searchId}
                        type="search"
                        className="pl-8"
                        placeholder="Job title or company"
                        value={text}
                        onChange={(event) => setText(event.target.value)}
                        autoComplete="off"
                    />
                </div>
            </div>
            <div role="status" aria-live="polite">
                {ready && answered === query && candidates.length === 0 && (
                    <p className="text-sm text-muted-foreground">Nothing fetched matches “{query}”. Try fewer words, or enter it by hand.</p>
                )}
            </div>
            {ready && answered === query && candidates.length > 0 && (
                <ul className="flex flex-col gap-2" aria-label="Fetched vacancies">
                    {candidates.map((vacancy) => (
                        <li key={vacancy.clusterId}>
                            <button
                                type="button"
                                disabled={!vacancy.isTrackable}
                                onClick={() => onPick(vacancy)}
                                className="w-full rounded-lg border p-3 text-left text-sm hover:bg-muted/50 disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <span className="block font-medium">{vacancy.title}</span>
                                <span className="block text-xs text-muted-foreground">
                                    {vacancy.company ?? 'Employer unknown'}
                                    {vacancy.boards.length > 0 && ` · ${vacancy.boards.map((board) => board.sourceName).join(', ')}`}
                                </span>
                                {vacancy.reason !== null && <span className="mt-1 block text-xs text-warning">{vacancy.reason}</span>}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <button type="button" onClick={onManual} className="link self-start text-sm">
                Not fetched by Sift? Enter it by hand
            </button>
        </div>
    );
}

/**
 * Follow-up and notes of an application that is a vacancy of Sift. They are the same ones the vacancy page keeps, so a
 * change here shows there and the other way round.
 */
function SiftTrackingForm({ row, onDone }: { row: ApplicationRow; onDone: () => void }) {
    const ids = useId();
    const followUp = useForm({ follow_up_on: row.followUpOn ?? '', next_action: row.nextAction ?? '' });
    const note = useForm({ body: '' });

    const saveFollowUp = (event: FormEvent) => {
        event.preventDefault();

        if (row.urls.followUp !== null) {
            followUp.put(row.urls.followUp, { preserveScroll: true, onSuccess: onDone });
        }
    };

    const addNote = (event: FormEvent) => {
        event.preventDefault();

        if (row.urls.notes !== null) {
            note.post(row.urls.notes, { preserveScroll: true, onSuccess: onDone });
        }
    };

    return (
        <div className="flex flex-col gap-6 px-4 pb-6">
            <form onSubmit={saveFollowUp} aria-label="Follow-up" className="flex flex-col gap-3">
                <div className="flex flex-col gap-1.5">
                    <Label htmlFor={`${ids}-follow-up`}>Follow up on</Label>
                    <Input id={`${ids}-follow-up`} type="date" value={followUp.data.follow_up_on} onChange={(event) => followUp.setData('follow_up_on', event.target.value)} />
                    <FieldError message={followUp.errors.follow_up_on} />
                </div>
                <div className="flex flex-col gap-1.5">
                    <Label htmlFor={`${ids}-action`}>Next action</Label>
                    <Input id={`${ids}-action`} maxLength={200} value={followUp.data.next_action} onChange={(event) => followUp.setData('next_action', event.target.value)} />
                    <FieldError message={followUp.errors.next_action} />
                </div>
                <Button type="submit" disabled={followUp.processing}>
                    Save follow-up
                </Button>
            </form>
            <form onSubmit={addNote} aria-label="Add a note" className="flex flex-col gap-3">
                <div className="flex flex-col gap-1.5">
                    <Label htmlFor={`${ids}-note`}>Add a note</Label>
                    <textarea
                        id={`${ids}-note`}
                        rows={3}
                        maxLength={5000}
                        value={note.data.body}
                        onChange={(event) => note.setData('body', event.target.value)}
                        className="field w-full"
                    />
                    <FieldError message={note.errors.body} />
                </div>
                <Button type="submit" variant="outline" disabled={note.processing || note.data.body.trim() === ''}>
                    Add note
                </Button>
            </form>
            {row.urls.show !== null && (
                <Link href={row.urls.show} className="link text-sm">
                    Open the vacancy for tags, the timeline and its sources
                </Link>
            )}
        </div>
    );
}

/**
 * The sheet's content. A new application starts from a fetched vacancy and falls back to typing it by hand; a manual
 * one is edited in full; a vacancy of Sift is edited through its follow-up and notes.
 */
function ApplicationSheetBody({
    row,
    today,
    urls,
    stages,
    candidates,
    lookalike,
    onDone,
}: {
    row: ApplicationRow | null;
    today: string;
    urls: ApplicationsIndexPageProps['urls'];
    stages: FeedOption[];
    candidates: VacancyCandidate[];
    lookalike: ApplicationsIndexPageProps['lookalike'];
    onDone: () => void;
}) {
    const [manual, setManual] = useState(false);
    const [picked, setPicked] = useState<VacancyCandidate | null>(null);

    if (row?.kind === 'sift') {
        return <SiftTrackingForm row={row} onDone={onDone} />;
    }

    if (row !== null || manual) {
        return <EntryForm row={row} today={today} storeUrl={urls.store} stages={stages} lookalike={lookalike} onDone={onDone} />;
    }

    if (picked !== null) {
        return <TrackForm vacancy={picked} today={today} trackUrl={urls.track} stages={stages} onBack={() => setPicked(null)} onDone={onDone} />;
    }

    return <VacancyPicker candidates={candidates} onPick={setPicked} onManual={() => setManual(true)} />;
}

function StageSelect({ row, stages }: { row: ApplicationRow; stages: FeedOption[] }) {
    const [busy, setBusy] = useState(false);
    const label = (value: string) => stages.find((stage) => stage.value === value)?.label ?? value;

    const change = (status: string) => {
        router.post(row.urls.stage, { status }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };

    return (
        <NativeSelect
            size="sm"
            className="min-w-32"
            aria-label={`Stage of ${row.title}`}
            value={row.stage}
            disabled={busy || row.moves.length === 0}
            onChange={(event) => change(event.target.value)}
        >
            {[row.stage, ...row.moves].map((value) => (
                <option key={value} value={value}>
                    {label(value)}
                </option>
            ))}
        </NativeSelect>
    );
}

export default function ApplicationsIndex({ filters, sort, stages, rows, lookalike, candidates, today, urls }: ApplicationsIndexPageProps) {
    const stageId = useId();
    const kindId = useId();
    const [editing, setEditing] = useState<ApplicationRow | null>(null);
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState<ApplicationRow | null>(null);
    const [busy, setBusy] = useState(false);
    const filtered = filters.stage !== '' || filters.kind !== '';

    const filter = (next: Partial<typeof filters>) => {
        const query: Record<string, string> = { sort: sort.key, dir: sort.direction };

        for (const [key, value] of Object.entries({ ...filters, ...next })) {
            if (value !== '') {
                query[key] = value;
            }
        }

        router.get(urls.index, query, { preserveState: true, preserveScroll: true, replace: true });
    };

    const edit = (row: ApplicationRow | null) => {
        setEditing(row);
        setOpen(true);
    };

    const remove = () => {
        if (!deleting?.urls.destroy) {
            return;
        }

        router.delete(deleting.urls.destroy, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setDeleting(null);
            },
        });
    };

    const addButton = (
        <Button type="button" onClick={() => edit(null)}>
            <Plus aria-hidden="true" />
            Add application
        </Button>
    );

    return (
        <>
            <Head title="Applications" />
            <PageHeader
                title="Applications"
                icon={Send}
                description="Everything you applied to: vacancies Sift fetched and the ones you enter yourself."
                actions={addButton}
            />

            <div className="flex flex-wrap items-end gap-4 rounded-xl border bg-card p-4">
                <div className="flex flex-col gap-1.5">
                    <Label htmlFor={stageId}>Stage</Label>
                    <NativeSelect id={stageId} value={filters.stage} onChange={(event) => filter({ stage: event.target.value })}>
                        <option value="">Any stage</option>
                        {stages.map((stage) => (
                            <option key={stage.value} value={stage.value}>
                                {stage.label}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
                <div className="flex flex-col gap-1.5">
                    <Label htmlFor={kindId}>Kind</Label>
                    <NativeSelect id={kindId} value={filters.kind} onChange={(event) => filter({ kind: event.target.value })}>
                        <option value="">Sift and manual</option>
                        <option value="sift">Sift</option>
                        <option value="manual">Manual</option>
                    </NativeSelect>
                </div>
                {filtered && (
                    <Link href={urls.index} className={buttonVariants({ variant: 'outline' })}>
                        Clear filters
                    </Link>
                )}
            </div>

            {rows.length === 0 ? (
                filtered ? (
                    <EmptyState className="mt-6" icon={SearchX} title="No applications match these filters." />
                ) : (
                    <EmptyState className="mt-6" icon={Send} title="No applications yet.">
                        Add a vacancy Sift fetched, mark one in your feed as applied, or enter one you found elsewhere.
                    </EmptyState>
                )
            ) : (
                <DataTable label="Applications table, scrollable" className="mt-6">
                    <thead>
                        <tr>
                            <th scope="col">Vacancy</th>
                            <th scope="col">Kind</th>
                            <SortableHeader column="applied" label="Applied" sort={sort} />
                            <SortableHeader column="stage" label="Stage" sort={sort} />
                            <SortableHeader column="follow_up" label="Follow-up" sort={sort} />
                            <th scope="col">Note</th>
                            <th scope="col">
                                <span className="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr key={`${row.kind}-${row.id}`}>
                                <td className="min-w-48">
                                    {row.urls.show !== null ? (
                                        <Link href={row.urls.show} className="link font-medium">
                                            {row.title}
                                        </Link>
                                    ) : row.externalUrl !== null ? (
                                        <a href={row.externalUrl} target="_blank" rel="noopener noreferrer" className="link font-medium">
                                            {row.title}
                                            <ExternalLink className="ml-1 inline size-3.5" aria-hidden="true" />
                                            <span className="sr-only"> (opens in a new tab)</span>
                                        </a>
                                    ) : (
                                        <span className="font-medium">{row.title}</span>
                                    )}
                                    <div className="text-xs text-muted-foreground">{row.company ?? 'Employer unknown'}</div>
                                </td>
                                <td>{row.kind === 'sift' ? 'Sift' : 'Manual'}</td>
                                <td className="whitespace-nowrap">
                                    {row.appliedOn ?? '—'}
                                    {row.channel !== null && <div className="text-xs text-muted-foreground">via {row.channel}</div>}
                                </td>
                                <td>
                                    <StageSelect row={row} stages={stages} />
                                </td>
                                <td>
                                    <span className="whitespace-nowrap">{row.followUpOn ?? '—'}</span>
                                    {row.nextAction !== null && <div className="text-xs text-muted-foreground">{row.nextAction}</div>}
                                </td>
                                <td className="max-w-64 text-xs text-muted-foreground">
                                    {row.note !== null && <p className="line-clamp-2 break-words">{row.note}</p>}
                                </td>
                                <td>
                                    <div className="flex justify-end gap-1">
                                        <Button type="button" variant="ghost" size="icon-sm" onClick={() => edit(row)} aria-label={`Edit ${row.title}`}>
                                            <Pencil aria-hidden="true" />
                                        </Button>
                                        {row.kind === 'manual' && (
                                            <Button type="button" variant="ghost" size="icon-sm" onClick={() => setDeleting(row)} aria-label={`Delete ${row.title}`}>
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

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="overflow-y-auto">
                    <SheetHeader>
                        <SheetTitle>{editing === null ? 'Add application' : editing.kind === 'sift' ? 'Follow-up and notes' : 'Edit application'}</SheetTitle>
                        <SheetDescription>
                            {editing === null
                                ? 'Pick a vacancy Sift fetched, or enter one it does not list.'
                                : editing.kind === 'sift'
                                  ? `${editing.title} at ${editing.company ?? 'an unknown employer'}.`
                                  : 'An application you made to a vacancy Sift does not list.'}
                        </SheetDescription>
                    </SheetHeader>
                    <ApplicationSheetBody
                        key={editing === null ? 'new' : `${editing.kind}-${editing.id}`}
                        row={editing}
                        today={today}
                        urls={urls}
                        stages={stages}
                        candidates={candidates}
                        lookalike={lookalike}
                        onDone={() => setOpen(false)}
                    />
                </SheetContent>
            </Sheet>

            <ConfirmDialog
                open={deleting !== null}
                title="Delete this application?"
                description={`${deleting?.title ?? ''} at ${deleting?.company ?? ''} is removed for good.`}
                confirmLabel="Delete"
                processing={busy}
                onConfirm={remove}
                onCancel={() => setDeleting(null)}
            />
        </>
    );
}
