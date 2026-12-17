import { cn } from '@/lib/utils';

type ScoreTileProps = {
    /** Null when none of the viewer's presets matches. */
    score: number | null;
    size?: 'sm' | 'lg';
    className?: string;
};

/** The tile's tint: strong matches stand out, weak ones recede. The number is always shown. */
function scoreTone(score: number | null): string {
    if (score === null) {
        return 'bg-muted/50 text-muted-foreground ring-border';
    }

    if (score >= 80) {
        return 'bg-success/12 text-success ring-success/25';
    }

    if (score >= 50) {
        return 'bg-primary/12 text-primary ring-primary/25';
    }

    return 'bg-muted text-muted-foreground ring-border';
}

/** How likely the application is, as the best match score of the viewer's presets. */
export default function ScoreTile({ score, size = 'lg', className }: ScoreTileProps) {
    const large = size === 'lg';

    return (
        <div
            className={cn(
                'flex shrink-0 flex-col items-center justify-center rounded-lg ring-1 ring-inset',
                large ? 'w-24 px-2 py-2.5' : 'w-[4.5rem] px-2 py-1.5',
                scoreTone(score),
                className,
            )}
            title={score === null ? 'No preset of yours matches this listing' : `Match score ${score} of 100`}
        >
            <span className={cn('leading-tight font-semibold tabular-nums', large ? 'text-3xl' : 'text-xl')}>{score ?? '—'}</span>
            <span className="text-[10px] tracking-wide uppercase opacity-80">{score === null ? 'no match' : 'score'}</span>
        </div>
    );
}
