import { Link, usePage } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import type { SavedAnswer } from '@/contracts/pages';
import { copyText } from '@/lib/clipboard';
import { cn } from '@/lib/utils';

const FEEDBACK_MS = 2000;

/** Copies one text and says so on the button for a moment. */
export function CopyButton({ text, name }: { text: string; name: string }) {
    const [result, setResult] = useState<'copied' | 'failed' | null>(null);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    const copy = async () => {
        setResult((await copyText(text)) ? 'copied' : 'failed');
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => setResult(null), FEEDBACK_MS);
    };

    return (
        <Button type="button" variant="outline" size="xs" onClick={copy} className="shrink-0">
            {result === 'copied' ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" />}
            <span aria-live="polite">{result === 'copied' ? 'Copied' : result === 'failed' ? 'Not copied' : 'Copy'}</span>
            <span className="sr-only"> {name}</span>
        </Button>
    );
}

/**
 * The user's saved answers, to paste into the application form open beside Sift. Not drawn when there are none.
 */
export default function SavedAnswers({ level, className }: { level: 2 | 3; className?: string }) {
    const { kit, nav } = usePage().props;
    const answers: SavedAnswer[] = kit?.answers ?? [];
    const Heading = level === 2 ? 'h2' : 'h3';

    if (answers.length === 0) {
        return null;
    }

    return (
        <section aria-label="Your answers" className={cn('flex flex-col gap-3', className)}>
            <div className="flex items-center justify-between gap-3">
                <Heading className={level === 2 ? 'text-xl leading-7 font-semibold text-foreground' : 'text-base font-semibold text-foreground'}>
                    Your answers
                </Heading>
                <Link href={nav.applicationKit} className="link inline-flex min-h-6 items-center text-sm">
                    Edit<span className="sr-only"> your answers</span>
                </Link>
            </div>
            <ul className="divide-y divide-border-subtle">
                {answers.map((answer) => (
                    <li key={answer.id} className="flex items-start justify-between gap-4 py-2.5 first:pt-0 last:pb-0">
                        <div className="min-w-0">
                            <p className="text-sm font-medium break-words text-foreground">{answer.label}</p>
                            <p className="line-clamp-2 text-xs leading-5 break-words text-muted-foreground">{answer.body}</p>
                        </div>
                        <CopyButton text={answer.body} name={answer.label} />
                    </li>
                ))}
            </ul>
        </section>
    );
}
