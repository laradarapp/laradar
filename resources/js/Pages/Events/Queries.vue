<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { durationColumn, mainColumn } from '@/composables/eventColumns.js';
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

const definition = drillDown.queries;
const { isOpen, opened: openedRow, hasFailed, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'query', label: 'Query', sortable: true },
    { key: 'connection', label: 'Connection', class: 'w-[102px]', cell: 'text-xs text-ink-muted', sortable: true },
    mainColumn('total', 'Calls', 'w-28'),
    { ...durationColumn('total_time', 'Total time', 'w-28'), cell: 'text-ink-secondary' },
    durationColumn('average', 'Average', 'w-23'),
    durationColumn('p95', 'p95', 'w-[106px]'),
];
</script>

<template>
    <AppEventPage
        title="Queries"
        noun="queries"
        source="Query"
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
            empty="No query matches this search."
            :query="query"
            :paging="table"
            :noun="['query', 'queries']"
            search-label="Search queries"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #query="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.query">{{ row.query }}</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="queries"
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
