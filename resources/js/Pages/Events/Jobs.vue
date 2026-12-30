<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatHeadline, formatNumberOf } from '@/composables/formatCount.js';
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
    const { queued, previous, attempts, processed, released, failed, average, p95 } = props.summary;
    // A job that was queued and never tried has taken no time that is known.
    const duration = (microseconds) => (attempts === 0 ? '–' : formatDuration(microseconds));

    return [
        { label: 'Queued', value: formatHeadline(queued), note: comparePeriods(queued, previous, props.period.value) },
        { label: 'Processed', value: formatHeadline(processed), note: `of ${formatNumberOf(attempts, ['attempt', 'attempts'])}` },
        {
            label: 'Released',
            value: formatHeadline(released),
            note: 'Put back to retry',
            tone: released > 0 ? 'warning' : undefined,
        },
        {
            label: 'Failed',
            value: formatHeadline(failed),
            note: `${formatShare(failed, attempts)} of attempts`,
            tone: failed > 0 ? 'error' : undefined,
        },
        { label: 'Average duration', value: duration(average), note: `p95 ${duration(p95)}` },
    ];
});

const series = [
    { key: 'processed', label: 'Processed', colour: '--chart-bar' },
    { key: 'released', label: 'Released', colour: '--warning' },
    { key: 'failed', label: 'Failed', colour: '--error' },
];

const columns = [
    { key: 'job', label: 'Job', sortable: true },
    { key: 'queue', label: 'Queue', class: 'w-[122px]', cell: 'text-xs text-ink-muted', sortable: true },
    countColumn('queued', 'Queued', 'w-[102px]'),
    mainColumn('processed', 'Processed', 'w-[102px]'),
    countColumn('released', 'Released', 'w-23'),
    troubleColumn('failed', 'Failed', 'w-[82px]'),
    countColumn('total', 'Total', 'w-23'),
    durationColumn('average', 'Average', 'w-23'),
    durationColumn('p95', 'p95', 'w-[106px]'),
];
</script>

<template>
    <AppEventPage
        title="Jobs"
        noun="jobs"
        source="Job"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Job attempts per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No job matches this search."
            :query="query"
            :paging="table"
            :noun="['job', 'jobs']"
            search-label="Search jobs"
        >
            <template #job="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.job">{{ row.job }}</span>
            </template>
            <template #queue="{ row }">
                <span class="block truncate" :title="row.queue">{{ row.queue }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
