import { usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import { Alert, AlertTitle } from '@/components/ui/alert';

/**
 * Flash messages from the last action, plus the validation errors Laravel returned for it. Errors are announced
 * immediately (role alert); successes are announced politely (role status).
 */
export default function FlashMessages() {
    const { flash, errors } = usePage().props;
    const errorMessages = Object.values(errors);

    if (flash.success === null && flash.error === null && errorMessages.length === 0) {
        return null;
    }

    return (
        <div className="mb-6 flex flex-col gap-2">
            {flash.success !== null && (
                <Alert role="status" className="border-success/30 bg-success/10 text-success">
                    <CircleCheck aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">{flash.success}</AlertTitle>
                </Alert>
            )}
            {flash.error !== null && (
                <Alert className="border-destructive/30 bg-destructive/10 text-destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">{flash.error}</AlertTitle>
                </Alert>
            )}
            {errorMessages.map((message) => (
                <Alert key={message} className="border-destructive/30 bg-destructive/10 text-destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">{message}</AlertTitle>
                </Alert>
            ))}
        </div>
    );
}
