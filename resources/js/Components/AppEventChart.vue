<script setup>
import { computed, onMounted, onUnmounted, shallowRef } from 'vue';
import { BarChart, LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import VChart from 'vue-echarts';
import { barLengths, chartLabels, describeBar, describeChart, hoverLabel, linePoints, tooltip } from '@/composables/chart.js';
import { watchColours } from '@/composables/watchColours.js';

use([BarChart, LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

// Of the bars, without the margin above them. The boxes below follow from it.
const PLOT_HEIGHT = 176;

const props = defineProps({
    // what it shows, for those who cannot see it
    title: { type: String, required: true },
    // { starts: the start of each bar in seconds, series: { name: a number for each bar } }
    chart: { type: Object, required: true },
    // the width of a bar in seconds
    width: { type: Number, required: true },
    // { key, label, colour: a CSS variable }, from the bottom of a bar to its top
    series: { type: Array, required: true },
    // { key, label, colour } of a series of durations, drawn as a line in a band of its own below the bars (optional)
    line: { type: Object, default: null },
});

const colours = shallowRef({});
let stopWatching;

onMounted(() => {
    stopWatching = watchColours(
        [...props.series, ...(props.line ? [props.line] : [])].map(({ colour }) => colour),
        (current) => (colours.value = current),
    );
});
onUnmounted(() => stopWatching());

const labels = computed(() => chartLabels(props.chart.starts, props.width));

const lengths = computed(() =>
    barLengths(
        props.series.map(({ key }) => props.chart.series[key]),
        PLOT_HEIGHT,
    ),
);

/** What the labels say, for those who cannot point at a bar. */
const figures = computed(() => props.chart.starts.map((_, index) => describeBar(props.chart, props.series, props.line, props.width, index)));

/** For ECharts, which knows only the drawn lengths: it says which bar, and the numbers come from the chart itself. */
function labelOf([{ dataIndex }]) {
    const { time, rows } = figures.value[dataIndex];

    return hoverLabel(time, rows);
}

const bars = computed(() => ({
    animation: false,
    tooltip: { ...tooltip, confine: true, formatter: labelOf },
    grid: { top: 4, right: 0, bottom: 0, left: 0 },
    xAxis: { type: 'category', show: false, data: props.chart.starts },
    yAxis: { type: 'value', show: false, max: 'dataMax' },
    series: props.series.map((series, index) => ({
        type: 'bar',
        stack: 'all',
        barCategoryGap: '30%',
        silent: true,
        itemStyle: { color: colours.value[series.colour] },
        data: lengths.value[index],
    })),
}));

const option = computed(() => {
    if (!props.line) {
        return bars.value;
    }

    const { grid, xAxis, yAxis, series, ...rest } = bars.value;
    const color = colours.value[props.line.colour];

    return {
        ...rest,
        grid: [
            { ...grid, bottom: 'auto', height: PLOT_HEIGHT },
            { top: 192, right: 0, bottom: 0, left: 0 },
        ],
        // The same axis below, so that each point is under the middle of its bar.
        xAxis: [xAxis, { ...xAxis, gridIndex: 1 }],
        yAxis: [yAxis, { ...yAxis, gridIndex: 1, min: 0 }],
        series: [
            ...series,
            {
                type: 'line',
                xAxisIndex: 1,
                yAxisIndex: 1,
                silent: true,
                symbolSize: 4,
                lineStyle: { width: 1.75, cap: 'round', join: 'round' },
                itemStyle: { color },
                areaStyle: { opacity: 0.16 },
                data: linePoints(props.chart.series[props.line.key]),
            },
        ],
    };
});
</script>

<template>
    <div class="flex flex-col gap-2">
        <!-- ECharts lifts its label above everything, but only inside this box. -->
        <div class="isolate" :class="line ? 'h-[232px]' : 'h-[180px]'" role="img" :aria-label="describeChart(title, series, chart.series, line)">
            <VChart :option="option" autoresize />
        </div>
        <!-- A table alone would not stay as small as the class makes it. It is drawn again only for other figures. -->
        <div v-if="figures.length > 0" v-memo="[figures]" class="sr-only">
            <table>
                <caption>{{ title }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Time</th>
                        <th v-for="{ label } in figures[0].rows" :key="label" scope="col">{{ label }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="({ time, rows }, index) in figures" :key="index">
                        <th scope="row">{{ time }}</th>
                        <td v-for="{ label, value } in rows" :key="label">{{ value }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="relative h-3.5 text-[11px] leading-[1.2] text-ink-faint" aria-hidden="true">
            <!-- A label gets no width at all until the chart is wide enough for it, and then more than it can use. -->
            <span
                v-for="label in labels"
                :key="label.left"
                class="absolute overflow-hidden whitespace-nowrap"
                :style="{ left: `${label.left}%`, maxWidth: `calc((100% - ${label.from - 1}px) * 1000)` }"
            >
                {{ label.text }}
            </span>
            <span class="absolute right-0">now</span>
        </div>
    </div>
</template>
