import { useForm } from '@inertiajs/react';
import { type FormEvent, useId } from 'react';
import FieldError from '@/components/FieldError';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { FeedOption, VacancyCandidate } from '@/contracts/pages';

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
export default function TrackApplicationForm({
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
    onBack?: () => void;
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
        <form onSubmit={submit} aria-label="Add application from a fetched vacancy" className="flex flex-col gap-3">
            <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                <div className="font-medium">{vacancy.title}</div>
                <div className="text-xs text-muted-foreground">{vacancy.company ?? 'Employer unknown'}</div>
                {onBack !== undefined && (
                    <button type="button" onClick={onBack} className="link mt-1 text-xs">
                        Pick another vacancy
                    </button>
                )}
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

