import { Head, Link } from '@inertiajs/react';
import LocalTime from '@/components/LocalTime';
import type { DuplicateQueueItem, DuplicatesIndexPageProps } from '@/contracts/pages';
import { buttonSecondary, focusRing } from '@/lib/ui';

function CandidateRow({ item }: { item: DuplicateQueueItem }) {
    return (
        <li className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-4">
                    <div className="flex w-14 shrink-0 flex-col items-center rounded-md border border-slate-300 bg-slate-50 py-1.5">
                        <span className="text-xl font-semibold leading-tight text-slate-900">{item.score}</span>
                        <span className="text-[10px] uppercase tracking-wide text-slate-600">score</span>
                    </div>
                    <div className="grid gap-3 md:grid-cols-2">
                        <div>
                            <p className="text-xs font-medium uppercase tracking-wide text-slate-600">{item.left.sourceName}</p>
                            <p className="font-semibold text-slate-900">{item.left.title}</p>
                            <p className="text-sm text-slate-700">{item.left.employerName ?? 'Employer unknown'}</p>
                        </div>
                        <div>
                            <p className="text-xs font-medium uppercase tracking-wide text-slate-600">{item.right.sourceName}</p>
                            <p className="font-semibold text-slate-900">{item.right.title}</p>
                            <p className="text-sm text-slate-700">{item.right.employerName ?? 'Employer unknown'}</p>
                        </div>
                    </div>
                </div>
                <div className="flex flex-col items-end gap-2">
                    <Link href={item.urls.compare} className={buttonSecondary}>
                        Review pair
                    </Link>
                    <span className="text-xs text-slate-600">
                        {item.agencyCapped && 'Agency capped · '}
                        {item.ruleVersion} · <LocalTime value={item.createdAt} />
                    </span>
                </div>
            </div>
        </li>
    );
}

export default function DuplicatesIndex({ openCount, items, paging }: DuplicatesIndexPageProps) {
    return (
        <>
            <Head title="Duplicates" />
            <div className="flex flex-wrap items-baseline justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold">Possible duplicates</h1>
                    <p className="mt-1 text-sm text-slate-700">
                        Review-band pairs stay separate until you confirm they are the same vacancy or mark them different.
                    </p>
                </div>
                <p role="status" className="text-sm font-medium text-slate-800">
                    {openCount} open {openCount === 1 ? 'candidate' : 'candidates'}
                </p>
            </div>

            {items.length === 0 ? (
                <div className="mt-6 rounded-lg border border-dashed border-slate-300 bg-white px-6 py-10 text-center">
                    <p className="font-medium text-slate-900">No open duplicate candidates to review.</p>
                    <p className="mt-1 text-sm text-slate-700">
                        Cross-source pairs scoring between 75 and 89 appear here for your decision.
                    </p>
                </div>
            ) : (
                <ul className="mt-6 flex flex-col gap-3" aria-label="Duplicate candidates">
                    {items.map((item) => (
                        <CandidateRow key={item.id} item={item} />
                    ))}
                </ul>
            )}

            {(paging.firstUrl !== null || paging.nextUrl !== null) && (
                <nav aria-label="Duplicate candidate pages" className="mt-6 flex items-center justify-between gap-3">
                    {paging.firstUrl !== null ? (
                        <Link href={paging.firstUrl} className={`${buttonSecondary} ${focusRing}`}>
                            ← Back to the top
                        </Link>
                    ) : (
                        <span />
                    )}
                    {paging.nextUrl !== null && (
                        <Link href={paging.nextUrl} className={`${buttonSecondary} ${focusRing}`}>
                            Next →
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
