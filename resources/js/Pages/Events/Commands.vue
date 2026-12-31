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

const definition = drillDown.commands;

const columns = [
    { key: 'command', label: 'Command', sortable: true },
    countColumn('successful', 'Successful', 'w-[122px]'),
    troubleColumn('failed', 'Failed', 'w-[102px]'),
    mainColumn('total', 'Total', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[116px]'),
];
</script>

<template>
    <AppEventPage
        title="Commands"
        noun="commands"
        source="Command"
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
            empty="No command matches this search."
            :query="query"
            :paging="table"
            :noun="['command', 'commands']"
            search-label="Search commands"
        >
            <template #command="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.command">{{ row.command }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
