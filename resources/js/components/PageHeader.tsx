import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

type PageHeaderProps = {
    title: ReactNode;
    description?: ReactNode;
    icon?: LucideIcon;
    /** Buttons or links shown at the right of the title. */
    actions?: ReactNode;
    /** Extra content under the description, such as badges. */
    children?: ReactNode;
};

/**
 * The page's single h1, with an optional icon tile, a one-line description and actions.
 */
export default function PageHeader({ title, description, icon: Icon, actions, children }: PageHeaderProps) {
    return (
        <header className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="flex min-w-0 items-start gap-4">
                {Icon !== undefined && (
                    <span className="mt-0.5 hidden size-11 shrink-0 items-center justify-center rounded-xl border border-primary/25 bg-primary/12 text-primary shadow-xs sm:flex">
                        <Icon className="size-5" aria-hidden="true" />
                    </span>
                )}
                <div className="flex min-w-0 flex-col gap-1.5">
                    <h1 className="text-2xl font-semibold tracking-tight leading-tight text-balance text-foreground break-words sm:text-[1.75rem]">
                        {title}
                    </h1>
                    {description !== undefined && (
                        <p className="max-w-3xl text-sm leading-6 text-pretty text-muted-foreground">{description}</p>
                    )}
                    {children}
                </div>
            </div>
            {actions !== undefined && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </header>
    );
}
