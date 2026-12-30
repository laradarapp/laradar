<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { countColumn, mainColumn } from '@/composables/eventColumns.js';
import { formatHeadline, formatNumberOf } from '@/composables/formatCount.js';
import { formatAgo } from '@/composables/formatTime.js';
import { periods as names } from '@/composables/periods.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const figures = computed(() => {
    const { events, previous, groups, unhandled, unhandled_groups: unhandledGroups, handled, users } = props.summary;

    return [
        {
            label: 'Exceptions',
            value: formatHeadline(events),
            note: comparePeriods(events, previous, props.period.value),
            tone: events > previous ? 'warning' : undefined,
        },
        { label: 'Groups', value: formatHeadline(groups) },
        {
            label: 'Unhandled',
            value: formatHeadline(unhandled),
            note: `In ${formatNumberOf(unhandledGroups, ['group', 'groups'])}`,
            tone: unhandled > 0 ? 'error' : undefined,
        },
        { label: 'Handled', value: formatHeadline(handled), note: 'Reported and caught' },
        { label: 'Users affected', value: formatHeadline(users), note: 'Signed-in users only' },
    ];
});

const series = [
    { key: 'handled', label: 'Handled', colour: '--chart-bar' },
    { key: 'unhandled', label: 'Unhandled', colour: '--error' },
];

const columns = [
    { key: 'exception', label: 'Exception', sortable: true },
    { key: 'location', label: 'Thrown in', class: 'w-[262px]', sortable: true },
    { key: 'is_unhandled', label: 'State', class: 'w-28' },
    mainColumn('total', 'Count', 'w-[82px]'),
    countColumn('users', 'Users', 'w-18'),
    {
        ...countColumn('last_seen', 'Last seen', 'w-[116px]'),
        cell: 'text-xs text-ink-muted',
        format: (time) => formatAgo(new Date(time)),
    },
];

/** The end of a path such as "app/Http/Controllers/CheckoutController.php:88". */
const fileName = (location) => location.split('/').pop();
</script>

<template>
    <AppEventPage
        title="Exceptions"
        noun="exceptions"
        source="Exception"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Exceptions per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No exception matches this search."
            row-class="h-[59px]"
            :query="query"
            :paging="table"
            :noun="['group', 'groups']"
            search-label="Search exceptions"
        >
            <template #exception="{ row }">
                <span class="block truncate font-mono text-xs font-medium" :title="row.exception">{{ row.exception }}</span>
                <span class="mt-0.5 block truncate text-xs text-ink-muted" :title="row.message">{{ row.message }}</span>
            </template>
            <template #location="{ row }">
                <span class="block truncate font-mono text-xs text-ink-muted" :title="row.location">
                    {{ fileName(row.location) }}
                </span>
            </template>
            <template #is_unhandled="{ row }">
                <span class="flex items-center gap-2 text-xs" :class="row.is_unhandled ? 'text-ink' : 'text-ink-muted'">
                    <span
                        class="size-1.5 rounded-full"
                        :class="row.is_unhandled ? 'bg-error' : 'bg-ink-muted'"
                        aria-hidden="true"
                    />
                    {{ row.is_unhandled ? 'Unhandled' : 'Handled' }}
                </span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
