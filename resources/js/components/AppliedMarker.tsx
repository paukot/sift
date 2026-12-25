import { CircleCheck } from 'lucide-react';

/**
 * Says that the user has already applied, and how, so a vacancy is not applied to twice. `sibling` is for another
 * posting of the same job by the same company.
 */
export default function AppliedMarker({ on, via, sibling = false }: { on: string; via: string | null; sibling?: boolean }) {
    return (
        <p className="flex items-center gap-1.5 text-sm font-medium text-success">
            <CircleCheck className="size-4 shrink-0" aria-hidden="true" />
            <span>
                {sibling ? `You applied to another posting of this job on ${on}` : `Applied on ${on}`}
                {via !== null && ` via ${via}`}
            </span>
        </p>
    );
}
