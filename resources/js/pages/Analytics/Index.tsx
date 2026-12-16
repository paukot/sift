import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChartColumn, Clock, Download, ListFilter } from 'lucide-react';
import { type FormEvent, useId } from 'react';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { cn } from '@/lib/utils';
import ReportChart from '@/components/ReportChart';
import type { AnalyticsChart, AnalyticsContext, AnalyticsFilters, AnalyticsPageProps } from '@/contracts/pages';
import { buttonVariants } from '@/components/ui/button';

const inputClasses = `mt-1 w-full field`;
const labelClasses = 'block text-xs font-medium uppercase tracking-wide text-muted-foreground';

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
        <div className="relative overflow-x-auto">
            <table className="data-table text-left">
                <caption>{chart.title}</caption>
                <thead>
                    <tr>
                        {chart.columns.map((column) => (
                            <th key={column.key} scope="col">
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {chart.rows.map((row, index) => (
                        <tr key={index}>
                            {chart.columns.map((column) => (
                                <td key={column.key} className="tabular-nums">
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
        <p className="mt-1 text-xs text-muted-foreground">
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
        <section aria-labelledby={headingId} className="rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id={headingId} className="text-base font-semibold">
                    {chart.title}
                </h2>
                <div className="flex gap-1">
                    <a href={exportUrl('csv')} className={buttonVariants({ variant: 'ghost', size: 'xs' })} aria-label={`Download ${chart.title} as CSV`}>
                        <Download aria-hidden="true" />
                        CSV
                    </a>
                    <a href={exportUrl('json')} className={buttonVariants({ variant: 'ghost', size: 'xs' })} aria-label={`Download ${chart.title} as JSON`}>
                        <Download aria-hidden="true" />
                        JSON
                    </a>
                </div>
            </div>
            <p className="mt-1 text-sm text-muted-foreground">
                Sample: {chart.sample.toLocaleString('en-GB')} {chart.sampleOf}
            </p>
            <ContextLine context={context} filters={filters} options={options} />
            {chart.notes.map((note) => (
                <p key={note} className="mt-1 text-sm text-warning">
                    {note}
                </p>
            ))}

            {chart.rows.length === 0 ? (
                <p className="mt-3 text-sm text-muted-foreground">Nothing to show for these filters.</p>
            ) : (
                <div className="mt-3">
                    <ReportChart chart={chart} />
                    {folded ? (
                        <details className="mt-2">
                            <summary className="cursor-pointer text-sm link">Figures ({chart.rows.length} rows)</summary>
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
            <PageHeader
                title="Analytics"
                icon={ChartColumn}
                description="Postings observed from the enabled sources and your own search. Not a measure of the whole job market."
            />

            <nav aria-label="Dashboards" className="mb-4 flex w-fit max-w-full flex-wrap gap-1 rounded-xl bg-muted/60 p-1 text-sm">
                {Object.entries(options.sections).map(([name, label]) => (
                    <Link
                        key={name}
                        href={sectionUrl(name)}
                        aria-current={name === section ? 'page' : undefined}
                        className={cn(
                            'rounded-lg px-3 py-1.5 font-medium text-muted-foreground transition-colors hover:text-foreground',
                            name === section && 'bg-card text-foreground shadow-sm ring-1 ring-foreground/10',
                        )}
                    >
                        {label}
                    </Link>
                ))}
            </nav>

            <form key={JSON.stringify(filters)} onSubmit={apply} aria-label="Analytics filters" className="rounded-xl border bg-card p-5">
                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    <DateField label="From" name="from" value={filters.from} />
                    <DateField label="To" name="to" value={filters.to} />
                    <Select label="Count" name="basis" value={filters.basis} options={options.bases} />
                    <Select label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="All sources" />
                    <Select label="Role" name="role" value={filters.role} options={options.roles} emptyLabel="Any role" />
                    <Select label="Seniority" name="seniority" value={filters.seniority} options={options.seniorities} emptyLabel="Any seniority" />
                    <Select label="Work mode" name="work_mode" value={filters.work_mode} options={options.workModes} emptyLabel="Any work mode" />
                </div>
                <button type="submit" className={`mt-4 ${buttonVariants()}`}>
                    <ListFilter aria-hidden="true" />
                    Apply
                </button>
                {Object.values(errors).map((message) => (
                    <p key={message} role="alert" className="mt-2 text-sm text-destructive">
                        {message}
                    </p>
                ))}
            </form>

            {context.asOf === null ? (
                <Alert role="status" className="mt-6 border-warning/30 bg-warning/10 text-warning">
                    <Clock aria-hidden="true" />
                    <AlertTitle className="font-normal text-foreground">
                        No facts have been built for these days yet. They are built every hour; to build them now run{' '}
                        <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs">php artisan analytics:rebuild</code>.
                    </AlertTitle>
                </Alert>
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
