import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessages from '@/components/FlashMessages';

type AppLayoutProps = {
    children?: ReactNode;
};

const focusRing =
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600';

export default function AppLayout({ children }: AppLayoutProps) {
    const { appName, auth } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col">
            <a
                href="#main-content"
                className={`sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:shadow ${focusRing}`}
            >
                Skip to main content
            </a>

            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
                    <Link href="/" className={`text-lg font-semibold ${focusRing}`}>
                        {appName}
                    </Link>

                    <nav aria-label="Main" className="flex items-center gap-4 text-sm">
                        <Link href="/" className={`rounded-md px-2 py-1 hover:bg-slate-100 ${focusRing}`}>
                            Dashboard
                        </Link>
                        {auth.user !== null && (
                            <>
                                <span className="text-slate-600">{auth.user.name}</span>
                                <Link
                                    href="/logout"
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
