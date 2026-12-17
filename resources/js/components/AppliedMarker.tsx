import { CircleCheck } from 'lucide-react';

/**
 * Says that the user has already applied, and how, so a vacancy is not applied to twice.
 */
export default function AppliedMarker({ on, via }: { on: string; via: string | null }) {
    return (
        <p className="flex items-center gap-1.5 text-sm font-medium text-success">
            <CircleCheck className="size-4 shrink-0" aria-hidden="true" />
            <span>
                Applied on {on}
                {via !== null && ` via ${via}`}
            </span>
        </p>
    );
}
