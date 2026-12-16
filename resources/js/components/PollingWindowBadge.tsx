import { Clock, Radio } from 'lucide-react';
import LocalTime from '@/components/LocalTime';
import { StatusPill } from '@/components/StatusBadges';
import type { PollingWindowState } from '@/contracts/pages';

/**
 * Whether the source may be contacted right now. A closed window is the normal state outside working hours, so it is
 * shown in a neutral colour; the state is always spelled out, so colour is never the only signal.
 */
export default function PollingWindowBadge({ state }: { state: PollingWindowState }) {
    if (state.open) {
        return (
            <StatusPill tone="success" icon={Radio}>
                Open now
            </StatusPill>
        );
    }

    return (
        <StatusPill tone="neutral" icon={Clock} className="flex-wrap whitespace-normal">
            Closed, next opening <LocalTime value={state.nextOpeningAt} empty="unknown" />
        </StatusPill>
    );
}
