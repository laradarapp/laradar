<script setup>
import { computed } from 'vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import { countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
import { periods as names } from '@/composables/periods.js';
import { responseFigures, responseSeries } from '@/composables/responses.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const figures = computed(() => responseFigures('Requests', props.summary, props.period.value));

const columns = [
    { key: 'method', label: 'Method', class: 'w-[90px]', cell: 'font-mono text-[11px] font-medium text-ink-muted', sortable: true },
    { key: 'route', label: 'Route', sortable: true },
    countColumn('success', '1/2/3xx', 'w-28'),
    countColumn('client_errors', '4xx', 'w-[102px]'),
    troubleColumn('server_errors', '5xx', 'w-23'),
    mainColumn('total', 'Total', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[116px]'),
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
    >
        <AppFigureCard
            :title="`Requests by response per ${names[period.value].unit}`"
            :figures="figures"
            :chart="chart"
            :width="period.width"
            :series="responseSeries"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No route matches this search."
            :query="query"
            :paging="table"
            :noun="['route', 'routes']"
            search-label="Search routes"
        >
            <template #route="{ row }">
                <span v-if="row.route" class="block truncate font-mono text-xs" :title="row.route">{{ row.route }}</span>
                <span v-else class="text-ink-muted">No matching route</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
