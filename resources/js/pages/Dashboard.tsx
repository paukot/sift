import { Head, Link, usePage } from '@inertiajs/react';
import { Activity, ArrowRight, BriefcaseBusiness, CircleCheck, CircleMinus, LayoutDashboard, Send, ShieldAlert, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/EmptyState';
import HealthSummary from '@/components/HealthSummary';
import MySearchSection from '@/components/MySearchSection';
import PageHeader from '@/components/PageHeader';
import StatCard from '@/components/StatCard';
import { Button } from '@/components/ui/button';
import type { DashboardPageProps } from '@/contracts/pages';

type SectionProps = {
    id: string;
    title: string;
    description: string;
    actions: ReactNode;
    children: ReactNode;
};

function Section({ id, title, description, actions, children }: SectionProps) {
    return (
        <section aria-labelledby={id} className="flex flex-col gap-4">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="flex flex-col gap-0.5">
                    <h2 id={id} className="text-base font-semibold">
                        {title}
                    </h2>
                    <p className="text-sm text-muted-foreground">{description}</p>
                </div>
                <div className="flex flex-wrap gap-2">{actions}</div>
            </div>
            {children}
        </section>
    );
}

export default function Dashboard({ mySearch, counts, listingCounts, openQuarantineCount, hidesBlocked }: DashboardPageProps) {
    const { nav } = usePage().props;

    return (
        <>
            <Head title="Dashboard" />
            <PageHeader
                title="Dashboard"
                icon={LayoutDashboard}
                description={
                    counts === undefined
                        ? 'Your search at a glance.'
                        : 'Your search, how the job boards are doing and what Sift is tracking right now.'
                }
            />

            <div className="flex flex-col gap-10">
                <Section
                    id="my-search-heading"
                    title="My search"
                    description="What needs a follow-up, what is under way and what is new in your feed."
                    actions={
                        <Button variant="outline" size="sm" asChild>
                            <Link href={nav.applications}>
                                <Send aria-hidden="true" />
                                Open applications
                            </Link>
                        </Button>
                    }
                >
                    <MySearchSection search={mySearch} />
                </Section>

                {counts !== undefined && listingCounts !== undefined && openQuarantineCount !== undefined && (
                    <>
                        <Section
                            id="source-health-heading"
                            title="Source health"
                            description="Every job board Sift polls, grouped by its current state."
                            actions={
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={nav.sources}>
                                        <Activity aria-hidden="true" />
                                        Open sources health
                                    </Link>
                                </Button>
                            }
                        >
                            {counts.total === 0 ? (
                                <EmptyState icon={Activity} title="No sources are registered yet." />
                            ) : (
                                <HealthSummary counts={counts} />
                            )}
                        </Section>

                        <Section
                            id="ingestion-summary-heading"
                            title="Tracked listings and quarantine"
                            description={`Listings Sift has seen, by lifecycle, and records waiting for review.${
                                hidesBlocked ? ' Blocked companies are not counted.' : ''
                            }`}
                            actions={
                                <>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={nav.listings}>
                                            <BriefcaseBusiness aria-hidden="true" />
                                            Browse listings
                                        </Link>
                                    </Button>
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={nav.quarantine}>
                                            <ShieldAlert aria-hidden="true" />
                                            Review quarantine
                                        </Link>
                                    </Button>
                                </>
                            }
                        >
                            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                                <StatCard label="Total listings" value={listingCounts.total} icon={BriefcaseBusiness} />
                                <StatCard label="Active" value={listingCounts.active} icon={CircleCheck} tone="success" />
                                <StatCard label="Stale" value={listingCounts.stale} icon={TriangleAlert} tone="warning" />
                                <StatCard label="Removed" value={listingCounts.removed} icon={CircleMinus} tone="muted" />
                                <StatCard
                                    label="Open quarantine"
                                    value={openQuarantineCount}
                                    icon={ShieldAlert}
                                    tone={openQuarantineCount > 0 ? 'danger' : 'muted'}
                                    href={nav.quarantine}
                                    hint={
                                        <span className="inline-flex items-center gap-1">
                                            Review <ArrowRight className="size-3" aria-hidden="true" />
                                        </span>
                                    }
                                />
                            </dl>
                        </Section>
                    </>
                )}
            </div>
        </>
    );
}
