<script setup>
import { computed } from 'vue';
import AppEmptyPeriod from '@/Components/AppEmptyPeriod.vue';
import AppFiguresError from '@/Components/AppFiguresError.vue';
import AppLoading from '@/Components/AppLoading.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppPeriodSelector from '@/Components/AppPeriodSelector.vue';
import { formatClock } from '@/composables/formatTime.js';
import { periods as names } from '@/composables/periods.js';
import { useDelayed } from '@/composables/useDelayed.js';
import { useFiguresRequest } from '@/composables/useFiguresRequest.js';

const props = defineProps({
    title: { type: String, required: true },
    // several of the events, such as "requests"
    noun: { type: String, required: true },
    // whose data is unavailable, such as "Request"
    source: { type: String, required: true },
    // { value, width, now }
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    // These three arrive after the page, together. Each is null when ClickHouse is unavailable.
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
    // what useKept() gives: the props of the same page for another period, which the slots show until the three are there
    kept: { type: [Object, null], default: null },
    // The next two are for the page of one group. { href, label } of the page with all groups
    back: { type: Object, default: null },
    // what else to say beside the period
    addition: { type: String, default: null },
    // the names of further props to ask for with the figures
    alsoAsk: { type: Array, default: () => [] },
});

const hasFailed = useFiguresRequest('summary', () => [props.summary, props.chart, props.table].includes(undefined));
// What "Try again" asks for.
const parts = computed(() => ['period', 'summary', 'chart', 'table', 'query', ...props.alsoAsk]);

const subtitle = computed(() => {
    const period = `Last ${names[props.period.value].name}, to ${formatClock(new Date(props.period.now * 1_000))} today`;

    return props.addition ? `${period} · ${props.addition}` : period;
});

const state = computed(() => {
    const figures = [props.summary, props.chart, props.table];

    if (figures.includes(null)) {
        return 'unavailable';
    }

    if (figures.includes(undefined)) {
        if (hasFailed.value) {
            return 'failed';
        }

        if (!props.kept) {
            return 'loading';
        }
    }

    // Not the headline, which can be zero while there are events, such as writes to a cache that is never read.
    return (props.kept ?? props).summary.events === 0 ? 'empty' : 'ready';
});

const isDimmed = useDelayed(() => props.kept !== null);
</script>

<template>
    <AppPageHeader :title="title" :subtitle="subtitle" :back="back">
        <AppPeriodSelector :periods="periods" :current="period.value" />
    </AppPageHeader>

    <AppFiguresError v-if="state === 'unavailable'" :only="parts" :title="`${source} data is unavailable`">
        Laradar cannot reach its event storage, so there are no figures to show for this page. Your apps are not affected:
        new events are still being accepted and are held on disk until storage is back.
    </AppFiguresError>
    <AppFiguresError v-else-if="state === 'failed'" :only="parts" :title="`${source} data could not be loaded`">
        The request for these figures failed. Check your connection, then try again. If it keeps failing, the log of the
        Laradar server says why.
    </AppFiguresError>
    <AppLoading v-else-if="state === 'loading'" class="min-h-140 flex-1" />
    <template v-else>
        <!-- Nobody hears what is inert, nor that it is. -->
        <p class="sr-only" role="status">{{ isDimmed ? 'Loading the new figures' : '' }}</p>
        <!-- A click on what is old would be about rows that are about to go. -->
        <div class="flex flex-col gap-4" :class="{ 'is-old': isDimmed }" :inert="kept !== null">
            <slot v-if="state === 'empty'" name="empty">
                <AppEmptyPeriod :noun="noun" :periods="periods" :current="(kept ?? props).period.value" />
            </slot>
            <slot v-else />
        </div>
    </template>
</template>
