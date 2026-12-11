import { usePage } from '@inertiajs/react';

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
                <p role="status" className="rounded-md border border-green-300 bg-green-50 px-4 py-2 text-sm text-green-900">
                    {flash.success}
                </p>
            )}
            {flash.error !== null && (
                <p role="alert" className="rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-900">
                    {flash.error}
                </p>
            )}
            {errorMessages.map((message) => (
                <p key={message} role="alert" className="rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-900">
                    {message}
                </p>
            ))}
        </div>
    );
}
