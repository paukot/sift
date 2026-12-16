import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessages from '@/components/FlashMessages';
import { focusRing } from '@/lib/ui';

type AppLayoutProps = {
    children?: ReactNode;
};

type NavLinkProps = {
    href: string;
    /** Path prefix that marks the link as the current page. */
    activeWhen: (path: string) => boolean;
    children: ReactNode;
};

function NavLink({ href, activeWhen, children }: NavLinkProps) {
    const { url } = usePage();
    const current = activeWhen(url.split('?')[0] ?? url);

    return (
        <Link
            href={href}
            aria-current={current ? 'page' : undefined}
            className={`rounded-md px-2 py-1 hover:bg-slate-100 ${current ? 'font-semibold underline' : ''} ${focusRing}`}
        >
            {children}
        </Link>
    );
}

export default function AppLayout({ children }: AppLayoutProps) {
    const { appName, auth, nav } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col">
            <a
                href="#main-content"
                className={`sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:shadow ${focusRing}`}
            >
                Skip to main content
            </a>

            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-3">
                    <Link href={nav.dashboard} className={`text-lg font-semibold ${focusRing}`}>
                        {appName}
                    </Link>

                    <nav aria-label="Main" className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                        <NavLink href={nav.dashboard} activeWhen={(path) => path === nav.dashboard}>
                            Dashboard
                        </NavLink>
                        <NavLink
                            href={nav.feed}
                            activeWhen={(path) => path.startsWith(nav.feed) || path.startsWith('/clusters')}
                        >
                            Feed
                        </NavLink>
                        <NavLink href={nav.analytics} activeWhen={(path) => path.startsWith(nav.analytics)}>
                            Analytics
                        </NavLink>
                        <NavLink href={nav.duplicates} activeWhen={(path) => path.startsWith(nav.duplicates)}>
                            Duplicates
                        </NavLink>
                        <NavLink href={nav.sources} activeWhen={(path) => path.startsWith(nav.sources)}>
                            Sources health
                        </NavLink>
                        <NavLink href={nav.listings} activeWhen={(path) => path.startsWith(nav.listings)}>
                            Listings
                        </NavLink>
                        <NavLink href={nav.presets} activeWhen={(path) => path.startsWith(nav.presets)}>
                            Presets
                        </NavLink>
                        <NavLink href={nav.notifications} activeWhen={(path) => path.startsWith(nav.notifications)}>
                            Notifications
                        </NavLink>
                        <NavLink href={nav.summaries} activeWhen={(path) => path.startsWith(nav.summaries)}>
                            AI summaries
                        </NavLink>
                        <NavLink href={nav.quarantine} activeWhen={(path) => path.startsWith(nav.quarantine)}>
                            Quarantine
                        </NavLink>
                        <NavLink href={nav.settings} activeWhen={(path) => path.startsWith(nav.settings)}>
                            Settings
                        </NavLink>
                        {auth.user !== null && (
                            <>
                                <span className="text-slate-600">{auth.user.name}</span>
                                <Link
                                    href={nav.logout}
                                    method="post"
                                    as="button"
                                    className={`rounded-md px-2 py-1 hover:bg-slate-100 ${focusRing}`}
                                >
                                    Log out
                                </Link>
                            </>
                        )}
                    </nav>
                </div>
            </header>

            <main id="main-content" tabIndex={-1} className="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
                <FlashMessages />
                {children}
            </main>
        </div>
    );
}
