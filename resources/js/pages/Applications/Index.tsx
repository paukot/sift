import { Head, Link, router, useForm } from '@inertiajs/react';
import { ExternalLink, Pencil, Plus, Send, SearchX, Trash2 } from 'lucide-react';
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
import type { ApplicationRow, ApplicationsIndexPageProps, FeedOption } from '@/contracts/pages';

const LOOKALIKE_DELAY_MS = 400;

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

export default function ApplicationsIndex({ filters, sort, stages, rows, lookalike, today, urls }: ApplicationsIndexPageProps) {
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
                description="Everything you applied to: vacancies from your feed and the ones you enter yourself."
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
                        Mark a vacancy in your feed as applied, or add one you found elsewhere.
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
                                    {row.kind === 'manual' && (
                                        <div className="flex justify-end gap-1">
                                            <Button type="button" variant="ghost" size="icon-sm" onClick={() => edit(row)} aria-label={`Edit ${row.title}`}>
                                                <Pencil aria-hidden="true" />
                                            </Button>
                                            <Button type="button" variant="ghost" size="icon-sm" onClick={() => setDeleting(row)} aria-label={`Delete ${row.title}`}>
                                                <Trash2 aria-hidden="true" />
                                            </Button>
                                        </div>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </DataTable>
            )}

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="overflow-y-auto">
                    <SheetHeader>
                        <SheetTitle>{editing === null ? 'Add application' : 'Edit application'}</SheetTitle>
                        <SheetDescription>An application you made to a vacancy Sift does not list.</SheetDescription>
                    </SheetHeader>
                    <EntryForm
                        row={editing}
                        today={today}
                        storeUrl={urls.store}
                        stages={stages}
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
