import { BarChart, LineChart } from 'echarts/charts';
import { AriaComponent, GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import * as echarts from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import ReactEChartsCore from 'echarts-for-react/lib/core';
import type { AnalyticsChart } from '@/contracts/pages';

echarts.use([BarChart, LineChart, AriaComponent, GridComponent, LegendComponent, TooltipComponent, CanvasRenderer]);

/**
 * Chart colours, written out because ECharts draws on a canvas and cannot read CSS variables. Keep them in step with
 * --chart-1 to --chart-5 and the neutrals in app.css. The neutrals come before amber and red, which mean a status
 * everywhere else.
 */
const palette = ['#00d992', '#f2f2f2', '#8b949e', '#fbbf24', '#ef4444'];
const mutedText = '#8b949e';
const hairline = '#3d3a39';
const gridLine = '#2a2827';
const textStyle = { color: mutedText, fontSize: 12, fontFamily: "'Inter Variable', ui-sans-serif, system-ui, sans-serif" };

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
    const categoryAxis = {
        type: 'category' as const,
        data: categories,
        inverse: !overTime,
        axisLine: { lineStyle: { color: hairline } },
        axisTick: { show: false },
        axisLabel: { color: mutedText },
    };
    const valueAxis = {
        type: 'value' as const,
        minInterval: 1,
        axisLabel: { color: mutedText },
        splitLine: { lineStyle: { color: gridLine } },
    };

    const option = {
        aria: { enabled: true },
        animation: false,
        backgroundColor: 'transparent',
        color: palette,
        textStyle,
        tooltip: {
            trigger: 'axis' as const,
            backgroundColor: '#1a1a1a',
            borderColor: hairline,
            textStyle: { ...textStyle, color: '#f2f2f2' },
            axisPointer: { type: 'shadow' as const, shadowStyle: { color: 'rgba(0, 217, 146, 0.08)' } },
        },
        legend: chart.series.length > 1 ? { top: 0, textStyle, icon: 'roundRect' } : undefined,
        grid: { left: 8, right: 16, top: chart.series.length > 1 ? 32 : 8, bottom: 8, containLabel: true },
        xAxis: overTime ? categoryAxis : valueAxis,
        yAxis: overTime ? valueAxis : categoryAxis,
        series: chart.series.map((key) => ({
            name: labels.get(key) ?? key,
            type: chart.kind === 'line' ? ('line' as const) : ('bar' as const),
            data: chart.rows.map((row) => row[key]),
            ...(chart.kind === 'line'
                ? { smooth: true, symbol: 'circle', symbolSize: 5, lineStyle: { width: 2 } }
                : { barMaxWidth: 22, itemStyle: { borderRadius: overTime ? [4, 4, 0, 0] : [0, 4, 4, 0] } }),
        })),
    };

    const height = overTime ? 260 : Math.max(160, categories.length * 26 * Math.max(1, chart.series.length * 0.7));

    return <ReactEChartsCore echarts={echarts} option={option} notMerge style={{ height }} />;
}
