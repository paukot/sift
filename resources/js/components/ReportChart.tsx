import { BarChart, LineChart } from 'echarts/charts';
import { AriaComponent, GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import * as echarts from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import ReactEChartsCore from 'echarts-for-react/lib/core';
import type { AnalyticsChart } from '@/contracts/pages';

echarts.use([BarChart, LineChart, AriaComponent, GridComponent, LegendComponent, TooltipComponent, CanvasRenderer]);

/**
 * Draws the plotted columns of a chart. The table beside it holds the same figures, so the drawing adds nothing a reader
 * without it would miss. Days run left to right; named categories are listed top to bottom so long names stay readable.
 */
export default function ReportChart({ chart }: { chart: AnalyticsChart }) {
    const category = chart.category;

    if (chart.kind === 'table' || category === null || chart.rows.length === 0) {
        return null;
    }

    const overTime = category === 'date';
    const categories = chart.rows.map((row) => String(row[category]));
    const labels = new Map(chart.columns.map((column) => [column.key, column.label]));
    const categoryAxis = { type: 'category' as const, data: categories, inverse: !overTime };
    const valueAxis = { type: 'value' as const, minInterval: 1 };

    const option = {
        aria: { enabled: true },
        animation: false,
        tooltip: { trigger: 'axis' as const },
        legend: chart.series.length > 1 ? { top: 0 } : undefined,
        grid: { left: 8, right: 16, top: chart.series.length > 1 ? 32 : 8, bottom: 8, containLabel: true },
        xAxis: overTime ? categoryAxis : valueAxis,
        yAxis: overTime ? valueAxis : categoryAxis,
        series: chart.series.map((key) => ({
            name: labels.get(key) ?? key,
            type: chart.kind === 'line' ? ('line' as const) : ('bar' as const),
            data: chart.rows.map((row) => row[key]),
        })),
    };

    const height = overTime ? 260 : Math.max(160, categories.length * 26 * Math.max(1, chart.series.length * 0.7));

    return <ReactEChartsCore echarts={echarts} option={option} notMerge style={{ height }} />;
}
