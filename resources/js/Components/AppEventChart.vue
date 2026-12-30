<script setup>
import { computed, onMounted, onUnmounted, shallowRef } from 'vue';
import { BarChart } from 'echarts/charts';
import { GridComponent } from 'echarts/components';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import VChart from 'vue-echarts';
import { barLengths, chartLabels, describeChart } from '@/composables/chart.js';
import { watchColours } from '@/composables/watchColours.js';

use([BarChart, GridComponent, CanvasRenderer]);

// Of the box below, without the margin at its top.
const PLOT_HEIGHT = 106;

const props = defineProps({
    title: { type: String, required: true },
    // { starts: the start of each bar in seconds, series: { name: a number for each bar } }
    chart: { type: Object, required: true },
    // the width of a bar in seconds
    width: { type: Number, required: true },
    // { key, label, colour: a CSS variable }, from the bottom of a bar to its top
    series: { type: Array, required: true },
});

const colours = shallowRef({});
let stopWatching;

onMounted(() => {
    stopWatching = watchColours(
        props.series.map((series) => series.colour),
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

const option = computed(() => ({
    animation: false,
    grid: { top: 4, right: 0, bottom: 0, left: 0 },
    xAxis: { type: 'category', show: false, data: props.chart.starts },
    yAxis: { type: 'value', show: false, max: 'dataMax' },
    series: props.series.map((series, index) => ({
        type: 'bar',
        stack: 'all',
        barCategoryGap: '10%',
        silent: true,
        itemStyle: { color: colours.value[series.colour] },
        data: lengths.value[index],
    })),
}));
</script>

<template>
    <section class="rounded-lg border border-line bg-surface">
        <div class="flex h-[46px] items-center justify-between px-5">
            <h2 class="text-sm font-semibold">{{ title }}</h2>
            <ul v-if="series.length > 1" class="flex gap-4 text-xs text-ink-muted">
                <li v-for="{ key, label, colour } in series" :key="key" class="flex items-center gap-1.5">
                    <span class="size-2 rounded-full" :style="{ backgroundColor: `var(${colour})` }" aria-hidden="true" />
                    {{ label }}
                </li>
            </ul>
        </div>
        <div class="flex flex-col gap-2 px-5 pb-4">
            <div class="h-[110px]" role="img" :aria-label="describeChart(title, series, chart.series)">
                <VChart :option="option" autoresize />
            </div>
            <div class="relative h-3.5 text-[11px] leading-[1.2] text-ink-faint" aria-hidden="true">
                <span v-for="label in labels" :key="label.left" class="absolute" :style="{ left: `${label.left}%` }">
                    {{ label.text }}
                </span>
                <span class="absolute right-0">now</span>
            </div>
        </div>
    </section>
</template>
