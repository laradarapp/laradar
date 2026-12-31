<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { countColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatPercent } from '@/composables/formatPercent.js';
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

const definition = drillDown.cache;
const { isOpen, opened: openedRow, hasFailed, toggle, retry, alsoAsk } = useOpenRow(props);

const quiet = 'text-xs text-ink-muted';

const columns = [
    { key: 'key', label: 'Key', sortable: true },
    countColumn('hits', 'Hits', 'w-[122px]'),
    countColumn('misses', 'Misses', 'w-[122px]'),
    {
        ...countColumn('hit_rate', 'Hit rate', 'w-[102px]'),
        cell: 'font-medium',
        // A key that was never read has no rate.
        format: (rate) => (rate === null ? '–' : formatPercent(rate)),
    },
    { ...countColumn('writes', 'Writes', 'w-28'), cell: quiet },
    { ...countColumn('deletes', 'Deletes', 'w-[102px]'), cell: quiet },
    troubleColumn('failures', 'Failures', 'w-[116px]'),
];
</script>

<template>
    <AppEventPage
        title="Cache"
        noun="cache events"
        source="Cache"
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
            empty="No key matches this search."
            :query="query"
            :paging="table"
            :noun="['key', 'keys']"
            search-label="Search keys"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #key="{ row }">
                <span class="block truncate font-mono text-xs" :title="row.key">{{ row.key }}</span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="cache"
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
