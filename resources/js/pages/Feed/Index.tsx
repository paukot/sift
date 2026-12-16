import { Head, Link, router } from '@inertiajs/react';
import { type FormEvent, useId, useState } from 'react';
import LocalTime from '@/components/LocalTime';
import type { FeedFilters, FeedIndexPageProps, FeedOption, FeedRow } from '@/contracts/pages';
import { buttonPrimary, buttonSecondary, focusRing } from '@/lib/ui';

const inputClasses = `mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm ${focusRing}`;
const labelClasses = 'block text-xs font-medium uppercase tracking-wide text-slate-700';

function hasActiveFilters(filters: FeedFilters): boolean {
    return (
        filters.preset !== '' ||
        filters.minScore !== '' ||
        filters.status.length > 0 ||
        filters.source !== '' ||
        filters.workMode.length > 0 ||
        filters.seniority.length > 0 ||
        filters.salary !== '' ||
        filters.q !== '' ||
        filters.closed
    );
}

function CheckGroup({ legend, name, options, selected }: { legend: string; name: string; options: FeedOption[]; selected: string[] }) {
    if (options.length === 0) {
        return null;
    }

    return (
        <fieldset>
            <legend className={labelClasses}>{legend}</legend>
            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                {options.map((option) => (
                    <label key={option.value} className="inline-flex items-center gap-1.5 text-sm">
                        <input
                            type="checkbox"
                            name={name}
                            value={option.value}
                            defaultChecked={selected.includes(option.value)}
                            className={`h-4 w-4 rounded border-slate-400 ${focusRing}`}
                        />
                        {option.label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

function Select({ label, name, value, options, emptyLabel }: { label: string; name: string; value: string; options: FeedOption[]; emptyLabel: string }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className={labelClasses}>
                {label}
            </label>
            <select id={id} name={name} defaultValue={value} className={inputClasses}>
                <option value="">{emptyLabel}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

function FeedCard({ item, selected, onToggle }: { item: FeedRow; selected: boolean; onToggle: () => void }) {
    return (
        <li className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex items-start gap-4">
                <input
                    type="checkbox"
                    checked={selected}
                    onChange={onToggle}
                    aria-label={`Select ${item.title}`}
                    className={`mt-1 h-4 w-4 shrink-0 rounded border-slate-400 ${focusRing}`}
                />
                <div className="flex w-14 shrink-0 flex-col items-center rounded-md border border-slate-300 bg-slate-50 py-1.5">
                    <span className="text-xl font-semibold leading-tight text-slate-900">{item.score}</span>
                    <span className="text-[10px] uppercase tracking-wide text-slate-600">score</span>
                </div>

                <div className="min-w-0 flex-1">
                    <h2 className="text-base font-semibold">
                        <Link href={item.urls.show} className={`text-indigo-700 underline ${focusRing}`}>
                            {item.title}
                        </Link>
                    </h2>
                    <p className="mt-0.5 text-sm text-slate-700">
                        {item.employerName ?? 'Employer unknown'}
                        {item.isClosed && (
                            <span className="ml-2 rounded-full border border-slate-300 bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-800">
                                <span aria-hidden="true">– </span>No longer listed
                            </span>
                        )}
                        {item.sourceCount > 1 && (
                            <span className="ml-2 rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-900">
                                {item.sourceCount} sources
                                <span className="sr-only"> ({item.sources.join(', ')})</span>
                            </span>
                        )}
                        {item.workflowStatus !== 'new' && (
                            <span className="ml-2 rounded-full border border-sky-300 bg-sky-50 px-2 py-0.5 text-xs font-medium capitalize text-sky-900">
                                {item.workflowStatus}
                            </span>
                        )}
                    </p>

                    <p className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-sm text-slate-800">
                        <span>{item.workMode ?? 'Work mode unspecified'}</span>
                        {item.seniority !== null && <span>{item.seniority}</span>}
                        {item.salary !== null ? <span className="font-medium">{item.salary}</span> : <span className="text-slate-600">Salary not published</span>}
                    </p>

                    {item.technologies.length > 0 && (
                        <ul className="mt-2 flex flex-wrap gap-1.5" aria-label="Technologies">
                            {item.technologies.map((technology) => (
                                <li key={technology} className="rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-xs text-slate-800">
                                    {technology}
                                </li>
                            ))}
                        </ul>
                    )}

                    <p className="mt-2 text-xs text-slate-600">
                        {item.sourceCount === 1 ? 'Listed on' : `Listed on ${item.sourceCount} sources:`} {item.sources.join(', ')} · matched by{' '}
                        {item.presetName} · {item.publishedAt !== null ? 'published ' : 'first seen '}
                        <LocalTime value={item.publishedAt ?? item.firstSeenAt} />
                        {item.materialChangeAt !== null && (
                            <>
                                {' '}
                                · changed <LocalTime value={item.materialChangeAt} />
                            </>
                        )}
                    </p>
                </div>
            </div>
        </li>
    );
}

export default function FeedIndex({ filters, options, items, paging, urls }: FeedIndexPageProps) {
    const filtered = hasActiveFilters(filters);
    const searchId = useId();
    const scoreId = useId();
    const [picked, setPicked] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const chosen = picked.filter((id) => items.some((item) => item.clusterId === id));
    const allChosen = items.length > 0 && chosen.length === items.length;

    const toggle = (clusterId: string) => {
        setPicked(chosen.includes(clusterId) ? chosen.filter((id) => id !== clusterId) : [...chosen, clusterId]);
    };

    const act = (action: 'seen' | 'dismiss') => {
        router.post(
            urls.bulk,
            { action, clusters: chosen },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setPicked([]),
            },
        );
    };

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const query: Record<string, string | string[]> = {};

        for (const name of ['preset', 'source', 'salary', 'q', 'min_score']) {
            const value = String(form.get(name) ?? '').trim();

            if (value !== '') {
                query[name] = value;
            }
        }

        for (const name of ['status', 'work_mode', 'seniority']) {
            const values = form.getAll(name).map(String);

            if (values.length > 0) {
                query[name] = values;
            }
        }

        if (form.get('closed') === '1') {
            query.closed = '1';
        }

        router.get(urls.feed, query, { preserveScroll: false });
    };

    return (
        <>
            <Head title="Feed" />
            <div>
                <h1 className="text-2xl font-semibold">Feed</h1>
                <p className="mt-1 text-sm text-slate-700">
                    One entry per vacancy, even when several sources list it. Best match first; open an entry to see where it is listed
                    and why it matched.
                    {filters.status.length === 0 && ' Dismissed and archived vacancies are hidden; tick them under Status to see and restore them.'}
                </p>
                <p className="mt-1 text-sm text-slate-700">
                    Download these results:{' '}
                    <a href={urls.exportCsv} className={`text-indigo-700 underline ${focusRing}`}>
                        CSV
                    </a>
                    {' · '}
                    <a href={urls.exportJson} className={`text-indigo-700 underline ${focusRing}`}>
                        JSON
                    </a>
                </p>
            </div>

            <form
                key={JSON.stringify(filters)}
                onSubmit={apply}
                aria-label="Feed filters"
                className="mt-6 flex flex-col gap-4 rounded-lg border border-slate-200 bg-white p-4"
            >
                <div className="grid gap-4 md:grid-cols-4">
                    <div className="md:col-span-2">
                        <label htmlFor={searchId} className={labelClasses}>
                            Search title or employer
                        </label>
                        <input id={searchId} name="q" type="search" maxLength={100} defaultValue={filters.q} className={inputClasses} />
                    </div>
                    <Select label="Preset" name="preset" value={filters.preset} options={options.presets} emptyLabel="Any preset" />
                    <div>
                        <label htmlFor={scoreId} className={labelClasses}>
                            Minimum score
                        </label>
                        <input
                            id={scoreId}
                            name="min_score"
                            type="number"
                            min={0}
                            max={100}
                            defaultValue={filters.minScore}
                            className={inputClasses}
                        />
                    </div>
                    <Select label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="Any source" />
                    <Select label="Salary" name="salary" value={filters.salary} options={options.salaryPresence} emptyLabel="Any" />
                </div>

                <CheckGroup legend="Work mode" name="work_mode" options={options.workModes} selected={filters.workMode} />
                <CheckGroup legend="Seniority" name="seniority" options={options.seniorities} selected={filters.seniority} />
                <CheckGroup legend="Status" name="status" options={options.statuses} selected={filters.status} />

                <label className="inline-flex items-center gap-1.5 text-sm">
                    <input type="checkbox" name="closed" value="1" defaultChecked={filters.closed} className={`h-4 w-4 rounded border-slate-400 ${focusRing}`} />
                    Include vacancies that are no longer listed
                </label>

                <div className="flex flex-wrap gap-3">
                    <button type="submit" className={buttonPrimary}>
                        Apply filters
                    </button>
                    {filtered && (
                        <Link href={urls.feed} className={buttonSecondary}>
                            Clear filters
                        </Link>
                    )}
                </div>
            </form>

            {items.length === 0 ? (
                <div className="mt-6 rounded-lg border border-dashed border-slate-300 bg-white px-6 py-10 text-center">
                    {filtered ? (
                        <>
                            <p className="font-medium text-slate-900">No vacancies match these filters.</p>
                            <p className="mt-1 text-sm text-slate-700">Loosen a filter or clear them all.</p>
                        </>
                    ) : (
                        <>
                            <p className="font-medium text-slate-900">Your feed is empty.</p>
                            <p className="mt-1 text-sm text-slate-700">
                                A vacancy appears here when an active preset selects it. Check that a preset has an active version, and
                                preview it against the stored listings.
                            </p>
                        </>
                    )}
                </div>
            ) : (
                <>
                    <div role="group" aria-label="Bulk actions" className="mt-6 flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-2">
                        <label className="inline-flex items-center gap-1.5 text-sm">
                            <input
                                type="checkbox"
                                checked={allChosen}
                                onChange={() => setPicked(allChosen ? [] : items.map((item) => item.clusterId))}
                                className={`h-4 w-4 rounded border-slate-400 ${focusRing}`}
                            />
                            Select all on this page
                        </label>
                        <span role="status" className="text-sm text-slate-700">
                            {chosen.length} selected
                        </span>
                        <button type="button" disabled={chosen.length === 0 || busy} onClick={() => act('seen')} className={buttonSecondary}>
                            Mark as seen
                        </button>
                        <button type="button" disabled={chosen.length === 0 || busy} onClick={() => act('dismiss')} className={buttonSecondary}>
                            Dismiss
                        </button>
                    </div>
                    <ul className="mt-3 flex flex-col gap-3" aria-label="Vacancies">
                        {items.map((item) => (
                            <FeedCard key={item.clusterId} item={item} selected={chosen.includes(item.clusterId)} onToggle={() => toggle(item.clusterId)} />
                        ))}
                    </ul>
                </>
            )}

            {(paging.firstUrl !== null || paging.nextUrl !== null) && (
                <nav aria-label="Feed pages" className="mt-6 flex items-center justify-between gap-3">
                    {paging.firstUrl !== null ? (
                        <Link href={paging.firstUrl} className={buttonSecondary}>
                            ← Back to the top
                        </Link>
                    ) : (
                        <span />
                    )}
                    {paging.nextUrl !== null && (
                        <Link href={paging.nextUrl} className={buttonSecondary}>
                            Next →
                        </Link>
                    )}
                </nav>
            )}
        </>
    );
}
