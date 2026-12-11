import { Head } from '@inertiajs/react';
import type { DashboardPageProps } from '@/contracts/pages';

export default function Dashboard(_props: DashboardPageProps) {
    return (
        <>
            <Head title="Dashboard" />
            <h1 className="text-2xl font-semibold">Dashboard</h1>
        </>
    );
}
