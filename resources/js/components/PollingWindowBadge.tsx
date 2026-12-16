import { Clock, Radio } from 'lucide-react';
import LocalTime from '@/components/LocalTime';
import { ExplainedPill } from '@/components/StatusBadges';
import type { PollingWindowState } from '@/contracts/pages';
import { explain, pollingWindowMeanings } from '@/lib/labels';

/**
 * Whether the source may be contacted right now. A closed window is the normal state outside the collection window, so
 * it is shown in a neutral colour; the state is always spelled out, so colour is never the only signal. A source with
 * no window (null) may be asked at any time.
 */
export default function PollingWindowBadge({ state }: { state: PollingWindowState | null }) {
    if (state === null) {
        return (
            <ExplainedPill tone="success" icon={Radio} explanation={explain(pollingWindowMeanings.anyTime)}>
                Any time
            </ExplainedPill>
        );
    }

    const window = `Window: ${state.description}.`;

    if (state.open) {
        return (
            <ExplainedPill tone="success" icon={Radio} explanation={`${explain(pollingWindowMeanings.open)} ${window}`}>
                Open now
            </ExplainedPill>
        );
    }

    // The opening time has its own tooltip (UTC), so it sits beside the pill rather than inside it.
    return (
        <span className="inline-flex flex-wrap items-center gap-x-1.5 gap-y-1">
            <ExplainedPill tone="neutral" icon={Clock} explanation={`${explain(pollingWindowMeanings.closed)} ${window}`}>
                Closed
            </ExplainedPill>
            <span className="text-xs text-muted-foreground">
                next opening <LocalTime value={state.nextOpeningAt} empty="unknown" />
            </span>
        </span>
    );
}
