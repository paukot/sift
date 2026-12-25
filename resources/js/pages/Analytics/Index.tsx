import { Head, router, usePage } from '@inertiajs/react';
import { ChartColumn, Clock, Download, ListFilter, SlidersHorizontal, TriangleAlert } from 'lucide-react';
import { type FormEvent, lazy, Suspense, useId, useState } from 'react';
import DataTable from '@/components/DataTable';
import { FactItem, FactList } from '@/components/FactList';
import FormField from '@/components/FormField';
import LocalTime from '@/components/LocalTime';
import MissingSkillsSection from '@/components/MissingSkillsSection';
import PageHeader from '@/components/PageHeader';
import SegmentedNav from '@/components/SegmentedNav';
import { Alert, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { AnalyticsChart, AnalyticsContext, AnalyticsFilters, AnalyticsPageProps } from '@/contracts/pages';
import { cn } from '@/lib/utils';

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
                            <td key={column.key} className={typeof row[column.key] === 'number' ? 'num' : undefined}>
                                {cell(row[column.key] ?? null)}
                            </td>
                        ))}
                    </tr>
                ))}
            </tbody>
        </DataTable>
    );
}

/** What every chart below is measured from: range, filters, timezone, count basis, refresh time and source health. */
function MeasuredFrom({ context, filters, options }: { context: AnalyticsContext; filters: AnalyticsFilters; options: AnalyticsPageProps['options'] }) {
    const chosen = [
        filters.source === '' ? null : (options.sources[filters.source] ?? filters.source),
        filters.role === '' ? null : (options.roles[filters.role] ?? filters.role),
        filters.seniority === '' ? null : (options.seniorities[filters.seniority] ?? filters.seniority),
        filters.work_mode === '' ? null : (options.workModes[filters.work_mode] ?? filters.work_mode),
    ].filter((value) => value !== null);
    const gaps = context.sources.filter((source) => source.gapDays > 0);

    return (
        <section aria-label="What the charts are measured from">
            <FactList columns={3}>
                <FactItem term="Days">
                    <span className="num">
                        {filters.from} – {filters.to}
                    </span>
                    <span className="block text-xs leading-5 text-muted-foreground">{context.timezone}</span>
                </FactItem>
                <FactItem term="Counting">{context.basisLabel}</FactItem>
                <FactItem term="Filters">{chosen.length === 0 ? 'None' : chosen.join(', ')}</FactItem>
                <FactItem term="Refreshed">
                    {context.refreshedAt === null ? 'Never' : <LocalTime value={context.refreshedAt} />}
                    <span className="num block text-xs leading-5 text-muted-foreground">{context.version}</span>
                </FactItem>
                <FactItem term="Sources" className="sm:col-span-2">
                    {context.sources.length === 0 ? (
                        'No source runs recorded'
                    ) : gaps.length === 0 ? (
                        `${context.sources.map((source) => source.name).join(', ')}: no gaps`
                    ) : (
                        <span className="flex items-start gap-2">
                            <TriangleAlert className="mt-1 size-4 shrink-0 text-warning" aria-hidden="true" />
                            <span>
                                {gaps.map((source, index) => (
                                    <span key={source.name}>
                                        {index > 0 && ', '}
                                        {source.name}: <span className="num">{source.gapDays}</span> {source.gapDays === 1 ? 'day' : 'days'} not observed
                                    </span>
                                ))}
                            </span>
                        </span>
                    )}
                </FactItem>
            </FactList>
        </section>
    );
}

function ChartCard({ chart, exportUrl }: { chart: AnalyticsChart; exportUrl: (format: string) => string }) {
    const headingId = useId();
    const drawn = chart.kind !== 'table' && chart.rows.length > 0;
    const folded = drawn || chart.rows.length > OPEN_ROWS;

    return (
        <section aria-labelledby={headingId} className="flex flex-col gap-5 rounded-xl border border-border p-4 sm:p-6">
            <div className="flex flex-col gap-1">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 id={headingId} className="text-lg leading-7 font-semibold text-foreground">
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
                <p className="text-sm leading-6 text-foreground-secondary">
                    Sample: <span className="num text-foreground">{chart.sample.toLocaleString('en-GB')}</span> {chart.sampleOf}
                </p>
                {chart.notes.map((note) => (
                    <p key={note} className="max-w-[80ch] text-sm leading-6 text-muted-foreground">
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

export default function AnalyticsIndex({ section, filters, options, context, charts, missingSkills, urls }: AnalyticsPageProps) {
    const errors = usePage().props.errors;
    const moreFiltersId = useId();
    const [showsMore, setShowsMore] = useState(false);
    const foldedCount = [filters.source, filters.role, filters.seniority, filters.work_mode].filter((value) => value !== '').length;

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
                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:p-5"
            >
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <DateField label="From" name="from" value={filters.from} />
                    <DateField label="To" name="to" value={filters.to} />
                    {/* One grid with the dates from lg up; folded away behind the button below it. */}
                    <div id={moreFiltersId} className={cn('lg:contents', showsMore ? 'contents' : 'max-lg:hidden')}>
                        <SelectField label="Count" name="basis" value={filters.basis} options={options.bases} />
                        <SelectField label="Source" name="source" value={filters.source} options={options.sources} emptyLabel="All sources" />
                        <SelectField label="Role" name="role" value={filters.role} options={options.roles} emptyLabel="Any role" />
                        <SelectField label="Seniority" name="seniority" value={filters.seniority} options={options.seniorities} emptyLabel="Any seniority" />
                        <SelectField label="Work mode" name="work_mode" value={filters.work_mode} options={options.workModes} emptyLabel="Any work mode" />
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit">
                        <ListFilter aria-hidden="true" />
                        Apply
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        aria-expanded={showsMore}
                        aria-controls={moreFiltersId}
                        onClick={() => setShowsMore(!showsMore)}
                        className="lg:hidden"
                    >
                        <SlidersHorizontal aria-hidden="true" />
                        Filters
                        {foldedCount > 0 && <span className="num text-primary">({foldedCount})</span>}
                    </Button>
                </div>
                {Object.values(errors).map((message) => (
                    <p key={message} role="alert" className="text-sm font-medium text-destructive">
                        {message}
                    </p>
                ))}
            </form>

            {missingSkills !== null && <MissingSkillsSection presets={missingSkills} />}

            {context.asOf === null ? (
                <Alert role="status" variant="warning">
                    <Clock aria-hidden="true" />
                    <AlertTitle className="font-normal">
                        No facts have been built for these days yet. They are built every hour; to build them now run{' '}
                        <code className="num rounded-md border border-border px-1.5 py-0.5 text-xs text-foreground">
                            php artisan analytics:rebuild
                        </code>
                        .
                    </AlertTitle>
                </Alert>
            ) : (
                <div className="flex flex-col gap-8">
                    <MeasuredFrom context={context} filters={filters} options={options} />
                    {charts.map((chart) => (
                        <ChartCard
                            key={chart.id}
                            chart={chart}
                            exportUrl={(format) => `${urls.export}?${new URLSearchParams(query(filters, { section, chart: chart.id, format })).toString()}`}
                        />
                    ))}
                </div>
            )}
        </>
    );
}
