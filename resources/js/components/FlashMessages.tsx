import { usePage } from '@inertiajs/react';

export default function FlashMessages() {
    const { flash } = usePage().props;

    if (flash.success === null && flash.error === null) {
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
        </div>
    );
}
