import { router, usePage } from '@inertiajs/react';
import { Ban, LoaderCircle, Undo2 } from 'lucide-react';
import { type FormEvent, useId, useState } from 'react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { EmployerBlock } from '@/contracts/pages';

type BlockCompanyControlProps = {
    /** Null when the employer is not known; then there is nothing to block. */
    employerId: string | null;
    employerName: string | null;
    block: EmployerBlock | null;
    /** `link` sits inside a table cell or a card; `button` beside other page actions. */
    appearance?: 'link' | 'button';
};

/**
 * Blocks a company, with an optional reason, or unblocks it again.
 */
export default function BlockCompanyControl({ employerId, employerName, block, appearance = 'link' }: BlockCompanyControlProps) {
    const { nav } = usePage().props;
    const reasonId = useId();
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');
    const [processing, setProcessing] = useState(false);

    if (employerId === null) {
        return null;
    }

    const name = employerName ?? 'this company';
    const visit = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };
    const trigger =
        appearance === 'link'
            ? ({ variant: 'ghost', size: 'sm', className: 'text-muted-foreground hover:text-foreground' } as const)
            : ({ variant: 'outline', size: 'default', className: undefined } as const);

    if (block !== null) {
        return (
            <Button type="button" {...trigger} disabled={processing} onClick={() => router.delete(block.unblockUrl, visit)}>
                <Undo2 aria-hidden="true" />
                Unblock company
            </Button>
        );
    }

    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.post(
            nav.blockedCompanies,
            { employer_id: employerId, reason },
            {
                ...visit,
                onSuccess: () => {
                    setOpen(false);
                    setReason('');
                },
            },
        );
    };

    return (
        <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogTrigger asChild>
                <Button type="button" {...trigger}>
                    <Ban aria-hidden="true" />
                    Block company
                    <span className="sr-only"> {name}</span>
                </Button>
            </AlertDialogTrigger>
            <AlertDialogContent>
                <form onSubmit={submit} className="contents">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Block {name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Its listings are hidden from the Feed, Listings and the Dashboard, and it sends no alerts. Sift keeps
                            collecting them, and you can unblock at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor={reasonId}>Reason (optional)</Label>
                        <Input
                            id={reasonId}
                            value={reason}
                            maxLength={500}
                            placeholder="e.g. fake listings"
                            onChange={(event) => setReason(event.target.value)}
                        />
                    </div>
                    <AlertDialogFooter>
                        <AlertDialogCancel type="button">Cancel</AlertDialogCancel>
                        <Button type="submit" variant="destructive" disabled={processing}>
                            {processing && <LoaderCircle className="animate-spin" aria-hidden="true" />}
                            Block company
                        </Button>
                    </AlertDialogFooter>
                </form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
