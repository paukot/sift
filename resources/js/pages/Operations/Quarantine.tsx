import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import EmptyState from '@/components/EmptyState';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import type { QuarantineIndexPageProps, QuarantineRecordItem } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

function DiscardDialog({
    record,
    onClose,
}: {
    record: QuarantineRecordItem | null;
    onClose: () => void;
}) {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const titleId = useId();
    const noteId = useId();
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        note: '',
    });

    useEffect(() => {
        const dialog = dialogRef.current;

        if (dialog === null) {
            return;
        }

        if (record !== null && !dialog.open) {
            clearErrors();
            dialog.showModal();
        }

        if (record === null && dialog.open) {
            dialog.close();
        }
    }, [record, clearErrors]);

    const handleCancel = () => {
        reset();
        clearErrors();
        onClose();
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();

        if (record === null) {
            return;
        }

        post(record.urls.discard, {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            onClose={handleCancel}
            className="m-auto w-full max-w-md rounded-xl border bg-popover p-6 text-popover-foreground shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm motion-reduce:transition-none"
        >
            <h2 id={titleId} className="text-lg font-semibold text-foreground">
                Discard quarantine record?
            </h2>
            {record !== null && (
                <p className="mt-2 text-sm text-muted-foreground">
                    Discarding closes <span className="font-mono">{record.reasonCode}</span> from {record.sourceName}
                    {record.externalId !== null ? ` (${record.externalId})` : ''}. Future identical failures will open a
                    new entry.
                </p>
            )}

            <form onSubmit={handleSubmit} className="mt-4 flex flex-col gap-4">
                <div>
                    <label htmlFor={noteId} className="block text-xs font-medium uppercase tracking-wide text-muted-foreground">
                        Reason note (required)
                    </label>
                    <textarea
                        id={noteId}
                        name="note"
                        rows={3}
                        required
                        minLength={3}
                        maxLength={500}
                        value={data.note}
                        onChange={(event) => setData('note', event.target.value)}
                        placeholder="Why is this failure safe to discard?"
                        className="mt-1 w-full field"
                    />
                    {errors.note !== undefined && (
                        <p className="mt-1 text-xs font-medium text-destructive" role="alert">
                            {errors.note}
                        </p>
                    )}
                </div>

                <div className="flex justify-end gap-3">
                    <button type="button" autoFocus onClick={handleCancel} className={buttonVariants({ variant: 'outline' })}>
                        Cancel
                    </button>
                    <button type="submit" disabled={processing} className={buttonVariants({ variant: 'destructive' })}>
                        {processing ? 'Discarding...' : 'Discard record'}
                    </button>
                </div>
            </form>
        </dialog>
    );
}

export default function QuarantineIndex({ selectedSource, totalOpen, sources, records }: QuarantineIndexPageProps) {
    const { auth, nav } = usePage().props;
    const timezone = auth.user?.timezone ?? 'UTC';
    const [discardTarget, setDiscardTarget] = useState<QuarantineRecordItem | null>(null);

    const handleSourceChange = (sourceCode: string) => {
        const query = sourceCode === '' ? {} : { source: sourceCode };
        router.get(nav.quarantine, query, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <>
            <Head title="Quarantine inbox" />
            <PageHeader
                title="Quarantine inbox"
                icon={ShieldAlert}
                description={`${totalOpen} open ${totalOpen === 1 ? 'record' : 'records'} across all sources. Records auto-resolve when a subsequent fetch commits cleanly.`}
                actions={
                <div className="flex items-center gap-2">
                    <label htmlFor="quarantine-source-filter" className="text-sm font-medium text-muted-foreground">
                        Source
                    </label>
                    <select
                        id="quarantine-source-filter"
                        name="source"
                        value={selectedSource}
                        onChange={(event) => handleSourceChange(event.target.value)}
                        className="field"
                    >
                        <option value="">All sources ({totalOpen})</option>
                        {sources.map((source) => (
                            <option key={source.code} value={source.code}>
                                {source.name} ({source.openCount})
                            </option>
                        ))}
                    </select>
                </div>
                }
            />

            {records.items.length === 0 ? (
                <EmptyState icon={ShieldCheck} title="No open quarantine records match this filter." />
            ) : (
                <div
                    role="region"
                    aria-label="Quarantine records table, scrollable"
                    tabIndex={0}
                    className="relative overflow-x-auto rounded-xl border bg-card"
                >
                    <table className="data-table">
                        <caption>
                            Open parse, validation, and identity failures. Times are shown in {timezone}.
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">Source &amp; listing</th>
                                <th scope="col">Stage &amp; reason</th>
                                <th scope="col">Message &amp; context</th>
                                <th scope="col">Occurrences</th>
                                <th scope="col">Seen</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {records.items.map((record) => (
                                <tr key={record.id} className="align-top">
                                    <th scope="row" className="px-4 py-3 text-left font-normal">
                                        {record.urls.source !== null ? (
                                            <Link
                                                href={record.urls.source}
                                                className="link"
                                            >
                                                {record.sourceName}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">{record.sourceName}</span>
                                        )}
                                        <div className="text-xs text-muted-foreground">{record.sourceCode}</div>
                                        {record.externalId !== null && (
                                            <div className="mt-1 font-mono text-xs text-muted-foreground">{record.externalId}</div>
                                        )}
                                    </th>
                                    <td className="px-4 py-3 text-xs">
                                        <div className="font-medium text-foreground">{record.stage}</div>
                                        <div className="mt-0.5 font-mono text-muted-foreground">{record.reasonCode}</div>
                                        <div className="mt-0.5 text-muted-foreground">{record.failureCategory}</div>
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        <p className="max-w-md text-foreground">{record.message}</p>
                                        <p className="mt-1 font-mono text-muted-foreground">Run {record.runId}</p>
                                        {Object.keys(record.context).length > 0 && (
                                            <dl className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-muted-foreground">
                                                {Object.entries(record.context).map(([key, value]) => (
                                                    <div key={key} className="flex gap-1">
                                                        <dt>{key}:</dt>
                                                        <dd className="font-mono">{value}</dd>
                                                    </div>
                                                ))}
                                            </dl>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 font-medium">{record.occurrences}</td>
                                    <td className="px-4 py-3 text-xs text-muted-foreground">
                                        <div>
                                            Last: <LocalTime value={record.lastSeenAt} />
                                        </div>
                                        <div className="mt-1 text-muted-foreground">
                                            First: <LocalTime value={record.firstSeenAt} />
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <button
                                            type="button"
                                            onClick={() => setDiscardTarget(record)}
                                            className={buttonVariants({ variant: 'outline' })}
                                        >
                                            Discard
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {(records.previousUrl !== null || records.nextUrl !== null) && (
                <nav aria-label="Quarantine pages" className="mt-4 flex gap-3">
                    {records.previousUrl !== null && (
                        <Link href={records.previousUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                            Previous page
                        </Link>
                    )}
                    {records.nextUrl !== null && (
                        <Link href={records.nextUrl} preserveScroll className={buttonVariants({ variant: 'outline' })}>
                            Next page
                        </Link>
                    )}
                </nav>
            )}

            <DiscardDialog record={discardTarget} onClose={() => setDiscardTarget(null)} />
        </>
    );
}
