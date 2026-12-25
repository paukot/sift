import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, ShieldAlert, ShieldCheck } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import DataTable from '@/components/DataTable';
import EmptyState from '@/components/EmptyState';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import Pagination from '@/components/Pagination';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { QuarantineIndexPageProps, QuarantineRecordItem } from '@/contracts/pages';

function DiscardDialog({
    record,
    onClose,
}: {
    record: QuarantineRecordItem | null;
    onClose: () => void;
}) {
    const noteId = useId();
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        note: '',
    });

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
        <Dialog open={record !== null} onOpenChange={(open) => !open && handleCancel()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Discard quarantine record?</DialogTitle>
                    {record !== null && (
                        <DialogDescription>
                            Discarding closes <span className="font-mono text-foreground">{record.reasonCode}</span> from{' '}
                            {record.sourceName}
                            {record.externalId !== null ? ` (${record.externalId})` : ''}. Future identical failures will open a
                            new entry.
                        </DialogDescription>
                    )}
                </DialogHeader>

                <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                    <FormField label="Reason note" htmlFor={noteId} error={errors.note} required>
                        <Textarea
                            id={noteId}
                            name="note"
                            rows={3}
                            required
                            minLength={3}
                            maxLength={500}
                            value={data.note}
                            onChange={(event) => setData('note', event.target.value)}
                            placeholder="Why is this failure safe to discard?"
                            aria-invalid={errors.note !== undefined}
                        />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={handleCancel}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="destructive" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                            {processing ? 'Discarding…' : 'Discard record'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function QuarantineIndex({ selectedSource, totalOpen, sources, records }: QuarantineIndexPageProps) {
    const { auth, nav } = usePage().props;
    const timezone = auth.user?.timezone ?? 'UTC';
    const [discardTarget, setDiscardTarget] = useState<QuarantineRecordItem | null>(null);

    const perPage = String(records.pagination.perPage);

    const handleSourceChange = (sourceCode: string) => {
        const query = sourceCode === '' ? { per_page: perPage } : { source: sourceCode, per_page: perPage };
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
                    <div className="flex items-center gap-2.5">
                        <Label htmlFor="quarantine-source-filter" className="text-muted-foreground">
                            Source
                        </Label>
                        <NativeSelect
                            id="quarantine-source-filter"
                            name="source"
                            value={selectedSource}
                            onChange={(event) => handleSourceChange(event.target.value)}
                            className="min-w-44"
                        >
                            <NativeSelectOption value="">All sources ({totalOpen})</NativeSelectOption>
                            {sources.map((source) => (
                                <NativeSelectOption key={source.code} value={source.code}>
                                    {source.name} ({source.openCount})
                                </NativeSelectOption>
                            ))}
                        </NativeSelect>
                    </div>
                }
            />

            {records.items.length === 0 ? (
                <EmptyState icon={ShieldCheck} title="No open quarantine records match this filter." />
            ) : (
                <DataTable
                    label="Quarantine records table, scrollable"
                    caption={`Open parse, validation, and identity failures. Times are shown in ${timezone}.`}
                >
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
                            <tr key={record.id}>
                                <th scope="row">
                                    {record.urls.source !== null ? (
                                        <Link href={record.urls.source} className="link-title">
                                            {record.sourceName}
                                        </Link>
                                    ) : (
                                        <span className="font-medium text-foreground">{record.sourceName}</span>
                                    )}
                                    <div className="mt-0.5 text-xs leading-5 text-muted-foreground">{record.sourceCode}</div>
                                    {record.externalId !== null && (
                                        <div className="mt-0.5 font-mono text-xs leading-5 text-muted-foreground">{record.externalId}</div>
                                    )}
                                </th>
                                <td className="text-xs leading-5">
                                    <div className="font-semibold text-foreground">{record.stage}</div>
                                    <div className="mt-0.5 font-mono text-muted-foreground">{record.reasonCode}</div>
                                    <div className="mt-0.5 text-muted-foreground">{record.failureCategory}</div>
                                </td>
                                <td className="text-xs leading-5">
                                    <p className="max-w-md text-sm leading-6 text-foreground-secondary">{record.message}</p>
                                    <p className="mt-1 font-mono text-muted-foreground">Run {record.runId}</p>
                                    {Object.keys(record.context).length > 0 && (
                                        <dl className="mt-2 flex max-w-md flex-wrap gap-x-3 gap-y-1 rounded-sm bg-surface-subtle px-3 py-2 font-mono text-muted-foreground">
                                            {Object.entries(record.context).map(([key, value]) => (
                                                <div key={key} className="flex gap-1">
                                                    <dt>{key}:</dt>
                                                    <dd className="min-w-0 break-all text-foreground-secondary">{value}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                </td>
                                <td className="num font-medium text-foreground">{record.occurrences}</td>
                                <td className="text-xs leading-5 whitespace-nowrap text-muted-foreground">
                                    <div>
                                        Last: <LocalTime value={record.lastSeenAt} />
                                    </div>
                                    <div className="mt-1">
                                        First: <LocalTime value={record.firstSeenAt} />
                                    </div>
                                </td>
                                <td>
                                    <Button type="button" variant="outline" size="sm" onClick={() => setDiscardTarget(record)}>
                                        Discard
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </DataTable>
            )}

            <Pagination label="Quarantine pages" pagination={records.pagination} noun="records" preserveScroll />

            <DiscardDialog key={discardTarget?.id ?? 'closed'} record={discardTarget} onClose={() => setDiscardTarget(null)} />
        </>
    );
}
