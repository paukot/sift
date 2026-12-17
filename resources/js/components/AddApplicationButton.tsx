import { Plus } from 'lucide-react';
import { useState } from 'react';
import TrackApplicationForm from '@/components/TrackApplicationForm';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import type { ApplicationTracking, VacancyCandidate } from '@/contracts/pages';

/**
 * Adds the vacancy of a listing to the user's applications. A vacancy that cannot be added says why instead: it is
 * already an application, or dismissed or archived and to be restored first.
 */
export default function AddApplicationButton({ application, tracking }: { application: VacancyCandidate | null; tracking: ApplicationTracking }) {
    const [open, setOpen] = useState(false);

    if (application === null) {
        return null;
    }

    if (!application.isTrackable) {
        return <span className="text-xs text-muted-foreground">{application.reason}</span>;
    }

    return (
        <>
            <Button type="button" variant="outline" size="sm" onClick={() => setOpen(true)} aria-label={`Add ${application.title} to applications`}>
                <Plus aria-hidden="true" />
                Add application
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] max-w-lg overflow-y-auto">
                    <div>
                        <DialogTitle>Add application</DialogTitle>
                        <DialogDescription className="mt-1">{application.title}</DialogDescription>
                    </div>
                    <TrackApplicationForm
                        vacancy={application}
                        today={tracking.today}
                        trackUrl={tracking.trackUrl}
                        stages={tracking.stages}
                        onDone={() => setOpen(false)}
                    />
                </DialogContent>
            </Dialog>
        </>
    );
}
