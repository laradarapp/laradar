<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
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

const figures = computed(() => responseFigures('Outgoing requests', props.summary, props.period.value));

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
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Outgoing requests by response per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="responseSeries"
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
