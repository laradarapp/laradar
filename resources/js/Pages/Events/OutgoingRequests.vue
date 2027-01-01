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

const definition = drillDown['outgoing-requests'];
const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'host', label: 'Host', takesRest: true, sortable: true },
    countColumn('success', '1/2/3xx'),
    countColumn('client_errors', '4xx'),
    troubleColumn('server_errors', '5xx'),
    // Calls that got no response at all.
    troubleColumn('failed', 'Failed'),
    mainColumn('total', 'Total'),
    durationColumn('average', 'Average'),
    durationColumn('p95', 'p95'),
];
</script>

<template>
    <AppEventPage
        title="Outgoing requests"
        noun="outgoing requests"
        source="Outgoing request"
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
            empty="No host matches this search."
            :query="shown.query"
            :paging="shown.table"
            :noun="['host', 'hosts']"
            search-label="Search hosts"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #host="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.host">{{ row.host }}</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="outgoing-requests"
                    :row="row"
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
