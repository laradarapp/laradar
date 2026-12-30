<script setup>
import { computed, nextTick, onScopeDispose, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppEmptyPeriod from '@/Components/AppEmptyPeriod.vue';
import AppEventSkeleton from '@/Components/AppEventSkeleton.vue';
import AppFiguresError from '@/Components/AppFiguresError.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppPeriodSelector from '@/Components/AppPeriodSelector.vue';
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

const hasFailed = ref(false);

const state = computed(() => {
    const parts = [props.summary, props.chart, props.table];

    if (parts.includes(null)) {
        return 'unavailable';
    }

    if (parts.includes(undefined)) {
        return hasFailed.value ? 'failed' : 'loading';
    }

    // Not the headline, which can be zero while there are events, such as writes to a cache that is never read.
    return props.summary.events === 0 ? 'empty' : 'ready';
});

// The request for the figures can also end without them, when the network or the server fails.
const stopListening = [
    router.on('finish', async ({ detail: { visit } }) => {
        if (visit.only.includes('summary') && !visit.cancelled && !visit.interrupted) {
            await nextTick();
            hasFailed.value = state.value === 'loading' || state.value === 'failed';
        }
    }),
    // Instead of Inertia's window with the server's error page, which would cover this one. Only for the figures: when a
    // link fails in the meantime, that window is all there is to see. The first request for them is Inertia's own, so
    // this is the one place to reach it.
    router.on('start', ({ detail: { visit } }) => {
        if (visit.only.includes('summary')) {
            visit.onHttpException = () => false;
        }
    }),
];
onScopeDispose(() => stopListening.forEach((stop) => stop()));
</script>

<template>
    <AppPageHeader
        :title="title"
        :subtitle="`Last ${names[period.value].name}, to ${formatClock(new Date(period.now * 1_000))} today`"
    >
        <AppPeriodSelector :periods="periods" :current="period.value" />
    </AppPageHeader>

    <AppFiguresError v-if="state === 'unavailable'" :title="`${source} data is unavailable`">
        Laradar cannot reach its event storage, so there are no figures to show for this page. Your apps are not affected:
        new events are still being accepted and are held on disk until storage is back.
    </AppFiguresError>
    <AppFiguresError v-else-if="state === 'failed'" :title="`${source} data could not be loaded`">
        The request for these figures failed. Check your connection, then try again. If it keeps failing, the log of the
        Laradar server says why.
    </AppFiguresError>
    <AppEventSkeleton v-else-if="state === 'loading'" :figures="figures" />
    <AppEmptyPeriod v-else-if="state === 'empty'" :noun="noun" :periods="periods" :current="period.value" />
    <slot v-else />
</template>
