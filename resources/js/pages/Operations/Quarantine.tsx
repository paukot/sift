import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { type FormEvent, useEffect, useId, useRef, useState } from 'react';
import LocalTime from '@/components/LocalTime';
import type { QuarantineIndexPageProps, QuarantineRecordItem } from '@/contracts/pages';
import { buttonDanger, buttonSecondary, focusRing } from '@/lib/ui';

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
            className="m-auto w-full max-w-md rounded-lg border border-slate-300 bg-white p-6 shadow-xl backdrop:bg-slate-900/40 motion-reduce:transition-none"
        >
            <h2 id={titleId} className="text-lg font-semibold text-slate-900">
                Discard quarantine record?
            </h2>
            {record !== null && (
                <p className="mt-2 text-sm text-slate-700">
                    Discarding closes <span className="font-mono">{record.reasonCode}</span> from {record.sourceName}
                    {record.externalId !== null ? ` (${record.externalId})` : ''}. Future identical failures will open a
                    new entry.
                </p>
            )}

            <form onSubmit={handleSubmit} className="mt-4 flex flex-col gap-4">
                <div>
                    <label htmlFor={noteId} className="block text-xs font-medium uppercase tracking-wide text-slate-700">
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
                        className={`mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm ${focusRing}`}
                    />
                    {errors.note !== undefined && (
                        <p className="mt-1 text-xs font-medium text-red-700" role="alert">
                            {errors.note}
                        </p>
                    )}
                </div>

                <div className="flex justify-end gap-3">
                    <button type="button" autoFocus onClick={handleCancel} className={buttonSecondary}>
                        Cancel
                    </button>
                    <button type="submit" disabled={processing} className={buttonDanger}>
                        {processing ? 'Discarding...' : 'Discard record'}
                    </button>
                </div>
            </form>
        </dialog>
    );
}

export default function QuarantineIndex({ selectedSource, totalOpen, sources, records }: QuarantineIndexPageProps) {
    const { auth, urls } = usePage().props;
    const timezone = auth.user?.timezone ?? 'UTC';
    const [discardTarget, setDiscardTarget] = useState<QuarantineRecordItem | null>(null);

    const handleSourceChange = (sourceCode: string) => {
        const query = sourceCode === '' ? {} : { source: sourceCode };
        router.get(urls.quarantine, query, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <>
            <Head title="Quarantine inbox" />
            <div className="flex flex-wrap items-baseline justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-semibold">Quarantine inbox</h1>
                    <p className="mt-1 text-sm text-slate-700">
                        {totalOpen} open {totalOpen === 1 ? 'record' : 'records'} across all sources. Records auto-resolve
                        when a subsequent fetch commits cleanly.
                    </p>
                </div>

                <div className="flex items-center gap-2">
                    <label htmlFor="quarantine-source-filter" className="text-sm font-medium text-slate-700">
                        Source
                    </label>
                    <select
                        id="quarantine-source-filter"
                        name="source"
                        value={selectedSource}
                        onChange={(event) => handleSourceChange(event.target.value)}
                        className={`rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm ${focusRing}`}
                    >
                        <option value="">All sources ({totalOpen})</option>
                        {sources.map((source) => (
                            <option key={source.code} value={source.code}>
                                {source.name} ({source.openCount})
                            </option>
                        ))}
                    </select>
                </div>
            </div>

            {records.items.length === 0 ? (
                <p className="mt-6 rounded-md border border-slate-200 bg-white p-4 text-sm text-slate-700">
                    No open quarantine records match this filter.
                </p>
            ) : (
                <div
                    role="region"
                    aria-label="Quarantine records table, scrollable"
                    tabIndex={0}
                    className={`mt-6 overflow-x-auto rounded-lg border border-slate-200 bg-white ${focusRing}`}
                >
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <caption className="px-4 py-3 text-left text-sm text-slate-700">
                            Open parse, validation, and identity failures. Times are shown in {timezone}.
                        </caption>
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-700">
                            <tr>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Source &amp; listing
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Stage &amp; reason
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Message &amp; context
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Occurrences
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Seen
                                </th>
                                <th scope="col" className="px-4 py-2 font-medium">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {records.items.map((record) => (
                                <tr key={record.id} className="align-top">
                                    <th scope="row" className="px-4 py-3 text-left font-normal">
                                        {record.urls.source !== null ? (
                                            <Link
                                                href={record.urls.source}
                                                className={`font-medium text-indigo-700 underline ${focusRing}`}
                                            >
                                                {record.sourceName}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">{record.sourceName}</span>
                                        )}
                                        <div className="text-xs text-slate-600">{record.sourceCode}</div>
                                        {record.externalId !== null && (
                                            <div className="mt-1 font-mono text-xs text-slate-700">{record.externalId}</div>
                                        )}
                                    </th>
                                    <td className="px-4 py-3 text-xs">
                                        <div className="font-medium text-slate-900">{record.stage}</div>
                                        <div className="mt-0.5 font-mono text-slate-700">{record.reasonCode}</div>
                                        <div className="mt-0.5 text-slate-600">{record.failureCategory}</div>
                                    </td>
                                    <td className="px-4 py-3 text-xs">
                                        <p className="max-w-md text-slate-900">{record.message}</p>
                                        <p className="mt-1 font-mono text-slate-600">Run {record.runId}</p>
                                        {Object.keys(record.context).length > 0 && (
                                            <dl className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-slate-600">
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
                                    <td className="px-4 py-3 text-xs text-slate-700">
                                        <div>
                                            Last: <LocalTime value={record.lastSeenAt} />
                                        </div>
                                        <div className="mt-1 text-slate-600">
                                            First: <LocalTime value={record.firstSeenAt} />
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <button
                                            type="button"
                                            onClick={() => setDiscardTarget(record)}
                                            className={buttonSecondary}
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
                        <Link href={records.previousUrl} preserveScroll className={buttonSecondary}>
                            Previous page
                        </Link>
                    )}
                    {records.nextUrl !== null && (
                        <Link href={records.nextUrl} preserveScroll className={buttonSecondary}>
                            Next page
                        </Link>
                    )}
                </nav>
            )}

            <DiscardDialog record={discardTarget} onClose={() => setDiscardTarget(null)} />
        </>
    );
}
