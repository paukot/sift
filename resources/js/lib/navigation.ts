import { usePage } from '@inertiajs/react';
import {
    Activity,
    Bell,
    BriefcaseBusiness,
    ChartColumn,
    CircleUser,
    Copy,
    FileText,
    LayoutDashboard,
    type LucideIcon,
    Rss,
    Send,
    Settings,
    ShieldAlert,
    SlidersHorizontal,
    Sparkles,
    Users,
} from 'lucide-react';
import type { SharedNav } from '@/contracts/pages';

export type NavItem = {
    title: string;
    href: string;
    icon: LucideIcon;
    /** Left out for members, whom the server refuses these pages. */
    adminOnly?: boolean;
    /** Whether a path (without its query string) belongs to this item. */
    matches: (path: string) => boolean;
};

export type NavGroup = {
    label: string;
    items: NavItem[];
};

const startsWith = (prefix: string) => (path: string) => path === prefix || path.startsWith(`${prefix}/`);

/**
 * The main navigation in sidebar order. Feed also owns the cluster pages, which open from it.
 */
export function navigationGroups(nav: SharedNav, isAdmin: boolean): NavGroup[] {
    return allGroups(nav)
        .map((group) => ({ ...group, items: group.items.filter((item) => isAdmin || item.adminOnly !== true) }))
        .filter((group) => group.items.length > 0);
}

function allGroups(nav: SharedNav): NavGroup[] {
    const feed = startsWith(nav.feed);
    const clusters = startsWith('/clusters');

    return [
        {
            label: 'Overview',
            items: [
                { title: 'Dashboard', href: nav.dashboard, icon: LayoutDashboard, matches: (path) => path === nav.dashboard },
                { title: 'Feed', href: nav.feed, icon: Rss, matches: (path) => feed(path) || clusters(path) },
                {
                    title: 'Applications',
                    href: nav.applications,
                    icon: Send,
                    // The kit has an entry of its own although it lives under applications.
                    matches: (path) => startsWith(nav.applications)(path) && !startsWith(nav.applicationKit)(path),
                },
                { title: 'CVs and answers', href: nav.applicationKit, icon: FileText, matches: startsWith(nav.applicationKit) },
                { title: 'Analytics', href: nav.analytics, icon: ChartColumn, matches: startsWith(nav.analytics) },
            ],
        },
        {
            label: 'Data',
            items: [
                { title: 'Listings', adminOnly: true, href: nav.listings, icon: BriefcaseBusiness, matches: startsWith(nav.listings) },
                { title: 'Duplicates', adminOnly: true, href: nav.duplicates, icon: Copy, matches: startsWith(nav.duplicates) },
                { title: 'Presets', href: nav.presets, icon: SlidersHorizontal, matches: startsWith(nav.presets) },
            ],
        },
        {
            label: 'Operations',
            items: [
                { title: 'Sources health', adminOnly: true, href: nav.sources, icon: Activity, matches: startsWith(nav.sources) },
                { title: 'Quarantine', adminOnly: true, href: nav.quarantine, icon: ShieldAlert, matches: startsWith(nav.quarantine) },
            ],
        },
        {
            label: 'Automation',
            items: [
                { title: 'Notifications', href: nav.notifications, icon: Bell, matches: startsWith(nav.notifications) },
                { title: 'AI summaries', href: nav.summaries, icon: Sparkles, matches: startsWith(nav.summaries) },
            ],
        },
        {
            label: 'System',
            items: [
                {
                    title: 'Settings',
                    adminOnly: true,
                    href: nav.settings,
                    icon: Settings,
                    // People has an entry of its own although it lives under settings.
                    matches: (path) => startsWith(nav.settings)(path) && !startsWith(nav.people)(path),
                },
                { title: 'People', adminOnly: true, href: nav.people, icon: Users, matches: startsWith(nav.people) },
                { title: 'Account', href: nav.account, icon: CircleUser, matches: startsWith(nav.account) },
            ],
        },
    ];
}

/** What the breadcrumb calls a page below its section, where the page is not about one record. */
const SUB_PAGES: Record<string, string> = {
    '/settings/blocked-companies': 'Blocked companies',
    '/presets/create': 'New preset',
};

export function subPageTitle(path: string): string {
    return SUB_PAGES[path] ?? 'Details';
}

/** The current path without its query string. */
export function useCurrentPath(): string {
    const { url } = usePage();

    return url.split('?')[0] ?? url;
}

/** The group and item the current page belongs to, for the top bar's breadcrumb. */
export function useActiveNavigation(): { group: NavGroup; item: NavItem } | null {
    const { nav, auth } = usePage().props;
    const path = useCurrentPath();

    for (const group of navigationGroups(nav, auth.user?.isAdmin === true)) {
        const item = group.items.find((candidate) => candidate.matches(path));

        if (item !== undefined) {
            return { group, item };
        }
    }

    return null;
}
