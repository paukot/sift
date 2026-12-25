import { useForm } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import CvSelect, { useDefaultCv } from '@/components/CvSelect';
import FieldError from '@/components/FieldError';
import FormField from '@/components/FormField';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { FeedOption, VacancyCandidate } from '@/contracts/pages';
import { suggestedFollowUp } from '@/lib/followUp';

type TrackFields = {
    cluster_id: string;
    applied_on: string;
    applied_listing_id: string;
    status: string;
    follow_up_on: string;
    next_action: string;
    notes: string;
    cv_id: string;
};

/**
 * Records an application to a fetched vacancy the user picked: the date, the board it was sent through, the stage and
 * the first follow-up and note. Sift keeps it as a vacancy of its own, so its page, timeline and tags work as usual.
 */
export default function TrackApplicationForm({
    vacancy,
    today,
    followUpDays,
    trackUrl,
    stages,
    onBack,
    onDone,
}: {
    vacancy: VacancyCandidate;
    today: string;
    followUpDays: number | null;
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
        follow_up_on: suggestedFollowUp({ applied_on: today, status: 'applied' }, today, followUpDays),
        next_action: '',
        notes: '',
        cv_id: useDefaultCv(),
    });

    const [followUpChosen, setFollowUpChosen] = useState(false);

    const change = (name: keyof TrackFields, value: string) => {
        setFollowUpChosen((chosen) => chosen || name === 'follow_up_on');
        form.setData((data) => {
            const next = { ...data, [name]: value };

            return followUpChosen || name === 'follow_up_on' ? next : { ...next, follow_up_on: suggestedFollowUp(next, today, followUpDays) };
        });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(trackUrl, { preserveScroll: true, onSuccess: onDone });
    };

    const text = (name: keyof TrackFields, label: string, props: React.ComponentProps<typeof Input> = {}) => (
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
        <form onSubmit={submit} aria-label="Add application from a fetched vacancy" className="flex flex-col gap-4">
            <div className="flex flex-col gap-1 rounded-lg border border-border-subtle bg-surface-subtle p-3.5 text-sm">
                <div className="font-medium text-foreground">{vacancy.title}</div>
                <div className="text-xs leading-5 text-muted-foreground">{vacancy.company ?? 'Employer unknown'}</div>
                {onBack !== undefined && (
                    <button type="button" onClick={onBack} className="link mt-1 w-fit text-xs">
                        Pick another vacancy
                    </button>
                )}
            </div>
            <FieldError message={form.errors.cluster_id} />
            {text('applied_on', 'Applied on', { type: 'date', required: true, max: today })}
            <FormField label="Applied through" htmlFor={`${ids}-board`} error={form.errors.applied_listing_id}>
                <NativeSelect
                    id={`${ids}-board`}
                    className="w-full"
                    value={form.data.applied_listing_id}
                    onChange={(event) => form.setData('applied_listing_id', event.target.value)}
                >
                    <NativeSelectOption value="">Not recorded</NativeSelectOption>
                    {vacancy.boards.map((board) => (
                        <NativeSelectOption key={board.listingId} value={board.listingId}>
                            {board.sourceName}
                            {board.isLive ? '' : ' (no longer listed)'}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </FormField>
            <CvSelect value={form.data.cv_id} onChange={(value) => form.setData('cv_id', value)} error={form.errors.cv_id} />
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
            {text('follow_up_on', 'Follow up on (optional)', { type: 'date' })}
            {text('next_action', 'Next action (optional)', { maxLength: 200 })}
            <FormField label="Note (optional)" htmlFor={`${ids}-notes`} error={form.errors.notes}>
                <Textarea
                    id={`${ids}-notes`}
                    rows={3}
                    maxLength={5000}
                    value={form.data.notes}
                    onChange={(event) => form.setData('notes', event.target.value)}
                    aria-invalid={form.errors.notes !== undefined}
                />
            </FormField>
            <Button type="submit" disabled={form.processing}>
                Add application
            </Button>
        </form>
    );
}
