import { usePage } from '@inertiajs/react';
import {
    Activity,
    Bell,
    BriefcaseBusiness,
    ChartColumn,
    Copy,
    LayoutDashboard,
    type LucideIcon,
    Rss,
    Send,
    Settings,
    ShieldAlert,
    SlidersHorizontal,
    Sparkles,
} from 'lucide-react';
import type { SharedNav } from '@/contracts/pages';

export type NavItem = {
    title: string;
    href: string;
    icon: LucideIcon;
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
export function navigationGroups(nav: SharedNav): NavGroup[] {
    const feed = startsWith(nav.feed);
    const clusters = startsWith('/clusters');

    return [
        {
            label: 'Overview',
            items: [
                { title: 'Dashboard', href: nav.dashboard, icon: LayoutDashboard, matches: (path) => path === nav.dashboard },
                { title: 'Feed', href: nav.feed, icon: Rss, matches: (path) => feed(path) || clusters(path) },
                { title: 'Applications', href: nav.applications, icon: Send, matches: startsWith(nav.applications) },
                { title: 'Analytics', href: nav.analytics, icon: ChartColumn, matches: startsWith(nav.analytics) },
            ],
        },
        {
            label: 'Data',
            items: [
                { title: 'Listings', href: nav.listings, icon: BriefcaseBusiness, matches: startsWith(nav.listings) },
                { title: 'Duplicates', href: nav.duplicates, icon: Copy, matches: startsWith(nav.duplicates) },
                { title: 'Presets', href: nav.presets, icon: SlidersHorizontal, matches: startsWith(nav.presets) },
            ],
        },
        {
            label: 'Operations',
            items: [
                { title: 'Sources health', href: nav.sources, icon: Activity, matches: startsWith(nav.sources) },
                { title: 'Quarantine', href: nav.quarantine, icon: ShieldAlert, matches: startsWith(nav.quarantine) },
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
            items: [{ title: 'Settings', href: nav.settings, icon: Settings, matches: startsWith(nav.settings) }],
        },
    ];
}

/** The current path without its query string. */
export function useCurrentPath(): string {
    const { url } = usePage();

    return url.split('?')[0] ?? url;
}

/** The group and item the current page belongs to, for the top bar's breadcrumb. */
export function useActiveNavigation(): { group: NavGroup; item: NavItem } | null {
    const { nav } = usePage().props;
    const path = useCurrentPath();

    for (const group of navigationGroups(nav)) {
        const item = group.items.find((candidate) => candidate.matches(path));

        if (item !== undefined) {
            return { group, item };
        }
    }

    return null;
}
