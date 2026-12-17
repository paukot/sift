import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppSidebar from '@/components/AppSidebar';
import FlashMessages from '@/components/FlashMessages';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { Separator } from '@/components/ui/separator';
import { SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useActiveNavigation, useCurrentPath } from '@/lib/navigation';

type AppLayoutProps = {
    children?: ReactNode;
};

/** The sidebar writes its open state to this cookie; reading it back keeps a collapsed rail collapsed after a reload. */
function sidebarStartsOpen(): boolean {
    return typeof document === 'undefined' || !document.cookie.split('; ').includes('sidebar_state=false');
}

function TopBarTrail() {
    const active = useActiveNavigation();
    const path = useCurrentPath();

    if (active === null) {
        return null;
    }

    const onSectionPage = path === active.item.href;

    return (
        <Breadcrumb>
            <BreadcrumbList>
                <BreadcrumbItem className="hidden sm:inline-flex">{active.group.label}</BreadcrumbItem>
                <BreadcrumbSeparator className="hidden sm:inline-flex" />
                <BreadcrumbItem>
                    {onSectionPage ? (
                        <BreadcrumbPage>{active.item.title}</BreadcrumbPage>
                    ) : (
                        <BreadcrumbLink asChild>
                            <Link href={active.item.href}>{active.item.title}</Link>
                        </BreadcrumbLink>
                    )}
                </BreadcrumbItem>
                {!onSectionPage && (
                    <>
                        <BreadcrumbSeparator />
                        <BreadcrumbItem>
                            <BreadcrumbPage>Details</BreadcrumbPage>
                        </BreadcrumbItem>
                    </>
                )}
            </BreadcrumbList>
        </Breadcrumb>
    );
}

export default function AppLayout({ children }: AppLayoutProps) {
    const { appName } = usePage().props;

    return (
        <TooltipProvider delayDuration={300}>
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground"
            >
                Skip to main content
            </a>

            <SidebarProvider defaultOpen={sidebarStartsOpen()}>
                <AppSidebar />

                <div className="flex min-h-svh min-w-0 flex-1 flex-col">
                    <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b border-border bg-background/85 px-4 backdrop-blur-md supports-backdrop-filter:bg-background/70 sm:px-6">
                        <SidebarTrigger className="-ml-1" />
                        <Separator orientation="vertical" className="mr-1 data-[orientation=vertical]:h-4" />
                        <span className="sr-only">{appName}</span>
                        <TopBarTrail />
                    </header>

                    <main
                        id="main-content"
                        tabIndex={-1}
                        className="relative mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 outline-none sm:px-6 lg:gap-8 lg:px-8 lg:py-8"
                    >
                        <FlashMessages />
                        {children}
                    </main>
                </div>
            </SidebarProvider>
        </TooltipProvider>
    );
}
