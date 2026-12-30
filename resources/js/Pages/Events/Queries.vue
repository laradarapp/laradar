<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { durationColumn, mainColumn } from '@/composables/eventColumns.js';
import { formatHeadline } from '@/composables/formatCount.js';
import { formatDuration } from '@/composables/formatDuration.js';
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
    const { events, previous, total_time: totalTime, average, slowest, p95, p99, groups } = props.summary;

    return [
        { label: 'Queries', value: formatHeadline(events), note: comparePeriods(events, previous, props.period.value) },
        { label: 'Total time', value: formatDuration(totalTime), note: 'Across all connections' },
        { label: 'Average duration', value: formatDuration(average), note: `Slowest query ${formatDuration(slowest)}` },
        { label: 'p95 duration', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
        { label: 'Distinct queries', value: formatHeadline(groups), note: 'Grouped by statement' },
    ];
});

const series = [{ key: 'total', label: 'Queries', colour: '--chart-bar' }];

const columns = [
    { key: 'query', label: 'Query', sortable: true },
    { key: 'connection', label: 'Connection', class: 'w-[102px]', cell: 'text-xs text-ink-muted', sortable: true },
    mainColumn('total', 'Calls', 'w-28'),
    { ...durationColumn('total_time', 'Total time', 'w-28'), cell: 'text-ink-secondary' },
    durationColumn('average', 'Average', 'w-23'),
    durationColumn('p95', 'p95', 'w-[106px]'),
];
</script>

<template>
    <AppEventPage
        title="Queries"
        noun="queries"
        source="Query"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Queries per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No query matches this search."
            :query="query"
            :paging="table"
            :noun="['query', 'queries']"
            search-label="Search queries"
        >
            <template #query="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.query">{{ row.query }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
