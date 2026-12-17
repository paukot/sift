import { Head, router, usePage } from '@inertiajs/react';
import { ChartColumn, Clock, Download, ListFilter } from 'lucide-react';
import { type FormEvent, lazy, Suspense, useId } from 'react';
import DataTable from '@/components/DataTable';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import PageHeader from '@/components/PageHeader';
import SegmentedNav from '@/components/SegmentedNav';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { AnalyticsChart, AnalyticsContext, AnalyticsFilters, AnalyticsPageProps } from '@/contracts/pages';

/** Loaded on demand so the charting library stays out of the page's own chunk and the figures render before it arrives. */
const ReportChart = lazy(() => import('@/components/ReportChart'));

/** Rows shown before a long table is folded away. */
const OPEN_ROWS = 12;

function query(filters: AnalyticsFilters, extra: Record<string, string>): Record<string, string> {
    return Object.fromEntries(Object.entries({ ...filters, ...extra }).filter(([, value]) => value !== ''));
}

function SelectField({
    label,
    name,
    value,
    options,
    emptyLabel,
}: {
    label: string;
    name: string;
    value: string;
    options: Record<string, string>;
    emptyLabel?: string;
}) {
    const id = useId();

    return (
        <FormField label={label} htmlFor={id}>
            <NativeSelect id={id} name={name} defaultValue={value} className="w-full">
                {emptyLabel !== undefined && <NativeSelectOption value="">{emptyLabel}</NativeSelectOption>}
                {Object.entries(options).map(([key, text]) => (
                    <NativeSelectOption key={key} value={key}>
                        {text}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </FormField>
    );
}

function DateField({ label, name, value }: { label: string; name: string; value: string }) {
    const id = useId();

    return (
        <FormField label={label} htmlFor={id}>
            <Input id={id} type="date" name={name} defaultValue={value} />
        </FormField>
    );
}

function cell(value: string | number | null): string {
    if (value === null) {
        return '—';
    }

    return typeof value === 'number' ? value.toLocaleString('en-GB') : value;
}

function ChartDataTable({ chart }: { chart: AnalyticsChart }) {
    return (
        <DataTable embedded label={`${chart.title} figures, scrollable`} caption={chart.title}>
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
        </DataTable>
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
        <p className="text-xs leading-5 text-muted-foreground">
            {filters.from} to {filters.to} ({context.timezone}) · counting {context.basisLabel} · filters: {chosen.length === 0 ? 'none' : chosen.join(', ')} · sources: {health} · refreshed{' '}
            {context.refreshedAt === null ? 'never' : <LocalTime value={context.refreshedAt} />} · {context.version}
        </p>
    );
}

function ChartCard({
    chart,
    context,
    filters,
    options,
    exportUrl,
}: {
    chart: AnalyticsChart;
    context: AnalyticsContext;
    filters: AnalyticsFilters;
    options: AnalyticsPageProps['options'];
    exportUrl: (format: string) => string;
}) {
    const headingId = useId();
    const drawn = chart.kind !== 'table' && chart.rows.length > 0;
    const folded = drawn || chart.rows.length > OPEN_ROWS;

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6">
            <div className="flex flex-col gap-1">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id={headingId} className="text-base font-semibold text-foreground">
                        {chart.title}
                    </h2>
                    <div className="flex gap-1.5">
                        <a
                            href={exportUrl('csv')}
                            className={buttonVariants({ variant: 'ghost', size: 'xs' })}
                            aria-label={`Download ${chart.title} as CSV`}
                        >
                            <Download aria-hidden="true" />
                            CSV
                        </a>
                        <a
                            href={exportUrl('json')}
                            className={buttonVariants({ variant: 'ghost', size: 'xs' })}
                            aria-label={`Download ${chart.title} as JSON`}
                        >
                            <Download aria-hidden="true" />
                            JSON
                        </a>
                    </div>
                </div>
                <p className="text-sm text-foreground-secondary">
                    Sample: <span className="font-medium tabular-nums text-foreground">{chart.sample.toLocaleString('en-GB')}</span> {chart.sampleOf}
                </p>
                <ContextLine context={context} filters={filters} options={options} />
                {chart.notes.map((note) => (
                    <p key={note} className="text-sm leading-6 text-warning">
                        {note}
                    </p>
                ))}
            </div>

            {chart.rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">Nothing to show for these filters.</p>
            ) : (
                <div className="flex flex-col gap-3">
                    {chart.kind !== 'table' && chart.category !== null ? (
                        <Suspense fallback={<div className="h-[260px]" aria-hidden />}>
                            <ReportChart chart={chart} />
                        </Suspense>
                    ) : null}
                    {folded ? (
                        <details>
                            <summary className="link text-sm">Figures ({chart.rows.length} rows)</summary>
                            <div className="mt-3">
                                <ChartDataTable chart={chart} />
                            </div>
                        </details>
                    ) : (
                        <ChartDataTable chart={chart} />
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

    const navItems = Object.entries(options.sections).map(([name, label]) => ({
        label,
        href: sectionUrl(name),
        active: name === section,
    }));

    return (
        <>
            <Head title="Analytics" />
            <PageHeader
                title="Analytics"
                icon={ChartColumn}
                description="Postings observed from the enabled sources and your own search. Not a measure of the whole job market."
            />

            <SegmentedNav label="Dashboards" items={navItems} />

            <form
                key={JSON.stringify(filters)}
                onSubmit={apply}
                aria-label="Analytics filters"
                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 shadow-xs sm:p-6"
            >
                <div className="grid gap-4 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                    <DateField label="From" name="from" value={filters.from} />
                    <DateField label="To" name="to" value={filters.to} />
                    <SelectField label="Count" name="basis" value={filters.basis} options={options.bases} />
                    <SelectField label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="All sources" />
                    <SelectField label="Role" name="role" value={filters.role} options={options.roles} emptyLabel="Any role" />
                    <SelectField label="Seniority" name="seniority" value={filters.seniority} options={options.seniorities} emptyLabel="Any seniority" />
                    <SelectField label="Work mode" name="work_mode" value={filters.work_mode} options={options.workModes} emptyLabel="Any work mode" />
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit">
                        <ListFilter aria-hidden="true" />
                        Apply
                    </Button>
                </div>
                {Object.values(errors).map((message) => (
                    <p key={message} role="alert" className="text-sm font-medium text-destructive">
                        {message}
                    </p>
                ))}
            </form>

            {context.asOf === null ? (
                <Alert role="status" variant="warning">
                    <Clock aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        No facts have been built for these days yet. They are built every hour; to build them now run{' '}
                        <code className="rounded bg-muted px-1.5 py-0.5 font-mono text-xs text-foreground">
                            php artisan analytics:rebuild
                        </code>
                        .
                    </AlertTitle>
                </Alert>
            ) : (
                <div className="flex flex-col gap-6">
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
