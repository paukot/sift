import { CircleCheck, CircleDot, CircleX, type LucideIcon, TriangleAlert } from 'lucide-react';
import { type BadgeTone, StatusPill } from '@/components/StatusBadges';
import type { PreviewReason, ReasonSeverity } from '@/contracts/pages';

const severityStyles: Record<ReasonSeverity, { label: string; icon: LucideIcon; tone: BadgeTone }> = {
    hard_failure: { label: 'Excludes', icon: CircleX, tone: 'danger' },
    penalty: { label: 'Lowers score', icon: TriangleAlert, tone: 'warning' },
    match: { label: 'Matches', icon: CircleCheck, tone: 'success' },
    note: { label: 'Note', icon: CircleDot, tone: 'neutral' },
};

/**
 * One reason of a match explanation: what it did (always spelled out, never colour alone), the readable label, the
 * stable code for reference and the exact evidence it was based on.
 */
export default function ReasonLine({ reason }: { reason: PreviewReason }) {
    const style = severityStyles[reason.severity];

    return (
        <li className="flex items-start gap-3 text-sm leading-6">
            <span className="flex w-28 shrink-0">
                <StatusPill tone={style.tone} icon={style.icon}>
                    {style.label}
                </StatusPill>
            </span>
            <span className="flex min-w-0 flex-wrap items-baseline gap-x-2">
                <span className="font-medium text-foreground">{reason.label}</span>
                {reason.evidence.length > 0 && (
                    <span className="text-foreground-secondary">
                        {reason.evidence.map((entry) => `${entry.key}: ${entry.value}`).join(' · ')}
                    </span>
                )}
                <span className="num text-xs text-muted-foreground">{reason.code}</span>
            </span>
        </li>
    );
}
