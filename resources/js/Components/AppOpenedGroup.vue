<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { drillDown, eventHref } from '@/composables/drillDown.js';
import { formatCount } from '@/composables/formatCount.js';
import { periods as names } from '@/composables/periods.js';

const props = defineProps({
    // one of those in drillDown.js
    type: { type: String, required: true },
    // of the table, which this is shown below
    row: { type: Object, required: true },
    // { id, chart, rows, total } of the open row. undefined while it loads, null when ClickHouse is unavailable
    opened: { type: [Object, null], default: undefined },
    // whether the request for it ended without it
    hasFailed: { type: Boolean, default: false },
    // { value, width }
    period: { type: Object, required: true },
});

defineEmits(['retry']);

const page = usePage();
const definition = computed(() => drillDown[props.type]);
const chartClass = computed(() => definition.value.chartClass ?? 'w-[36%]');
// Of the list: as wide as what it holds, or less if it can be long.
const widths = computed(() =>
    definition.value.columns.map(({ canBeLong }) => (canBeLong ? 'minmax(0, max-content)' : 'max-content')).join(' '),
);
const isLoaded = computed(() => props.opened?.id === props.row.id);
const title = computed(() => `${definition.value.nameOf(props.row)} over the last ${names[props.period.value].name}`);
const textOf = ({ key, format }, event) => (format ? format(event[key]) : event[key]);
const hrefOf = (column, event) => eventHref(column, event, page.props.environment.uuid, props.period.value);
const href = computed(() =>
    changeQuery(`/environments/${page.props.environment.uuid}/${props.type}/${props.row.id}`, { period: props.period.value }),
);
</script>

<template>
    <div class="h-[266px] border-t border-line bg-page text-xs">
        <div v-if="isLoaded" class="flex h-full">
            <section class="shrink-0 border-r border-line p-4" :class="chartClass">
                <h3 class="mb-2.5 truncate font-semibold" :title="title">{{ title }}</h3>
                <AppEventChart :title="title" :chart="opened.chart" :width="period.width" :series="definition.series" />
            </section>
            <section class="min-w-0 flex-1 p-4">
                <div class="flex justify-between gap-4">
                    <h3 class="font-semibold">Latest {{ definition.lines[1] }}</h3>
                    <Link :href="href" class="font-semibold text-accent-ink hover:underline">All {{ formatCount(opened.total) }}</Link>
                </div>
                <!-- A grid, because it gives every column its whole text while there is room, and then cuts the longest first. It is no
                table to a screen reader without the roles. -->
                <table class="grid justify-between gap-x-4" :style="{ gridTemplateColumns: widths }" role="table">
                    <thead class="contents" role="rowgroup">
                        <tr class="col-span-full grid h-7 grid-cols-subgrid items-center text-ink-muted" role="row">
                            <th
                                v-for="column in definition.columns"
                                :key="column.key"
                                scope="col"
                                class="truncate font-medium"
                                :class="column.align === 'right' ? 'text-right' : 'text-left'"
                                role="columnheader"
                            >
                                {{ column.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody class="contents" role="rowgroup">
                        <!-- Two events can be equal in every column. -->
                        <tr
                            v-for="(event, index) in opened.rows"
                            :key="index"
                            class="col-span-full grid h-[30px] grid-cols-subgrid items-center border-t border-line"
                            role="row"
                        >
                            <!-- The space between columns is the gap, and not that of the page of one group. -->
                            <td
                                v-for="column in definition.columns"
                                :key="column.key"
                                class="truncate p-0!"
                                :class="[column.cell, { 'text-right tabular-nums': column.align === 'right' }]"
                                :title="textOf(column, event)"
                                role="cell"
                            >
                                <AppBadge v-if="column.tone" :tone="column.tone(event[column.key])">
                                    {{ textOf(column, event) }}
                                </AppBadge>
                                <Link
                                    v-else-if="column.leadsTo && hrefOf(column, event)"
                                    :href="hrefOf(column, event)"
                                    class="text-accent-ink hover:underline"
                                    :title="column.leadsTo(event)"
                                    >{{ textOf(column, event) }}</Link
                                >
                                <template v-else>{{ textOf(column, event) }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
        <div v-else-if="hasFailed || opened === null" class="flex h-full flex-col items-center justify-center gap-3" role="alert">
            <p class="text-ink-muted">
                {{
                    hasFailed
                        ? 'The request for these events failed.'
                        : 'Laradar cannot reach its event storage, so there is nothing to show here. New events are still being accepted.'
                }}
            </p>
            <AppButton variant="secondary" size="small" @click="$emit('retry')">Try again</AppButton>
        </div>
        <div v-else class="flex h-full motion-safe:animate-pulse" role="status">
            <span class="sr-only">Loading</span>
            <div class="shrink-0 border-r border-line p-4" :class="chartClass"><span class="block h-full rounded bg-skeleton" /></div>
            <div class="flex flex-1 flex-col justify-between p-4">
                <span v-for="line in 7" :key="line" class="h-3 rounded bg-skeleton" />
            </div>
        </div>
    </div>
</template>
