import { Head, usePage } from '@inertiajs/react';
import { Activity, ArrowRight, BriefcaseBusiness, CircleCheck, CircleMinus, LayoutDashboard, ShieldAlert, TriangleAlert } from 'lucide-react';
import EmptyState from '@/components/EmptyState';
import HealthSummary from '@/components/HealthSummary';
import MySearchSection from '@/components/MySearchSection';
import PageHeader from '@/components/PageHeader';
import SectionHeader, { SectionLink } from '@/components/SectionHeader';
import StatCard, { StatGrid } from '@/components/StatCard';
import type { DashboardPageProps } from '@/contracts/pages';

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

            <div className="section-stack">
                <section aria-labelledby="my-search-heading" className="flex flex-col gap-4">
                    <SectionHeader
                        id="my-search-heading"
                        title="My search"
                        description="What needs a follow-up, what is under way and what is new in your feed."
                        actions={<SectionLink href={nav.applications}>Open applications</SectionLink>}
                    />
                    <MySearchSection search={mySearch} />
                </section>

                {counts !== undefined && listingCounts !== undefined && openQuarantineCount !== undefined && (
                    <>
                        <section aria-labelledby="source-health-heading" className="flex flex-col gap-4">
                            <SectionHeader
                                id="source-health-heading"
                                title="Source health"
                                description="Every job board Sift polls, grouped by its current state."
                                actions={<SectionLink href={nav.sources}>Open sources health</SectionLink>}
                            />
                            {counts.total === 0 ? (
                                <EmptyState icon={Activity} title="No sources are registered yet." />
                            ) : (
                                <HealthSummary counts={counts} />
                            )}
                        </section>

                        <section aria-labelledby="ingestion-summary-heading" className="flex flex-col gap-4">
                            <SectionHeader
                                id="ingestion-summary-heading"
                                title="Tracked listings and quarantine"
                                description={`Listings Sift has seen, by lifecycle, and records waiting for review.${
                                    hidesBlocked ? ' Blocked companies are not counted.' : ''
                                }`}
                                actions={
                                    <>
                                        <SectionLink href={nav.listings}>Browse listings</SectionLink>
                                        <SectionLink href={nav.quarantine}>Review quarantine</SectionLink>
                                    </>
                                }
                            />
                            <StatGrid className="grid-cols-2 md:grid-cols-3 xl:grid-cols-5">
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
                            </StatGrid>
                        </section>
                    </>
                )}
            </div>
        </>
    );
}
