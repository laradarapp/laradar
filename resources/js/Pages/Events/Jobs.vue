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

const definition = drillDown.jobs;
const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'job', label: 'Job', takesRest: true, sortable: true },
    { key: 'queue', label: 'Queue', canBeLong: true, cell: 'text-xs text-ink-muted', sortable: true },
    countColumn('queued', 'Queued'),
    mainColumn('processed', 'Processed'),
    countColumn('released', 'Released'),
    troubleColumn('failed', 'Failed'),
    countColumn('total', 'Total'),
    durationColumn('average', 'Average'),
    durationColumn('p95', 'p95'),
];
</script>

<template>
    <AppEventPage
        title="Jobs"
        noun="jobs"
        source="Job"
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
            empty="No job matches this search."
            :query="shown.query"
            :paging="shown.table"
            :noun="['job', 'jobs']"
            search-label="Search jobs"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #job="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.job">{{ row.job }}</span>
            </template>
            <template #queue="{ row }">
                <span class="block truncate" :title="row.queue">{{ row.queue }}</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="jobs"
                    :row="row"
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
