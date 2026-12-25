import { CircleCheck } from 'lucide-react';
import { StatusPill } from '@/components/StatusBadges';
import { cn } from '@/lib/utils';

type ScoreTileProps = {
    /** Null when none of the viewer's presets matches. */
    score: number | null;
    size?: 'sm' | 'lg';
    /** Whether the viewer has already applied to the vacancy; the tile then carries an "Applied" badge. */
    applied?: boolean;
    className?: string;
};

/** The tile's tone: strong matches are green, middling ones ink, weak ones recede. The number is always shown. */
function scoreTone(score: number | null): string {
    if (score === null) {
        return 'text-muted-foreground ring-border-subtle';
    }

    if (score >= 80) {
        return 'text-success ring-success/25';
    }

    if (score >= 50) {
        return 'text-foreground ring-border';
    }

    return 'text-muted-foreground ring-border-subtle';
}

/** The badge that tells a vacancy has been applied to, wherever its score is shown. */
export function AppliedBadge({ className }: { className?: string }) {
    return (
        <StatusPill tone="success" icon={CircleCheck} className={className}>
            Applied
        </StatusPill>
    );
}

/** How likely the application is, as the best match score of the viewer's presets, with an "Applied" badge once they have applied. */
export default function ScoreTile({ score, size = 'lg', applied = false, className }: ScoreTileProps) {
    const large = size === 'lg';

    const tile = (
        <div
            className={cn(
                'flex shrink-0 flex-col items-center justify-center rounded-xl text-center ring-1 ring-inset',
                large ? 'w-24 px-2.5 py-2.5' : 'w-16 px-1.5 py-2',
                scoreTone(score),
                className,
            )}
            title={score === null ? 'No preset of yours matches this listing' : `Match score ${score} of 100`}
        >
            <span className={cn('num leading-tight font-medium', large ? 'text-3xl' : 'text-xl')}>{score ?? '—'}</span>
            <span className="text-xs text-muted-foreground">{score === null ? 'no match' : 'score'}</span>
        </div>
    );

    if (!applied) {
        return tile;
    }

    return (
        <div className="flex shrink-0 flex-col items-center gap-1.5">
            {tile}
            <AppliedBadge className={large ? undefined : 'px-2'} />
        </div>
    );
}
