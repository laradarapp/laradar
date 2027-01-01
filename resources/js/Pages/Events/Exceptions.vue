<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { agoColumn, countColumn, mainColumn } from '@/composables/eventColumns.js';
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

const definition = drillDown.exceptions;
const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const columns = [
    { key: 'exception', label: 'Exception', takesRest: true, sortable: true },
    { key: 'location', label: 'Thrown in', canBeLong: true, sortable: true },
    { key: 'is_unhandled', label: 'State' },
    mainColumn('total', 'Count'),
    countColumn('users', 'Users'),
    agoColumn('last_seen', 'Last seen'),
];

/** The end of a path such as "app/Http/Controllers/CheckoutController.php:88". */
const fileName = (location) => location.split('/').pop();
</script>

<template>
    <AppEventPage
        title="Exceptions"
        noun="exceptions"
        source="Exception"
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
            empty="No exception matches this search."
            row-class="min-h-[59px]"
            :query="shown.query"
            :paging="shown.table"
            :noun="['group', 'groups']"
            search-label="Search exceptions"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${definition.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #exception="{ row }">
                <span class="block truncate font-mono text-xs font-medium" :title="row.exception">{{ row.exception }}</span>
                <span class="mt-0.5 block truncate text-xs text-ink-muted" :title="row.message">{{ row.message }}</span>
            </template>
            <template #location="{ row }">
                <span class="block truncate font-mono text-xs text-ink-muted" :title="row.location">
                    {{ fileName(row.location) }}
                </span>
            </template>
            <template #is_unhandled="{ row }">
                <span class="flex items-center gap-2 text-xs" :class="row.is_unhandled ? 'text-ink' : 'text-ink-muted'">
                    <span
                        class="size-1.5 rounded-full"
                        :class="row.is_unhandled ? 'bg-error' : 'bg-ink-muted'"
                        aria-hidden="true"
                    />
                    {{ row.is_unhandled ? 'Unhandled' : 'Handled' }}
                </span>
            </template>
            <template #detail="{ row }">
                <AppOpenedGroup
                    type="exceptions"
                    :row="row"
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
