import LocalTime from '@/components/LocalTime';
import type { PollingWindowState } from '@/contracts/pages';

/**
 * Whether the source may be contacted right now. A closed window is the normal state outside working hours, so it is
 * shown in a neutral colour; the state is always spelled out, so colour is never the only signal.
 */
export default function PollingWindowBadge({ state }: { state: PollingWindowState }) {
    if (state.open) {
        return (
            <span className="inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-green-300 bg-green-50 px-2 py-0.5 text-xs font-medium text-green-900">
                <span aria-hidden="true">●</span>
                Open now
            </span>
        );
    }

    return (
        <span className="inline-flex flex-wrap items-center gap-1 rounded-full border border-slate-300 bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-800">
            <span aria-hidden="true">○</span>
            Closed, next opening <LocalTime value={state.nextOpeningAt} empty="unknown" />
        </span>
    );
}
