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
        { label: 'Mail sent', value: formatHeadline(events), note: comparePeriods(events, previous, props.period.value) },
        { label: 'Mailables', value: formatHeadline(groups), note: 'Grouped by class' },
        { label: 'Average send time', value: formatDuration(average), note: `Slowest send ${formatDuration(slowest)}` },
        { label: 'p95 send time', value: formatDuration(p95), note: `p99 ${formatDuration(p99)}` },
    ];
});

const series = [{ key: 'sent', label: 'Sent', colour: '--chart-bar' }];

const columns = [
    { key: 'mailable', label: 'Mailable', sortable: true },
    mainColumn('sent', 'Sent', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[102px]'),
    agoColumn('last_sent', 'Last sent', 'w-[146px]'),
];
</script>

<template>
    <AppEventPage
        title="Mail"
        noun="mail"
        source="Mail"
        :figures="4"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Mail sent per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No mailable matches this search."
            :query="query"
            :paging="table"
            :noun="['mailable', 'mailables']"
            search-label="Search mailables"
        >
            <template #mailable="{ row }">
                <span v-if="row.mailable" class="block truncate font-mono text-xs" :title="row.mailable">{{ row.mailable }}</span>
                <span v-else class="text-ink-muted">No mailable</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
