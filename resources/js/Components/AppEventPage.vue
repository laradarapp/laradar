<script setup>
import { computed } from 'vue';
import AppEmptyPeriod from '@/Components/AppEmptyPeriod.vue';
import AppEventSkeleton from '@/Components/AppEventSkeleton.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppPeriodSelector from '@/Components/AppPeriodSelector.vue';
import AppStorageUnavailable from '@/Components/AppStorageUnavailable.vue';
import { formatClock } from '@/composables/formatTime.js';
import { periods as names } from '@/composables/periods.js';

const props = defineProps({
    title: { type: String, required: true },
    // several of the events, such as "requests"
    noun: { type: String, required: true },
    // whose data is unavailable, such as "Request"
    source: { type: String, required: true },
    // the number of figures above the chart, for the skeleton
    figures: { type: Number, default: 5 },
    // { value, width, now }
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    // These three arrive after the page, together. Each is null when ClickHouse is unavailable.
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const state = computed(() => {
    const parts = [props.summary, props.chart, props.table];

    if (parts.includes(null)) {
        return 'unavailable';
    }

    if (parts.includes(undefined)) {
        return 'loading';
    }

    // Not the headline, which can be zero while there are events, such as writes to a cache that is never read.
    return props.summary.events === 0 ? 'empty' : 'ready';
});
</script>

<template>
    <AppPageHeader
        :title="title"
        :subtitle="`Last ${names[period.value].name}, to ${formatClock(new Date(period.now * 1_000))} today`"
    >
        <AppPeriodSelector :periods="periods" :current="period.value" />
    </AppPageHeader>

    <AppStorageUnavailable v-if="state === 'unavailable'" :noun="source" />
    <AppEventSkeleton v-else-if="state === 'loading'" :figures="figures" />
    <AppEmptyPeriod v-else-if="state === 'empty'" :noun="noun" :periods="periods" :current="period.value" />
    <slot v-else />
</template>
