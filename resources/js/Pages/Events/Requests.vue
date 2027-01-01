<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
import { useKept } from '@/composables/useKept.js';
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

const definition = drillDown.requests;
const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'method', label: 'Method', cell: 'font-mono text-[11px] font-medium text-ink-muted', sortable: true },
    { key: 'route', label: 'Route', takesRest: true, sortable: true },
    countColumn('success', '1/2/3xx'),
    countColumn('client_errors', '4xx'),
    troubleColumn('server_errors', '5xx'),
    mainColumn('total', 'Total'),
    durationColumn('average', 'Average'),
    durationColumn('p95', 'p95'),
];
</script>

<template>
    <AppEventPage
        title="Requests"
        noun="requests"
        source="Request"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
        :kept="kept"
        :also-ask="alsoAsk"
    >
        <AppFigureCard
            :title="definition.chartTitle(shown.period.value)"
            :figures="definition.figures(shown.summary, shown.period.value)"
            :chart="shown.chart"
            :width="shown.period.width"
            :series="definition.series"
        />
        <AppTable
            :columns="columns"
            :rows="shown.table.rows"
            row-key="id"
            empty="No route matches this search."
            :query="shown.query"
            :paging="shown.table"
            :noun="['route', 'routes']"
            search-label="Search routes"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #route="{ row }">
                <span v-if="row.route" class="block truncate font-mono text-xs" :title="row.route">{{ row.route }}</span>
                <span v-else class="text-ink-muted">No matching route</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="requests"
                    :row="row"
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
