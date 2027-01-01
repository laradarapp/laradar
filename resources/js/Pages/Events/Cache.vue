<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { countColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatPercent } from '@/composables/formatPercent.js';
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

const definition = drillDown.cache;
const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const quiet = 'text-xs text-ink-muted';

const columns = [
    { key: 'key', label: 'Key', takesRest: true, sortable: true },
    countColumn('hits', 'Hits'),
    countColumn('misses', 'Misses'),
    {
        ...countColumn('hit_rate', 'Hit rate'),
        cell: 'font-medium',
        // A key that was never read has no rate.
        format: (rate) => (rate === null ? '–' : formatPercent(rate)),
    },
    { ...countColumn('writes', 'Writes'), cell: quiet },
    { ...countColumn('deletes', 'Deletes'), cell: quiet },
    troubleColumn('failures', 'Failures'),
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
            empty="No key matches this search."
            :query="shown.query"
            :paging="shown.table"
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
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
