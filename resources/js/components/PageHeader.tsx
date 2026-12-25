import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useActiveNavigation } from '@/lib/navigation';

type PageHeaderProps = {
    title: ReactNode;
    description?: ReactNode;
    /** The page's navigation icon. Not drawn: the sidebar already shows it beside the current page. */
    icon?: LucideIcon;
    /** The label above the title; the page's navigation group unless given. */
    eyebrow?: ReactNode;
    /** Buttons or links shown at the right of the title. */
    actions?: ReactNode;
    /** Extra content under the description, such as badges. */
    children?: ReactNode;
};

/**
 * The page's single h1 under its eyebrow, with a short description and actions.
 */
export default function PageHeader({ title, description, eyebrow, actions, children }: PageHeaderProps) {
    const active = useActiveNavigation();
    const label = eyebrow ?? active?.group.label;

    return (
        <header className="flex flex-wrap items-end justify-between gap-x-8 gap-y-5">
            <div className="flex min-w-0 flex-1 basis-80 flex-col gap-2 md:basis-lg">
                {label !== undefined && <p className="eyebrow">{label}</p>}
                <h1 className="text-3xl font-normal tracking-[-0.025em] text-balance break-words text-foreground sm:text-4xl">{title}</h1>
                {description !== undefined && (
                    <p className="max-w-3xl text-sm leading-6 text-pretty text-foreground-secondary">{description}</p>
                )}
                {children}
            </div>
            {actions !== undefined && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </header>
    );
}
