import { Link, usePage } from '@inertiajs/react';
import { ChevronsUpDown, CircleUser, Funnel, LogOut, Settings } from 'lucide-react';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
    useSidebar,
} from '@/components/ui/sidebar';
import { navigationGroups, useCurrentPath } from '@/lib/navigation';

function initials(name: string): string {
    const letters = name
        .split(/\s+/)
        .filter((part) => part !== '')
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '');

    return letters.join('') || '?';
}

function UserMenu() {
    const { auth, nav } = usePage().props;
    const { isMobile } = useSidebar();
    const user = auth.user;

    if (user === null) {
        return null;
    }

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton size="lg" className="data-open:bg-sidebar-accent">
                            <Avatar className="size-8 rounded-lg">
                                <AvatarFallback className="num rounded-lg border border-sidebar-border bg-sidebar text-xs font-medium text-foreground">
                                    {initials(user.name)}
                                </AvatarFallback>
                            </Avatar>
                            <span className="grid flex-1 text-left leading-tight">
                                <span className="truncate font-medium text-foreground">{user.name}</span>
                                <span className="truncate text-xs text-muted-foreground">{user.timezone}</span>
                            </span>
                            <ChevronsUpDown className="ml-auto" aria-hidden="true" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="min-w-56"
                        side={isMobile ? 'bottom' : 'right'}
                        align="end"
                        sideOffset={8}
                    >
                        <DropdownMenuLabel className="font-normal">
                            <span className="block font-medium text-foreground">{user.name}</span>
                            <span className="block truncate text-xs text-muted-foreground">{user.email}</span>
                        </DropdownMenuLabel>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuItem asChild>
                                <Link href={nav.account}>
                                    <CircleUser aria-hidden="true" />
                                    Account
                                </Link>
                            </DropdownMenuItem>
                            {user.isAdmin && (
                                <DropdownMenuItem asChild>
                                    <Link href={nav.settings}>
                                        <Settings aria-hidden="true" />
                                        Settings
                                    </Link>
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuItem asChild>
                                <Link href={nav.logout} method="post" as="button" className="w-full">
                                    <LogOut aria-hidden="true" />
                                    Log out
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}

/**
 * The main navigation: grouped links with icons. On narrow screens it opens as a drawer; on wide screens it collapses
 * to an icon rail, with each link's name in a tooltip.
 */
export default function AppSidebar() {
    const { appName, nav, auth } = usePage().props;
    const path = useCurrentPath();
    const { isMobile, setOpenMobile } = useSidebar();

    const closeDrawer = () => {
        if (isMobile) {
            setOpenMobile(false);
        }
    };

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="h-14 justify-center border-b border-sidebar-border py-0">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild tooltip={appName}>
                            <Link href={nav.dashboard} onClick={closeDrawer}>
                                <span className="flex aspect-square size-8 items-center justify-center rounded-lg border border-sidebar-border text-primary">
                                    <Funnel className="size-4!" aria-hidden="true" />
                                </span>
                                <span className="grid flex-1 text-left leading-tight">
                                    <span className="truncate font-semibold text-foreground">{appName}</span>
                                    <span className="truncate text-xs text-muted-foreground">Job market radar</span>
                                </span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <nav aria-label="Main" className="contents">
                    {navigationGroups(nav, auth.user?.isAdmin === true).map((group) => (
                        <SidebarGroup key={group.label}>
                            <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
                            <SidebarGroupContent>
                                <SidebarMenu>
                                    {group.items.map((item) => {
                                        const current = item.matches(path);

                                        return (
                                            <SidebarMenuItem key={item.title}>
                                                <SidebarMenuButton
                                                    asChild
                                                    isActive={current}
                                                    tooltip={item.title}
                                                >
                                                    <Link
                                                        href={item.href}
                                                        aria-current={current ? 'page' : undefined}
                                                        onClick={closeDrawer}
                                                    >
                                                        <item.icon aria-hidden="true" />
                                                        <span>{item.title}</span>
                                                    </Link>
                                                </SidebarMenuButton>
                                            </SidebarMenuItem>
                                        );
                                    })}
                                </SidebarMenu>
                            </SidebarGroupContent>
                        </SidebarGroup>
                    ))}
                </nav>
            </SidebarContent>

            <SidebarFooter className="border-t border-sidebar-border">
                <UserMenu />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}
