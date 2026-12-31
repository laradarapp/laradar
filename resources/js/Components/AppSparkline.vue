<script setup>
import { computed, onMounted, onUnmounted, shallowRef, useTemplateRef } from 'vue';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import VChart from 'vue-echarts';
import { hoverLabel, placeLabel, tooltip } from '@/composables/chart.js';
import { formatNumberOf } from '@/composables/formatCount.js';
import { watchColours } from '@/composables/watchColours.js';

use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const props = defineProps({
    // numbers of events from the oldest to the newest
    values: { type: Array, required: true },
    // the time that each of them covers, in words
    spans: { type: Array, required: true },
    // what it shows, in words, for those who cannot see it
    label: { type: String, required: true },
});

const colour = shallowRef();
let stopWatching;

onMounted(() => {
    stopWatching = watchColours(['--accent'], (current) => (colour.value = current['--accent']));
});
onUnmounted(() => stopWatching());

const root = useTemplateRef('root');

const labelOf = ([{ dataIndex }]) =>
    hoverLabel(props.spans[dataIndex], [{ label: formatNumberOf(props.values[dataIndex], ['event', 'events']) }]);

/** The line is lower than its label, which therefore has the whole card around it. */
function position(pointer, _, __, ___, { contentSize }) {
    const line = root.value.getBoundingClientRect();
    const card = root.value.closest('[data-card]').getBoundingClientRect();

    return placeLabel(pointer, contentSize, {
        left: card.left - line.left,
        top: card.top - line.top,
        right: card.right - line.left,
        bottom: card.bottom - line.top,
    });
}

const option = computed(() => ({
    animation: false,
    tooltip: { ...tooltip, formatter: labelOf, position },
    // Room for half of the line's width.
    grid: { top: 1, right: 1, bottom: 1, left: 1 },
    xAxis: { type: 'category', show: false, boundaryGap: false },
    // From zero, and with nothing but zeros the line stays at the bottom.
    yAxis: { type: 'value', show: false, min: 0, max: Math.max(1, ...props.values) },
    series: [
        {
            type: 'line',
            silent: true,
            symbol: 'none',
            lineStyle: { width: 1.5, cap: 'round', join: 'round', color: colour.value },
            data: props.values,
        },
    ],
}));
</script>

<template>
    <div ref="root" class="h-6 w-45" role="img" :aria-label="label">
        <VChart :option="option" />
    </div>
</template>
