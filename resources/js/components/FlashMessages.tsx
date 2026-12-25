import { router, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import type { UndoOffer } from '@/contracts/pages';

/**
 * Flash messages from the last action, plus the validation errors Laravel returned for it. Errors are announced
 * immediately (role alert); successes are announced politely (role status). A success that can be taken back carries
 * an Undo button.
 */
export default function FlashMessages() {
    const { flash, errors } = usePage().props;
    const [undoing, setUndoing] = useState(false);
    const errorMessages = Object.values(errors);

    const undo = ({ url, clusters }: UndoOffer) => {
        router.post(url, { clusters }, { preserveScroll: true, onStart: () => setUndoing(true), onFinish: () => setUndoing(false) });
    };

    if (flash.success === null && flash.error === null && errorMessages.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2">
            {flash.success !== null && (
                <Alert role="status" variant="success">
                    <CircleCheck aria-hidden="true" />
                    <AlertTitle className="font-normal">{flash.success}</AlertTitle>
                    {flash.undo !== null && (
                        <Button
                            type="button"
                            variant="outline"
                            size="xs"
                            className="col-start-2 mt-1 w-fit justify-self-start"
                            disabled={undoing}
                            onClick={() => flash.undo !== null && undo(flash.undo)}
                        >
                            <Undo2 aria-hidden="true" />
                            Undo
                        </Button>
                    )}
                </Alert>
            )}
            {flash.error !== null && (
                <Alert variant="destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal">{flash.error}</AlertTitle>
                </Alert>
            )}
            {errorMessages.map((message) => (
                <Alert key={message} variant="destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal">{message}</AlertTitle>
                </Alert>
            ))}
        </div>
    );
}
