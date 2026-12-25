import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, FileText, Pencil, Plus, Search, SearchX, Send, Trash2, TriangleAlert } from 'lucide-react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import ConfirmDialog from '@/components/ConfirmDialog';
import CvSelect, { SentCv, useDefaultCv } from '@/components/CvSelect';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FormField from '@/components/FormField';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import SectionHeader from '@/components/SectionHeader';
import SortableHeader from '@/components/SortableHeader';
import { StatusPill } from '@/components/StatusBadges';
import TrackApplicationForm from '@/components/TrackApplicationForm';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { ApplicationRow, ApplicationsIndexPageProps, CvResult, FeedOption, VacancyCandidate } from '@/contracts/pages';
import { suggestedFollowUp } from '@/lib/followUp';
import { cn } from '@/lib/utils';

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
    cv_id: string;
};

const entryFields = (row: ApplicationRow | null, today: string, followUpDays: number | null, defaultCv: string): EntryFields => ({
    company: row?.company ?? '',
    title: row?.title ?? '',
    url: row?.externalUrl ?? '',
    applied_on: row?.appliedOn ?? today,
    status: row?.stage ?? 'applied',
    channel: row?.channel ?? '',
    follow_up_on: row === null ? suggestedFollowUp({ applied_on: today, status: 'applied' }, today, followUpDays) : (row.followUpOn ?? ''),
    next_action: row?.nextAction ?? '',
    notes: row?.note ?? '',
    cv_id: row === null ? defaultCv : (row.cv?.id ?? ''),
});

/**
 * Adds or changes a hand-entered application. While a new one is typed, the server is asked whether the feed already
 * holds that vacancy, so it can be marked there instead.
 */
function EntryForm({
    row,
    today,
    followUpDays,
    storeUrl,
    stages,
    lookalike,
    onDone,
}: {
    row: ApplicationRow | null;
    today: string;
    followUpDays: number | null;
    storeUrl: string;
    stages: FeedOption[];
    lookalike: ApplicationsIndexPageProps['lookalike'];
    onDone: () => void;
}) {
    const ids = useId();
    const form = useForm<EntryFields>(entryFields(row, today, followUpDays, useDefaultCv()));
    const timer = useRef<number | undefined>(undefined);
    const [checked, setChecked] = useState(false);
    // An application that is already recorded keeps the follow-up it has.
    const [followUpChosen, setFollowUpChosen] = useState(row !== null);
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

    const change = (name: keyof EntryFields, value: string) => {
        setFollowUpChosen((chosen) => chosen || name === 'follow_up_on');
        form.setData((data) => {
            const next = { ...data, [name]: value };

            return followUpChosen || name === 'follow_up_on' ? next : { ...next, follow_up_on: suggestedFollowUp(next, today, followUpDays) };
        });
    };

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
        <FormField label={label} htmlFor={`${ids}-${name}`} error={form.errors[name]} required={props.required}>
            <Input
                id={`${ids}-${name}`}
                value={form.data[name]}
                onChange={(event) => change(name, event.target.value)}
                aria-invalid={form.errors[name] !== undefined}
                {...props}
            />
        </FormField>
    );

    return (
        <form onSubmit={submit} aria-label={row === null ? 'Add application' : 'Edit application'} className="flex flex-col gap-4">
            {text('company', 'Company', { required: true, maxLength: 200 })}
            {text('title', 'Job title', { required: true, maxLength: 200 })}
            <div role="status">
                {row === null && checked && lookalike !== null && (
                    <Alert variant="warning">
                        <TriangleAlert aria-hidden="true" />
                        <AlertDescription>
                            This looks like {lookalike.title} at {lookalike.company} in your feed.{' '}
                            <Link href={lookalike.url} className="link">
                                Mark that one instead
                            </Link>
                            ?
                        </AlertDescription>
                    </Alert>
                )}
            </div>
            {text('url', 'Link (optional)', { type: 'url', maxLength: 2048, placeholder: 'https://' })}
            {text('applied_on', 'Applied on', { type: 'date', required: true, max: today })}
            <FormField label="Stage" htmlFor={`${ids}-status`} error={form.errors.status}>
                <NativeSelect
                    id={`${ids}-status`}
                    className="w-full"
                    value={form.data.status}
                    onChange={(event) => change('status', event.target.value)}
                >
                    {stages.map((stage) => (
                        <NativeSelectOption key={stage.value} value={stage.value}>
                            {stage.label}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </FormField>
            <CvSelect value={form.data.cv_id} current={row?.cv} onChange={(value) => form.setData('cv_id', value)} error={form.errors.cv_id} />
            {text('channel', 'Channel (optional)', { maxLength: 60, placeholder: 'LinkedIn, referral…' })}
            {text('follow_up_on', 'Follow up on (optional)', { type: 'date' })}
            {text('next_action', 'Next action (optional)', { maxLength: 200 })}
            <FormField label="Notes (optional)" htmlFor={`${ids}-notes`} error={form.errors.notes}>
                <Textarea
                    id={`${ids}-notes`}
                    rows={4}
                    maxLength={5000}
                    value={form.data.notes}
                    onChange={(event) => form.setData('notes', event.target.value)}
                    aria-invalid={form.errors.notes !== undefined}
                />
            </FormField>
            <Button type="submit" disabled={form.processing}>
                {row === null ? 'Add application' : 'Save changes'}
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
        <div className="flex flex-col gap-4">
            <FormField label="Find a fetched vacancy" htmlFor={searchId}>
                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input
                        id={searchId}
                        type="search"
                        className="pl-9"
                        placeholder="Job title or company"
                        value={text}
                        onChange={(event) => setText(event.target.value)}
                        autoComplete="off"
                    />
                </div>
            </FormField>
            <div role="status" aria-live="polite">
                {ready && answered === query && candidates.length === 0 && (
                    <p className="text-sm leading-6 text-muted-foreground">
                        Nothing fetched matches “{query}”. Try fewer words, or enter it by hand.
                    </p>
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
                                className="w-full rounded-lg border border-border p-3.5 text-left text-sm transition-colors hover:border-primary hover:bg-surface-subtle disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                <span className="block font-medium text-foreground">{vacancy.title}</span>
                                <span className="block text-xs leading-5 text-muted-foreground">
                                    {vacancy.company ?? 'Employer unknown'}
                                    {vacancy.boards.length > 0 && ` · ${vacancy.boards.map((board) => board.sourceName).join(', ')}`}
                                </span>
                                {vacancy.reason !== null && <span className="mt-1 block text-xs leading-5 text-warning">{vacancy.reason}</span>}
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
        <div className="flex flex-col gap-6">
            <form onSubmit={saveFollowUp} aria-label="Follow-up" className="flex flex-col gap-4">
                <FormField label="Follow up on" htmlFor={`${ids}-follow-up`} error={followUp.errors.follow_up_on}>
                    <Input
                        id={`${ids}-follow-up`}
                        type="date"
                        value={followUp.data.follow_up_on}
                        onChange={(event) => followUp.setData('follow_up_on', event.target.value)}
                    />
                </FormField>
                <FormField label="Next action" htmlFor={`${ids}-action`} error={followUp.errors.next_action}>
                    <Input
                        id={`${ids}-action`}
                        maxLength={200}
                        value={followUp.data.next_action}
                        onChange={(event) => followUp.setData('next_action', event.target.value)}
                    />
                </FormField>
                <Button type="submit" disabled={followUp.processing}>
                    Save follow-up
                </Button>
            </form>
            {row.urls.cv !== null && <SentCv cv={row.cv} url={row.urls.cv} />}
            <form onSubmit={addNote} aria-label="Add a note" className="flex flex-col gap-4 border-t border-border-subtle pt-5">
                <FormField label="Add a note" htmlFor={`${ids}-note`} error={note.errors.body}>
                    <Textarea
                        id={`${ids}-note`}
                        rows={3}
                        maxLength={5000}
                        value={note.data.body}
                        onChange={(event) => note.setData('body', event.target.value)}
                        aria-invalid={note.errors.body !== undefined}
                    />
                </FormField>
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
 * The dialog's content. A new application starts from a fetched vacancy and falls back to typing it by hand; a manual
 * one is edited in full; a vacancy of Sift is edited through its follow-up and notes.
 */
function ApplicationDialogBody({
    row,
    today,
    followUpDays,
    urls,
    stages,
    candidates,
    lookalike,
    onDone,
}: {
    row: ApplicationRow | null;
    today: string;
    followUpDays: number | null;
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
        return <EntryForm row={row} today={today} followUpDays={followUpDays} storeUrl={urls.store} stages={stages} lookalike={lookalike} onDone={onDone} />;
    }

    if (picked !== null) {
        return (
            <TrackApplicationForm
                vacancy={picked}
                today={today}
                followUpDays={followUpDays}
                trackUrl={urls.track}
                stages={stages}
                onBack={() => setPicked(null)}
                onDone={onDone}
            />
        );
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
            className="min-w-34"
            aria-label={`Stage of ${row.title}`}
            value={row.stage}
            disabled={busy || row.moves.length === 0}
            onChange={(event) => change(event.target.value)}
        >
            {[row.stage, ...row.moves].map((value) => (
                <NativeSelectOption key={value} value={value}>
                    {label(value)}
                </NativeSelectOption>
            ))}
        </NativeSelect>
    );
}

const MIN_SENT_FOR_SHARE = 10;

function Share({ count, sent }: { count: number; sent: number }) {
    return (
        <td className="num text-right">
            {count}
            {sent >= MIN_SENT_FOR_SHARE && <span className="text-muted-foreground"> ({Math.round((count / sent) * 100)}%)</span>}
        </td>
    );
}

/** What came back per CV version. A share of a handful of applications says nothing, so it appears only from ten. */
function CvResults({ results }: { results: CvResult[] }) {
    return (
        <section aria-labelledby="cv-results-heading" className="flex flex-col gap-4">
            <SectionHeader
                id="cv-results-heading"
                title="Replies by CV"
                description={`A reply is any answer, a rejection included. Percentages appear from ${MIN_SENT_FOR_SHARE} applications.`}
            />
            <DataTable label="Replies by CV table, scrollable" className="max-w-2xl">
                <thead>
                    <tr>
                        <th scope="col">CV</th>
                        <th scope="col" className="text-right">
                            Sent
                        </th>
                        <th scope="col" className="text-right">
                            Replies
                        </th>
                        <th scope="col" className="text-right">
                            Interviews
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {results.map((result) => (
                        <tr key={result.id}>
                            <th scope="row" className="font-medium text-foreground">
                                {result.name}
                            </th>
                            <td className="num text-right">{result.sent}</td>
                            <Share count={result.replies} sent={result.sent} />
                            <Share count={result.interviews} sent={result.sent} />
                        </tr>
                    ))}
                </tbody>
            </DataTable>
        </section>
    );
}

export default function ApplicationsIndex({ filters, sort, stages, rows, pagination, lookalike, candidates, today, followUpDays, cvResults, urls }: ApplicationsIndexPageProps) {
    const { nav } = usePage().props;
    const stageId = useId();
    const kindId = useId();
    const [editing, setEditing] = useState<ApplicationRow | null>(null);
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState<ApplicationRow | null>(null);
    const [busy, setBusy] = useState(false);
    const filtered = filters.stage !== '' || filters.kind !== '';

    const filter = (next: Partial<typeof filters>) => {
        const query: Record<string, string> = { sort: sort.key, dir: sort.direction, per_page: String(pagination.perPage) };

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
                actions={
                    <>
                        <Link href={nav.applicationKit} className={buttonVariants({ variant: 'outline' })}>
                            <FileText aria-hidden="true" />
                            CVs and answers
                        </Link>
                        {addButton}
                    </>
                }
            />

            <div className="flex flex-wrap items-end gap-4">
                <FormField label="Stage" htmlFor={stageId} className="min-w-44">
                    <NativeSelect id={stageId} className="w-full" value={filters.stage} onChange={(event) => filter({ stage: event.target.value })}>
                        <NativeSelectOption value="">Any stage</NativeSelectOption>
                        {stages.map((stage) => (
                            <NativeSelectOption key={stage.value} value={stage.value}>
                                {stage.label}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                </FormField>
                <FormField label="Kind" htmlFor={kindId} className="min-w-44">
                    <NativeSelect id={kindId} className="w-full" value={filters.kind} onChange={(event) => filter({ kind: event.target.value })}>
                        <NativeSelectOption value="">Sift and manual</NativeSelectOption>
                        <NativeSelectOption value="sift">Sift</NativeSelectOption>
                        <NativeSelectOption value="manual">Manual</NativeSelectOption>
                    </NativeSelect>
                </FormField>
                {filtered && (
                    <Link href={urls.index} className={buttonVariants({ variant: 'outline' })}>
                        Clear filters
                    </Link>
                )}
            </div>

            {rows.length === 0 ? (
                filtered ? (
                    <EmptyState icon={SearchX} title="No applications match these filters." />
                ) : (
                    <EmptyState icon={Send} title="No applications yet.">
                        Add a vacancy Sift fetched, mark one in your feed as applied, or enter one you found elsewhere.
                    </EmptyState>
                )
            ) : (
                <DataTable label="Applications table, scrollable">
                    <thead>
                        <tr>
                            <th scope="col">Vacancy</th>
                            <th scope="col">Kind</th>
                            <SortableHeader column="applied" label="Applied" sort={sort} />
                            <SortableHeader column="stage" label="Stage" sort={sort} />
                            <SortableHeader column="quiet" label="Quiet for" sort={sort} firstDirection="desc" />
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
                                        <Link href={row.urls.show} className="link-title">
                                            {row.title}
                                        </Link>
                                    ) : row.externalUrl !== null ? (
                                        <a href={row.externalUrl} target="_blank" rel="noopener noreferrer" className="link-title inline-flex items-center gap-1">
                                            <span>{row.title}</span>
                                            <ExternalLink className="size-3.5" aria-hidden="true" />
                                            <span className="sr-only"> (opens in a new tab)</span>
                                        </a>
                                    ) : (
                                        <span className="font-medium text-foreground">{row.title}</span>
                                    )}
                                    <div className="mt-0.5 text-xs leading-5 text-muted-foreground">{row.company ?? 'Employer unknown'}</div>
                                </td>
                                <td>
                                    <StatusPill tone={row.kind === 'sift' ? 'info' : 'neutral'}>
                                        {row.kind === 'sift' ? 'Sift' : 'Manual'}
                                    </StatusPill>
                                </td>
                                <td className="whitespace-nowrap">
                                    <span className="num text-[13px] text-foreground">{row.appliedOn ?? '—'}</span>
                                    {row.channel !== null && <div className="text-xs leading-5 text-muted-foreground">via {row.channel}</div>}
                                    {row.cv !== null && <div className="max-w-40 truncate text-xs leading-5 text-muted-foreground">with {row.cv.name}</div>}
                                </td>
                                <td>
                                    <StageSelect row={row} stages={stages} />
                                </td>
                                <td className="whitespace-nowrap text-[13px] text-foreground">
                                    {row.quietDays === null ? (
                                        '—'
                                    ) : row.quietDays === 0 ? (
                                        'News today'
                                    ) : (
                                        <>
                                            <span className="num">{row.quietDays}</span> {row.quietDays === 1 ? 'day' : 'days'}
                                        </>
                                    )}
                                </td>
                                <td>
                                    <span className={cn('num text-[13px] whitespace-nowrap', row.followUpOverdue ? 'font-medium text-warning' : 'text-foreground')}>
                                        {row.followUpOn ?? '—'}
                                    </span>
                                    {row.followUpOverdue && <div className="flex items-center gap-1 text-xs leading-5 font-medium text-warning">
                                            <TriangleAlert className="size-3.5" aria-hidden="true" />
                                            Overdue
                                        </div>}
                                    {row.nextAction !== null && <div className="text-xs leading-5 text-muted-foreground">{row.nextAction}</div>}
                                </td>
                                <td className="max-w-64 text-xs leading-5 text-muted-foreground">
                                    {row.note !== null && <p className="line-clamp-2 break-words">{row.note}</p>}
                                </td>
                                <td>
                                    <div className="flex justify-end gap-1">
                                        <Button type="button" variant="ghost" size="icon-sm" onClick={() => edit(row)} aria-label={`Edit ${row.title}`}>
                                            <Pencil aria-hidden="true" />
                                        </Button>
                                        {row.kind === 'manual' && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                onClick={() => setDeleting(row)}
                                                aria-label={`Delete ${row.title}`}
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

            <Pagination label="Applications pages" pagination={pagination} noun="applications" preserveScroll />

            {cvResults.length > 0 && <CvResults results={cvResults} />}

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{editing === null ? 'Add application' : editing.kind === 'sift' ? 'Follow-up, CV and notes' : 'Edit application'}</DialogTitle>
                        <DialogDescription>
                            {editing === null
                                ? 'Pick a vacancy Sift fetched, or enter one it does not list.'
                                : editing.kind === 'sift'
                                  ? `${editing.title} at ${editing.company ?? 'an unknown employer'}.`
                                  : 'An application you made to a vacancy Sift does not list.'}
                        </DialogDescription>
                    </DialogHeader>
                    <ApplicationDialogBody
                        key={editing === null ? 'new' : `${editing.kind}-${editing.id}`}
                        row={editing}
                        today={today}
                        followUpDays={followUpDays}
                        urls={urls}
                        stages={stages}
                        candidates={candidates}
                        lookalike={lookalike}
                        onDone={() => setOpen(false)}
                    />
                </DialogContent>
            </Dialog>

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
