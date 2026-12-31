<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { countColumn, durationColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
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
const { isOpen, opened: openedRow, hasFailed, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'job', label: 'Job', sortable: true },
    { key: 'queue', label: 'Queue', class: 'w-[122px]', cell: 'text-xs text-ink-muted', sortable: true },
    countColumn('queued', 'Queued', 'w-[102px]'),
    mainColumn('processed', 'Processed', 'w-[102px]'),
    countColumn('released', 'Released', 'w-23'),
    troubleColumn('failed', 'Failed', 'w-[82px]'),
    countColumn('total', 'Total', 'w-23'),
    durationColumn('average', 'Average', 'w-23'),
    durationColumn('p95', 'p95', 'w-[106px]'),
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
            empty="No job matches this search."
            :query="query"
            :paging="table"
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
                    :opened="openedRow"
                    :has-failed="hasFailed"
                    :period="period"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
