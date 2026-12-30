<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { agoColumn, countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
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
    const { events, previous, timed, processed, skipped, failed, average, p95 } = props.summary;
    // Nobody knows how long a run in the background took, and one that was skipped took no time.
    const duration = (microseconds) => (timed === 0 ? '–' : formatDuration(microseconds));

    return [
        { label: 'Task runs', value: formatHeadline(events), note: comparePeriods(events, previous, props.period.value) },
        { label: 'Processed', value: formatHeadline(processed), note: `${formatShare(processed, events)} of runs` },
        {
            label: 'Skipped',
            value: formatHeadline(skipped),
            note: 'Still running or filtered out',
            tone: skipped > 0 ? 'warning' : undefined,
        },
        {
            label: 'Failed',
            value: formatHeadline(failed),
            note: `${formatShare(failed, events)} of runs`,
            tone: failed > 0 ? 'error' : undefined,
        },
        { label: 'Average duration', value: duration(average), note: `p95 ${duration(p95)}` },
    ];
});

const series = [
    { key: 'processed', label: 'Processed', colour: '--chart-bar' },
    { key: 'skipped', label: 'Skipped', colour: '--warning' },
    { key: 'failed', label: 'Failed', colour: '--error' },
];

const columns = [
    { key: 'task', label: 'Task', sortable: true },
    { key: 'schedule', label: 'Schedule', class: 'w-[142px]', cell: 'truncate font-mono text-xs text-ink-muted', sortable: true },
    mainColumn('processed', 'Processed', 'w-28'),
    countColumn('skipped', 'Skipped', 'w-[102px]'),
    troubleColumn('failed', 'Failed', 'w-23'),
    durationColumn('average', 'Average', 'w-[102px]'),
    agoColumn('last_run', 'Last run', 'w-[136px]'),
];
</script>

<template>
    <AppEventPage
        title="Scheduled tasks"
        noun="scheduled tasks"
        source="Scheduled task"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Task runs per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No task matches this search."
            :query="query"
            :paging="table"
            :noun="['task', 'tasks']"
            search-label="Search tasks"
        >
            <template #task="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.task">{{ row.task }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
