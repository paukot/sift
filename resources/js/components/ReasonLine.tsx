import type { PreviewReason, ReasonSeverity } from '@/contracts/pages';

const severityStyles: Record<ReasonSeverity, { label: string; symbol: string; classes: string }> = {
    hard_failure: { label: 'Excludes', symbol: '✕', classes: 'border-red-300 bg-red-50 text-red-900' },
    penalty: { label: 'Lowers score', symbol: '!', classes: 'border-amber-300 bg-amber-50 text-amber-900' },
    match: { label: 'Matches', symbol: '✓', classes: 'border-green-300 bg-green-50 text-green-900' },
    note: { label: 'Note', symbol: '·', classes: 'border-slate-300 bg-slate-100 text-slate-800' },
};

/**
 * One reason of a match explanation: what it did (always spelled out, never colour alone), the readable label, the
 * stable code for reference and the exact evidence it was based on.
 */
export default function ReasonLine({ reason }: { reason: PreviewReason }) {
    const style = severityStyles[reason.severity];

    return (
        <li className="flex flex-wrap items-baseline gap-2 text-xs">
            <span
                className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 font-medium ${style.classes}`}
            >
                <span aria-hidden="true">{style.symbol}</span>
                {style.label}
            </span>
            <span className="font-medium text-slate-900">{reason.label}</span>
            {reason.evidence.length > 0 && (
                <span className="text-slate-700">
                    {reason.evidence.map((entry) => `${entry.key}: ${entry.value}`).join(' · ')}
                </span>
            )}
            <span className="font-mono text-[11px] text-slate-500">{reason.code}</span>
        </li>
    );
}
