<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { countColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatCount, formatHeadline } from '@/composables/formatCount.js';
import { formatPercent, formatShare } from '@/composables/formatPercent.js';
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
    const { reads, previous, hits, misses, writes, deletes, groups } = props.summary;

    return [
        { label: 'Cache reads', value: formatHeadline(reads), note: comparePeriods(reads, previous, props.period.value) },
        { label: 'Hits', value: formatHeadline(hits), note: `${formatShare(hits, reads)} of reads` },
        {
            label: 'Misses',
            value: formatHeadline(misses),
            note: `${formatShare(misses, reads)} of reads`,
            tone: misses > 0 ? 'warning' : undefined,
        },
        { label: 'Writes', value: formatHeadline(writes), note: `Deletes ${formatCount(deletes)}` },
        { label: 'Distinct keys', value: formatHeadline(groups), note: 'Grouped by key' },
    ];
});

const series = [
    { key: 'hits', label: 'Hits', colour: '--chart-bar' },
    { key: 'misses', label: 'Misses', colour: '--warning' },
];

const quiet = 'text-xs text-ink-muted';

const columns = [
    { key: 'key', label: 'Key', sortable: true },
    countColumn('hits', 'Hits', 'w-[122px]'),
    countColumn('misses', 'Misses', 'w-[122px]'),
    {
        ...countColumn('hit_rate', 'Hit rate', 'w-[102px]'),
        cell: 'font-medium',
        // A key that was never read has no rate.
        format: (rate) => (rate === null ? '–' : formatPercent(rate)),
    },
    { ...countColumn('writes', 'Writes', 'w-28'), cell: quiet },
    { ...countColumn('deletes', 'Deletes', 'w-[102px]'), cell: quiet },
    troubleColumn('failures', 'Failures', 'w-[116px]'),
];
</script>

<template>
    <AppEventPage
        title="Cache"
        noun="cache events"
        source="Cache"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Cache reads per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No key matches this search."
            :query="query"
            :paging="table"
            :noun="['key', 'keys']"
            search-label="Search keys"
        >
            <template #key="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.key">{{ row.key }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
