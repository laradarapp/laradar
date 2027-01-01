<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { agoColumn, countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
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

const definition = drillDown['scheduled-tasks'];
const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'task', label: 'Task', takesRest: true, sortable: true },
    { key: 'schedule', label: 'Schedule', canBeLong: true, cell: 'truncate font-mono text-xs text-ink-muted', sortable: true },
    mainColumn('processed', 'Processed'),
    countColumn('skipped', 'Skipped'),
    troubleColumn('failed', 'Failed'),
    durationColumn('average', 'Average'),
    agoColumn('last_run', 'Last run'),
];
</script>

<template>
    <AppEventPage
        title="Scheduled tasks"
        noun="scheduled tasks"
        source="Scheduled task"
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
            empty="No task matches this search."
            :query="shown.query"
            :paging="shown.table"
            :noun="['task', 'tasks']"
            search-label="Search tasks"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #task="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.task">{{ row.task }}</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="scheduled-tasks"
                    :row="row"
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
