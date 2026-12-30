<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatHeadline } from '@/composables/formatCount.js';
import { formatDuration } from '@/composables/formatDuration.js';
import { formatShare } from '@/composables/formatPercent.js';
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
    const { events, previous, successful, failed, average, slowest, p95, p99 } = props.summary;

    return [
        { label: 'Command runs', value: formatHeadline(events), note: comparePeriods(events, previous, props.period.value) },
        { label: 'Successful', value: formatHeadline(successful), note: `${formatShare(successful, events)} of runs` },
        {
            label: 'Failed',
            value: formatHeadline(failed),
            note: 'Exit code other than 0',
            tone: failed > 0 ? 'error' : undefined,
        },
        { label: 'Average duration', value: formatDuration(average), note: `Longest run ${formatDuration(slowest)}` },
        { label: 'p95 duration', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
    ];
});

const series = [
    { key: 'successful', label: 'Successful', colour: '--chart-bar' },
    { key: 'failed', label: 'Failed', colour: '--error' },
];

const columns = [
    { key: 'command', label: 'Command', sortable: true },
    countColumn('successful', 'Successful', 'w-[122px]'),
    troubleColumn('failed', 'Failed', 'w-[102px]'),
    mainColumn('total', 'Total', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[116px]'),
];
</script>

<template>
    <AppEventPage
        title="Commands"
        noun="commands"
        source="Command"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Command runs per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No command matches this search."
            :query="query"
            :paging="table"
            :noun="['command', 'commands']"
            search-label="Search commands"
        >
            <template #command="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.command">{{ row.command }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
