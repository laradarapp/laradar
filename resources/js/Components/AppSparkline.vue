<script setup>
import { computed, onMounted, onUnmounted, shallowRef } from 'vue';
import { LineChart } from 'echarts/charts';
import { GridComponent } from 'echarts/components';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import VChart from 'vue-echarts';
import { watchColours } from '@/composables/watchColours.js';

use([LineChart, GridComponent, CanvasRenderer]);

const props = defineProps({
    // numbers from the oldest to the newest
    values: { type: Array, required: true },
    // what it shows, in words, for those who cannot see it
    label: { type: String, required: true },
});

const colour = shallowRef();
let stopWatching;

onMounted(() => {
    stopWatching = watchColours(['--accent'], (current) => (colour.value = current['--accent']));
});
onUnmounted(() => stopWatching());

const option = computed(() => ({
    animation: false,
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
    <div class="h-6 w-45" role="img" :aria-label="label">
        <VChart :option="option" />
    </div>
</template>
