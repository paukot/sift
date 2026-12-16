import { Head, Link, router, usePage } from '@inertiajs/react';
import { type FormEvent, useId } from 'react';
import LocalTime from '@/components/LocalTime';
import ReportChart from '@/components/ReportChart';
import type { AnalyticsChart, AnalyticsContext, AnalyticsFilters, AnalyticsPageProps } from '@/contracts/pages';
import { buttonPrimary, focusRing } from '@/lib/ui';

const inputClasses = `mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm ${focusRing}`;
const labelClasses = 'block text-xs font-medium uppercase tracking-wide text-slate-700';

/** Rows shown before a long table is folded away. */
const OPEN_ROWS = 12;

function query(filters: AnalyticsFilters, extra: Record<string, string>): Record<string, string> {
    return Object.fromEntries(Object.entries({ ...filters, ...extra }).filter(([, value]) => value !== ''));
}

function Select({ label, name, value, options, emptyLabel }: { label: string; name: string; value: string; options: Record<string, string>; emptyLabel?: string }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className={labelClasses}>
                {label}
            </label>
            <select id={id} name={name} defaultValue={value} className={inputClasses}>
                {emptyLabel !== undefined && <option value="">{emptyLabel}</option>}
                {Object.entries(options).map(([key, text]) => (
                    <option key={key} value={key}>
                        {text}
                    </option>
                ))}
            </select>
        </div>
    );
}

function DateField({ label, name, value }: { label: string; name: string; value: string }) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className={labelClasses}>
                {label}
            </label>
            <input id={id} type="date" name={name} defaultValue={value} className={inputClasses} />
        </div>
    );
}

function cell(value: string | number | null): string {
    if (value === null) {
        return '—';
    }

    return typeof value === 'number' ? value.toLocaleString('en-GB') : value;
}

function DataTable({ chart }: { chart: AnalyticsChart }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <caption className="sr-only">{chart.title}</caption>
                <thead>
                    <tr className="border-b border-slate-300">
                        {chart.columns.map((column) => (
                            <th key={column.key} scope="col" className="px-2 py-1 font-medium">
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {chart.rows.map((row, index) => (
                        <tr key={index} className="border-b border-slate-100">
                            {chart.columns.map((column) => (
                                <td key={column.key} className="px-2 py-1 tabular-nums">
                                    {cell(row[column.key] ?? null)}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** What every chart is measured from: range, filters, timezone, count basis, refresh time and source health. */
function ContextLine({ context, filters, options }: { context: AnalyticsContext; filters: AnalyticsFilters; options: AnalyticsPageProps['options'] }) {
    const chosen = [
        filters.source === '' ? null : (options.sources[filters.source] ?? filters.source),
        filters.role === '' ? null : (options.roles[filters.role] ?? filters.role),
        filters.seniority === '' ? null : (options.seniorities[filters.seniority] ?? filters.seniority),
        filters.work_mode === '' ? null : (options.workModes[filters.work_mode] ?? filters.work_mode),
    ].filter((value) => value !== null);
    const gaps = context.sources.filter((source) => source.gapDays > 0);
    const health =
        context.sources.length === 0
            ? 'no source runs recorded'
            : gaps.length === 0
              ? `${context.sources.map((source) => source.name).join(', ')}: no gaps`
              : gaps.map((source) => `${source.name}: ${source.gapDays} days not observed`).join(', ');

    return (
        <p className="mt-1 text-xs text-slate-600">
            {filters.from} to {filters.to} ({context.timezone}) · counting {context.basisLabel} · filters: {chosen.length === 0 ? 'none' : chosen.join(', ')} · sources: {health} · refreshed{' '}
            {context.refreshedAt === null ? 'never' : <LocalTime value={context.refreshedAt} />} · {context.version}
        </p>
    );
}

function ChartCard({ chart, context, filters, options, exportUrl }: { chart: AnalyticsChart; context: AnalyticsContext; filters: AnalyticsFilters; options: AnalyticsPageProps['options']; exportUrl: (format: string) => string }) {
    const headingId = useId();
    const drawn = chart.kind !== 'table' && chart.rows.length > 0;
    const folded = drawn || chart.rows.length > OPEN_ROWS;

    return (
        <section aria-labelledby={headingId} className="rounded-lg border border-slate-200 bg-white p-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id={headingId} className="text-lg font-semibold">
                    {chart.title}
                </h2>
                <p className="text-sm">
                    <span className="text-slate-600">Download </span>
                    <a href={exportUrl('csv')} className={`text-indigo-700 underline ${focusRing}`} aria-label={`Download ${chart.title} as CSV`}>
                        CSV
                    </a>
                    {' · '}
                    <a href={exportUrl('json')} className={`text-indigo-700 underline ${focusRing}`} aria-label={`Download ${chart.title} as JSON`}>
                        JSON
                    </a>
                </p>
            </div>
            <p className="mt-1 text-sm text-slate-700">
                Sample: {chart.sample.toLocaleString('en-GB')} {chart.sampleOf}
            </p>
            <ContextLine context={context} filters={filters} options={options} />
            {chart.notes.map((note) => (
                <p key={note} className="mt-1 text-sm text-amber-900">
                    {note}
                </p>
            ))}

            {chart.rows.length === 0 ? (
                <p className="mt-3 text-sm text-slate-700">Nothing to show for these filters.</p>
            ) : (
                <div className="mt-3">
                    <ReportChart chart={chart} />
                    {folded ? (
                        <details className="mt-2">
                            <summary className={`cursor-pointer text-sm text-indigo-700 underline ${focusRing}`}>Figures ({chart.rows.length} rows)</summary>
                            <DataTable chart={chart} />
                        </details>
                    ) : (
                        <DataTable chart={chart} />
                    )}
                </div>
            )}
        </section>
    );
}

export default function AnalyticsIndex({ section, filters, options, context, charts, urls }: AnalyticsPageProps) {
    const errors = usePage().props.errors;

    const apply = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        const values = Object.fromEntries([...form.entries()].map(([key, value]) => [key, String(value)]));
        router.get(urls.index, query({ ...filters, ...values }, { section }), { preserveScroll: true });
    };

    const sectionUrl = (name: string) => `${urls.index}?${new URLSearchParams(query(filters, { section: name })).toString()}`;

    return (
        <>
            <Head title="Analytics" />
            <h1 className="text-2xl font-semibold">Analytics</h1>
            <p className="mt-1 text-sm text-slate-700">Postings observed from the enabled sources and your own search. Not a measure of the whole job market.</p>

            <nav aria-label="Dashboards" className="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                {Object.entries(options.sections).map(([name, label]) => (
                    <Link key={name} href={sectionUrl(name)} aria-current={name === section ? 'page' : undefined} className={`rounded-md px-2 py-1 hover:bg-slate-100 ${name === section ? 'font-semibold underline' : ''} ${focusRing}`}>
                        {label}
                    </Link>
                ))}
            </nav>

            <form key={JSON.stringify(filters)} onSubmit={apply} aria-label="Analytics filters" className="mt-4 rounded-lg border border-slate-200 bg-white p-4">
                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <DateField label="From" name="from" value={filters.from} />
                    <DateField label="To" name="to" value={filters.to} />
                    <Select label="Count" name="basis" value={filters.basis} options={options.bases} />
                    <Select label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="All sources" />
                    <Select label="Role" name="role" value={filters.role} options={options.roles} emptyLabel="Any role" />
                    <Select label="Seniority" name="seniority" value={filters.seniority} options={options.seniorities} emptyLabel="Any seniority" />
                    <Select label="Work mode" name="work_mode" value={filters.work_mode} options={options.workModes} emptyLabel="Any work mode" />
                </div>
                <button type="submit" className={`mt-3 ${buttonPrimary}`}>
                    Apply
                </button>
                {Object.values(errors).map((message) => (
                    <p key={message} role="alert" className="mt-2 text-sm text-red-800">
                        {message}
                    </p>
                ))}
            </form>

            {context.asOf === null ? (
                <p role="status" className="mt-6 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    No facts have been built for these days yet. They are built every hour; to build them now run <code>php artisan analytics:rebuild</code>.
                </p>
            ) : (
                <div className="mt-6 flex flex-col gap-6">
                    {charts.map((chart) => (
                        <ChartCard
                            key={chart.id}
                            chart={chart}
                            context={context}
                            filters={filters}
                            options={options}
                            exportUrl={(format) => `${urls.export}?${new URLSearchParams(query(filters, { section, chart: chart.id, format })).toString()}`}
                        />
                    ))}
                </div>
            )}
        </>
    );
}
