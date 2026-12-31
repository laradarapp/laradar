<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { agoColumn, durationColumn, mainColumn } from '@/composables/eventColumns.js';
import { useOpenRow } from '@/composables/useOpenRow.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
    // of the open row, if there is one
    opened: { type: [Object, null], default: undefined },
});

const definition = drillDown.notifications;
const { isOpen, opened: openedRow, hasFailed, toggle, retry, alsoAsk } = useOpenRow(props);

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
        :also-ask="alsoAsk"
    >
        <AppFigureCard
            :title="definition.chartTitle(period.value)"
            :figures="definition.figures(summary, period.value)"
            :chart="chart"
            :width="period.width"
            :series="definition.series"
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
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #notification="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.notification">{{ row.notification }}</span>
            </template>
            <template #channel="{ row }">
                <span class="block truncate" :title="row.channel">{{ row.channel }}</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="notifications"
                    :row="row"
                    :opened="openedRow"
                    :has-failed="hasFailed"
                    :period="period"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
