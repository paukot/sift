import { type ReactNode, useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

type PageSection = {
    /** The id of the section's heading (or of the section itself). */
    id: string;
    label: string;
};

type SectionedPageProps = {
    sections: PageSection[];
    /** The sections themselves; a dashed line is drawn between them. */
    children: ReactNode;
};

/** The section being read: the last one whose heading has passed the upper part of the window. */
function useCurrentSection(sections: PageSection[]): string | undefined {
    const ids = sections.map((section) => section.id).join(' ');
    const [current, setCurrent] = useState<string | undefined>(sections[0]?.id);

    useEffect(() => {
        const update = () => {
            const known = ids.split(' ');
            const line = window.innerHeight * 0.3;
            const atEnd = window.scrollY > 0 && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
            const passed = known.filter((id) => (document.getElementById(id)?.getBoundingClientRect().top ?? Infinity) <= line);

            setCurrent(atEnd ? known.at(-1) : (passed.at(-1) ?? known[0]));
        };

        update();
        window.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);

        return () => {
            window.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
        };
    }, [ids]);

    return current;
}

/**
 * A long page of sections with links to each of them: a list that stays in view beside the page on wide screens, and a
 * row above it on narrow ones.
 */
export default function SectionedPage({ sections, children }: SectionedPageProps) {
    const current = useCurrentSection(sections);

    return (
        <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_11rem] xl:gap-10">
            <nav aria-label="On this page" className="side-rail flex flex-col gap-3 xl:col-start-2 xl:row-start-1">
                <p className="eyebrow max-xl:hidden" aria-hidden="true">
                    On this page
                </p>
                <ul className="flex flex-wrap gap-x-5 border-border text-sm max-xl:border-b xl:flex-col xl:border-l">
                    {sections.map((section) => {
                        const active = section.id === current;

                        return (
                            <li key={section.id}>
                                <a
                                    href={`#${section.id}`}
                                    aria-current={active ? 'location' : undefined}
                                    className={cn(
                                        'block border-transparent py-1.5 leading-5 transition-colors outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset max-xl:-mb-px max-xl:border-b-2 xl:-ml-px xl:border-l-2 xl:pl-3.5',
                                        active ? 'border-primary font-medium text-foreground' : 'text-muted-foreground',
                                    )}
                                >
                                    {section.label}
                                </a>
                            </li>
                        );
                    })}
                </ul>
            </nav>
            <div className="section-stack min-w-0 xl:col-start-1 xl:row-start-1">{children}</div>
        </div>
    );
}
