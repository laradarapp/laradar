<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { agoColumn, durationColumn, mainColumn } from '@/composables/eventColumns.js';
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
    const { events, previous, groups, average, slowest, p95, p99 } = props.summary;

    return [
        { label: 'Notifications sent', value: formatHeadline(events), note: comparePeriods(events, previous, props.period.value) },
        { label: 'Notification types', value: formatHeadline(groups), note: 'Grouped by class and channel' },
        { label: 'Average send time', value: formatDuration(average), note: `Slowest send ${formatDuration(slowest)}` },
        { label: 'p95 send time', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
    ];
});

const series = [{ key: 'sent', label: 'Sent', colour: '--chart-bar' }];

const columns = [
    { key: 'notification', label: 'Notification', sortable: true },
    { key: 'channel', label: 'Channel', class: 'w-[122px]', cell: 'text-xs text-ink-muted', sortable: true },
    mainColumn('sent', 'Sent', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[102px]'),
    agoColumn('last_sent', 'Last sent', 'w-[146px]'),
];
</script>

<template>
    <AppEventPage
        title="Notifications"
        noun="notifications"
        source="Notification"
        :figures="4"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Notifications sent per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No notification matches this search."
            :query="query"
            :paging="table"
            :noun="['notification', 'notifications']"
            search-label="Search notifications"
        >
            <template #notification="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.notification">{{ row.notification }}</span>
            </template>
            <template #channel="{ row }">
                <span class="block truncate" :title="row.channel">{{ row.channel }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
