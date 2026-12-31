<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';

defineOptions({ inheritAttrs: false });

defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const definition = drillDown['outgoing-requests'];

const columns = [
    { key: 'host', label: 'Host', sortable: true },
    countColumn('success', '1/2/3xx', 'w-28'),
    countColumn('client_errors', '4xx', 'w-[102px]'),
    troubleColumn('server_errors', '5xx', 'w-23'),
    // Calls that got no response at all.
    troubleColumn('failed', 'Failed', 'w-23'),
    mainColumn('total', 'Total', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[116px]'),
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
            empty="No host matches this search."
            :query="query"
            :paging="table"
            :noun="['host', 'hosts']"
            search-label="Search hosts"
        >
            <template #host="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.host">{{ row.host }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
